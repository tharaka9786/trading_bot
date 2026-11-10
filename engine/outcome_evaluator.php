<?php
/**
 * Binance SMC Trading Bot - Signal Outcome Evaluator & Performance Analytics
 * Evaluates real-world win-rate, TP/SL mitigation, and realized R:R for triggered setups.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/binance_api.php';
require_once __DIR__ . '/telegram_notifier.php';

class OutcomeEvaluator
{
    private PDO $pdo;
    private BinanceAPI $api;
    private ?TelegramNotifier $notifier = null;

    public function __construct(?PDO $pdo = null, ?BinanceAPI $api = null, ?TelegramNotifier $notifier = null)
    {
        $this->pdo = $pdo ?? getDbConnection(true);
        $this->api = $api ?? new BinanceAPI();
        $this->notifier = $notifier; // Telegram alerts deactivated
    }

    /**
     * Evaluate all currently active and unresolved triggered trades.
     *
     * @param bool $sendTelegramAlerts Whether to dispatch alert on TP/SL resolution
     * @param bool $includeHistorical Whether to also evaluate historical unassigned triggered setups
     * @return array Evaluation metrics summary
     */
    public function evaluateActiveTrades(bool $sendTelegramAlerts = false, bool $includeHistorical = true): array
    {
        $startTime = microtime(true);

        $summary = [
            'evaluated'    => 0,
            'resolved'     => 0,
            'tp1_hits'     => 0,
            'tp2_hits'     => 0,
            'sl_hits'      => 0,
            'still_active' => 0,
            'net_pnl_r'    => 0.0,
            'duration_sec' => 0.0,
        ];

        // 1. Fetch eligible trades
        $query = "
            SELECT * FROM `smc_signals`
            WHERE `status` = 'TRIGGERED'
        ";
        if (!$includeHistorical) {
            $query .= " AND `outcome` IN ('NONE', 'ACTIVE', 'IN_TRADE')";
        } else {
            $query .= " AND (`outcome` IN ('NONE', 'ACTIVE', 'IN_TRADE') OR `outcome` IS NULL)";
        }
        $query .= " ORDER BY `created_at` ASC";

        $stmt = $this->pdo->query($query);
        $trades = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($trades)) {
            $summary['duration_sec'] = round(microtime(true) - $startTime, 2);
            return $summary;
        }

        // 2. Group trades by (symbol, timeframe) to optimize Binance API requests
        $grouped = [];
        foreach ($trades as $t) {
            $key = $t['symbol'] . '|' . $t['timeframe'];
            $grouped[$key][] = $t;
        }

        $updateStmt = $this->pdo->prepare("
            UPDATE `smc_signals` SET
                `outcome` = :outcome,
                `exit_price` = :exit_price,
                `pnl_r` = :pnl_r,
                `triggered_at` = COALESCE(`triggered_at`, :triggered_at),
                `closed_at` = :closed_at
            WHERE `id` = :id
        ");

        $resolvedOutcomes = [];

        // 3. Process each group
        foreach ($grouped as $groupKey => $groupTrades) {
            [$symbol, $timeframe] = explode('|', $groupKey);

            try {
                // Fetch recent closed candles for evaluation
                $candles = $this->api->getKlines($symbol, $timeframe, 100);
                if (empty($candles)) {
                    continue;
                }

                foreach ($groupTrades as $trade) {
                    $summary['evaluated']++;
                    $res = $this->evaluateSingleTrade($trade, $candles);

                    if ($res['status'] === 'RESOLVED') {
                        $updateStmt->execute([
                            ':outcome'      => $res['outcome'],
                            ':exit_price'   => $res['exit_price'],
                            ':pnl_r'        => $res['pnl_r'],
                            ':triggered_at' => $trade['created_at'],
                            ':closed_at'    => $res['closed_at'],
                            ':id'           => $trade['id'],
                        ]);

                        $summary['resolved']++;
                        $summary['net_pnl_r'] += (float) $res['pnl_r'];
                        $resolvedOutcomes[] = $res['outcome'];

                        if ($res['outcome'] === 'TP2_HIT') {
                            $summary['tp2_hits']++;
                        } elseif ($res['outcome'] === 'TP1_HIT') {
                            $summary['tp1_hits']++;
                        } elseif ($res['outcome'] === 'SL_HIT') {
                            $summary['sl_hits']++;
                        }

                        // Real-time alerting handled via client-side Desktop Web Notifications & Web Audio chimes (Telegram deactivated)
                        if ($sendTelegramAlerts && $this->notifier !== null && $this->notifier->isConfigured()) {
                            // Deactivated
                        }
                    } else {
                        // Still active
                        $updateStmt->execute([
                            ':outcome'      => 'ACTIVE',
                            ':exit_price'   => null,
                            ':pnl_r'        => 0.00,
                            ':triggered_at' => $trade['created_at'],
                            ':closed_at'    => null,
                            ':id'           => $trade['id'],
                        ]);
                        $summary['still_active']++;
                    }
                }
            } catch (Throwable $e) {
                // Log or continue
            }
        }

        // Process Dynamic Risk Adaptation & Autonomous Retraining if trades resolved
        if (!empty($resolvedOutcomes)) {
            $riskState = $this->processDynamicRiskAdaptation($resolvedOutcomes, $sendTelegramAlerts);
            $retrainState = $this->processAutonomousRetraining(count($resolvedOutcomes));

            $summary['drawdown_defense'] = $riskState;
            $summary['autonomous_retraining'] = $retrainState;
            $summary['retrain_triggered'] = $retrainState['retrain_triggered'];
        } else {
            $summary['retrain_triggered'] = false;
        }

        $summary['duration_sec'] = round(microtime(true) - $startTime, 2);
        return $summary;
    }

    /**
     * Process dynamic risk & AI confidence adaptation (Trading In The Zone).
     *
     * @param string[] $resolvedOutcomes Array of resolved outcomes ('SL_HIT', 'TP1_HIT', etc.)
     * @param bool $sendAlerts
     * @return array
     */
    public function processDynamicRiskAdaptation(array $resolvedOutcomes, bool $sendAlerts = true): array
    {
        $consecutiveSl = (int) ($this->getSetting('consecutive_sl_count', '0') ?? 0);
        $drawdownActive = (int) ($this->getSetting('drawdown_defense_active', '0') ?? 0);
        $tradesRemaining = (int) ($this->getSetting('drawdown_trades_remaining', '0') ?? 0);
        $minAiConfidence = (float) ($this->getSetting('min_ai_confidence', '60.00') ?? 60.00);
        $riskPct = (float) ($this->getSetting('risk_per_trade_pct', '1.0') ?? 1.0);

        $stateChanged = false;

        foreach ($resolvedOutcomes as $outcome) {
            if ($outcome === 'SL_HIT') {
                $consecutiveSl++;

                if ($drawdownActive === 1) {
                    $tradesRemaining = max(0, $tradesRemaining - 1);
                }

                // 3 consecutive SL hits triggers protective drawdown defense
                if ($consecutiveSl >= 3 && $drawdownActive !== 1) {
                    $drawdownActive = 1;
                    $tradesRemaining = 10;
                    $minAiConfidence = 75.00;
                    $riskPct = 0.50;
                    $stateChanged = true;

                    if ($sendAlerts && $this->notifier !== null && $this->notifier->isConfigured()) {
                        // Deactivated
                    }
                }
            } elseif ($outcome === 'TP1_HIT' || $outcome === 'TP2_HIT') {
                $consecutiveSl = 0;

                // Confirm winning TP target: restore standard baseline
                if ($drawdownActive === 1) {
                    $drawdownActive = 0;
                    $tradesRemaining = 0;
                    $minAiConfidence = 60.00;
                    $riskPct = 1.00;
                    $stateChanged = true;

                    if ($sendAlerts && $this->notifier !== null && $this->notifier->isConfigured()) {
                        // Deactivated
                    }
                }
            }
        }

        // Save updated states to database
        $this->updateSetting('consecutive_sl_count', (string) $consecutiveSl);
        $this->updateSetting('drawdown_defense_active', (string) $drawdownActive);
        $this->updateSetting('drawdown_trades_remaining', (string) $tradesRemaining);
        $this->updateSetting('min_ai_confidence', number_format($minAiConfidence, 2, '.', ''));
        $this->updateSetting('risk_per_trade_pct', number_format($riskPct, 2, '.', ''));

        return [
            'consecutive_sl'   => $consecutiveSl,
            'drawdown_active'  => $drawdownActive,
            'trades_remaining' => $tradesRemaining,
            'min_confidence'   => $minAiConfidence,
            'risk_pct'         => $riskPct,
            'state_changed'    => $stateChanged,
        ];
    }

    /**
     * Process autonomous continuous retraining trigger after resolved trades batch.
     *
     * @param int $resolvedCount Number of trades resolved in this cycle
     * @return array
     */
    public function processAutonomousRetraining(int $resolvedCount): array
    {
        $autoEnabled = (int) ($this->getSetting('auto_retrain_enabled', '1') ?? 1);
        $batchSize = (int) ($this->getSetting('retrain_batch_size', '30') ?? 30);
        $tradesSince = (int) ($this->getSetting('trades_since_last_retrain', '0') ?? 0);

        $newTradesSince = $tradesSince + $resolvedCount;
        $triggered = false;

        if ($autoEnabled === 1 && $newTradesSince >= $batchSize) {
            $triggered = $this->triggerAutonomousRetraining();
            $newTradesSince = 0;
            $this->updateSetting('last_retrain_time', date('Y-m-d H:i:s'));
        }

        $this->updateSetting('trades_since_last_retrain', (string) $newTradesSince);

        return [
            'auto_enabled'               => $autoEnabled,
            'batch_size'                 => $batchSize,
            'trades_since_last_retrain'  => $newTradesSince,
            'retrain_triggered'          => $triggered,
        ];
    }

    /**
     * Launch autonomous retraining pipeline (Python Champion vs. Challenger) in background.
     *
     * @return bool
     */
    public function triggerAutonomousRetraining(): bool
    {
        $pythonScript = realpath(__DIR__ . '/../ml/train_model.py');
        if (!$pythonScript || !file_exists($pythonScript)) {
            return false;
        }

        $logDir = realpath(__DIR__ . '/../logs') ?: (__DIR__ . '/../logs');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . DIRECTORY_SEPARATOR . 'autonomous_ml.log';

        $pythonBin = function_exists('getPythonBinary') ? getPythonBinary() : 'python';

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            // Windows background detached process execution
            pclose(popen("start /B cmd /c \"\"{$pythonBin}\" \"{$pythonScript}\" --autonomous >> \"{$logFile}\" 2>&1\"", "r"));
        } else {
            // POSIX background execution
            exec("\"{$pythonBin}\" \"{$pythonScript}\" --autonomous >> \"{$logFile}\" 2>&1 &");
        }

        return true;
    }

    /**
     * Retrieve complete autonomous self-learning and risk telemetry.
     *
     * @return array
     */
    public function getAutonomousLearningTelemetry(): array
    {
        return [
            'auto_retrain_enabled'       => (int) ($this->getSetting('auto_retrain_enabled', '1') ?? 1),
            'retrain_batch_size'         => (int) ($this->getSetting('retrain_batch_size', '30') ?? 30),
            'trades_since_last_retrain'  => (int) ($this->getSetting('trades_since_last_retrain', '0') ?? 0),
            'last_retrain_time'          => $this->getSetting('last_retrain_time', 'N/A'),
            'model_generation'           => $this->getSetting('model_generation', 'v4.0'),
            'consecutive_sl_count'       => (int) ($this->getSetting('consecutive_sl_count', '0') ?? 0),
            'drawdown_defense_active'    => (int) ($this->getSetting('drawdown_defense_active', '0') ?? 0),
            'drawdown_trades_remaining'  => (int) ($this->getSetting('drawdown_trades_remaining', '0') ?? 0),
            'min_ai_confidence'          => (float) ($this->getSetting('min_ai_confidence', '60.00') ?? 60.00),
            'risk_per_trade_pct'         => (float) ($this->getSetting('risk_per_trade_pct', '1.0') ?? 1.0),
        ];
    }

    /**
     * Get a key from bot_settings.
     */
    public function getSetting(string $key, ?string $default = null): ?string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `bot_settings` WHERE `setting_key` = :k LIMIT 1");
            $stmt->execute([':k' => $key]);
            $val = $stmt->fetchColumn();
            return ($val !== false && $val !== null) ? (string) $val : $default;
        } catch (Throwable $e) {
            return $default;
        }
    }

    /**
     * Upsert a key in bot_settings.
     */
    public function updateSetting(string $key, string $value): void
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");
            $stmt->execute([':k' => $key, ':v' => $value]);
        } catch (Throwable $e) {}
    }

    /**
     * Evaluate a single trade setup sequentially candle-by-candle.
     *
     * @param array $trade Database signal row
     * @param array $candles Chronological closed candles
     * @return array{status: string, outcome: string, exit_price: ?float, pnl_r: float, closed_at: ?string}
     */
    public function evaluateSingleTrade(array $trade, array $candles): array
    {
        $direction = strtoupper((string) $trade['direction']);
        $stopLoss = (float) $trade['stop_loss'];
        $tp1 = (float) $trade['target_price'];
        $tp2 = isset($trade['target_price_2']) && (float) $trade['target_price_2'] > 0
            ? (float) $trade['target_price_2']
            : null;

        $createdTimestampMs = strtotime((string) $trade['created_at']) * 1000;

        // Filter only candles that occurred at or after signal creation
        $futureCandles = array_filter(
            $candles,
            static fn(array $c): bool => $c['open_time'] >= $createdTimestampMs
        );

        if (empty($futureCandles)) {
            return [
                'status'     => 'ACTIVE',
                'outcome'    => 'ACTIVE',
                'exit_price' => null,
                'pnl_r'      => 0.00,
                'closed_at'  => null,
            ];
        }

        foreach ($futureCandles as $c) {
            $closeTimeStr = formatToColomboTime($c['close_time']);

            if ($direction === 'LONG') {
                // Check if SL hit first in this candle
                $isSlHit = ($c['low'] <= $stopLoss);
                $isTp2Hit = ($tp2 !== null && $c['high'] >= $tp2);
                $isTp1Hit = ($c['high'] >= $tp1);

                if ($isSlHit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'SL_HIT',
                        'exit_price' => $stopLoss,
                        'pnl_r'      => -1.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }

                if ($isTp2Hit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'TP2_HIT',
                        'exit_price' => $tp2,
                        'pnl_r'      => 3.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }

                if ($isTp1Hit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'TP1_HIT',
                        'exit_price' => $tp1,
                        'pnl_r'      => 2.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }
            } else {
                // SHORT:
                $isSlHit = ($c['high'] >= $stopLoss);
                $isTp2Hit = ($tp2 !== null && $c['low'] <= $tp2);
                $isTp1Hit = ($c['low'] <= $tp1);

                if ($isSlHit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'SL_HIT',
                        'exit_price' => $stopLoss,
                        'pnl_r'      => -1.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }

                if ($isTp2Hit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'TP2_HIT',
                        'exit_price' => $tp2,
                        'pnl_r'      => 3.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }

                if ($isTp1Hit) {
                    return [
                        'status'     => 'RESOLVED',
                        'outcome'    => 'TP1_HIT',
                        'exit_price' => $tp1,
                        'pnl_r'      => 2.00,
                        'closed_at'  => $closeTimeStr,
                    ];
                }
            }
        }

        // Neither TP nor SL has been hit yet in the available history -> still in trade
        return [
            'status'     => 'ACTIVE',
            'outcome'    => 'ACTIVE',
            'exit_price' => null,
            'pnl_r'      => 0.00,
            'closed_at'  => null,
        ];
    }
}

