<?php
/**
 * Binance SMC Trading Bot - Cadence B: Ultra-Fast Price & Trade Outcome Evaluator
 * Runs every 5 seconds.
 *
 * Implements Zero API Ban Batch Ticker Strategy:
 * Single GET request to Binance Futures all-tickers endpoint (Weight = 1, ~180-350ms).
 *
 * State Machine Transitions:
 * 1. PENDING -> TRIGGERED / IN TRADE:
 *    When current live price touches or falls inside the Entry Zone (entry_low to entry_high).
 *    Sets status = 'TRIGGERED', outcome = 'ACTIVE', triggered_at = NOW().
 * 2. PENDING -> INVALIDATED:
 *    When current live price touches stop loss before ever entering the trade zone.
 * 3. TRIGGERED -> TP1_HIT / TP2_HIT / SL_HIT:
 *    If price hits TP1: outcome = 'TP1_HIT', pnl_r = +2.0R, exit_price = tp1.
 *    If price hits TP2: outcome = 'TP2_HIT', pnl_r = +3.0R, exit_price = tp2.
 *    If price touches SL: outcome = 'SL_HIT', pnl_r = -1.0R, exit_price = sl.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/binance_api.php';

class TradeEvaluator
{
    private PDO $pdo;
    private BinanceAPI $api;
    private string $cacheFile;

    public function __construct(?PDO $pdo = null, ?BinanceAPI $api = null)
    {
        $this->pdo = $pdo ?? getDbConnection(true);
        $this->api = $api ?? new BinanceAPI();
        $this->cacheFile = __DIR__ . '/../logs/live_feed_cache.json';
    }

    /**
     * Cadence B: 5-Second Rapid Price & Trade Evaluation across all active trades.
     *
     * @return array Evaluation metrics and event counts
     */
    public function evaluateAllActiveTrades(): array
    {
        $startTime = microtime(true);

        $summary = [
            'timestamp'    => date('Y-m-d H:i:s'),
            'evaluated'    => 0,
            'resolved'     => 0,
            'net_pnl_r'    => 0.0,
            'tickers_read' => 0,
            'pending'      => 0,
            'in_trade'     => 0,
            'triggered'    => 0,
            'tp1_hits'     => 0,
            'tp2_hits'     => 0,
            'sl_hits'      => 0,
            'invalidated'  => 0,
            'duration_ms'  => 0.0,
            'duration_sec' => 0.0,
            'events'       => [],
        ];

        // 1. Zero API Ban Batch Ticker Strategy: Single GET request for all Binance Futures tickers
        $tickerMap = $this->api->getAllTickerPrices();
        if (empty($tickerMap)) {
            $summary['duration_ms'] = round((microtime(true) - $startTime) * 1000, 1);
            return $summary;
        }

        $summary['tickers_read'] = count($tickerMap);

        // 2. Synchronize live price telemetry to cache file for sub-millisecond dashboard reads
        $this->updateLivePriceCache($tickerMap);

        // 3. Query all pending and active triggered trades
        $stmt = $this->pdo->query("
            SELECT `id`, `symbol`, `direction`, `signal_type`,
                   `entry_zone_high`, `entry_zone_low`, `stop_loss`,
                   `target_price`, `target_price_2`, `status`, `outcome`, `pnl_r`,
                   `created_at`, `triggered_at`
            FROM `smc_signals`
            WHERE `status` = 'PENDING'
               OR (`status` = 'TRIGGERED' AND (`outcome` IN ('NONE', 'ACTIVE', 'IN_TRADE') OR `outcome` IS NULL))
            ORDER BY `created_at` ASC
        ");

        $trades = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($trades)) {
            $summary['duration_ms'] = round((microtime(true) - $startTime) * 1000, 1);
            $this->recordHeartbeat($summary);
            return $summary;
        }

        $updateStmt = $this->pdo->prepare("
            UPDATE `smc_signals` SET
                `status` = :status,
                `outcome` = :outcome,
                `exit_price` = :exit_price,
                `pnl_r` = :pnl_r,
                `triggered_at` = COALESCE(:triggered_at, `triggered_at`),
                `closed_at` = :closed_at
            WHERE `id` = :id
        ");

        $nowStr = date('Y-m-d H:i:s');
        $resolvedOutcomes = [];

        foreach ($trades as $t) {
            $symbol = $t['symbol'];
            if (!isset($tickerMap[$symbol])) {
                continue;
            }

            $currentPrice = (float) $tickerMap[$symbol];
            if ($currentPrice <= 0) {
                continue;
            }

            $id = (int) $t['id'];
            $dir = strtoupper(trim($t['direction']));
            $status = strtoupper(trim($t['status']));
            $outcome = strtoupper(trim((string)($t['outcome'] ?? 'NONE')));

            $entryHigh = (float) $t['entry_zone_high'];
            $entryLow  = (float) $t['entry_zone_low'];
            $sl        = (float) $t['stop_loss'];
            $tp1       = (float) $t['target_price'];
            $tp2       = isset($t['target_price_2']) && $t['target_price_2'] !== null ? (float) $t['target_price_2'] : null;

            // =================================================================
            // State 1: PENDING -> TRIGGERED (Filled into trade) or INVALIDATED
            // =================================================================
            if ($status === 'PENDING') {
                $summary['pending']++;

                // Pre-invalidate malformed signals (legacy TP inside zone bug)
                if ($dir === 'LONG' && $tp1 <= $entryHigh) {
                    $updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => $nowStr, ':id' => $id]);
                    $summary['invalidated']++;
                    $summary['events'][] = ['type' => 'INVALIDATED', 'id' => $id, 'symbol' => $symbol, 'details' => "Malformed LONG PENDING: tp1={$tp1} <= entryHigh={$entryHigh}"];
                    continue;
                }
                if ($dir === 'SHORT' && $tp1 >= $entryLow) {
                    $updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => $nowStr, ':id' => $id]);
                    $summary['invalidated']++;
                    $summary['events'][] = ['type' => 'INVALIDATED', 'id' => $id, 'symbol' => $symbol, 'details' => "Malformed SHORT PENDING: tp1={$tp1} >= entryLow={$entryLow}"];
                    continue;
                }

                if ($dir === 'LONG') {
                    // Check invalidation: price breached SL before entering zone
                    if ($currentPrice <= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'INVALIDATED',
                            ':outcome'      => 'NONE',
                            ':exit_price'   => $sl,
                            ':pnl_r'        => 0.00,
                            ':triggered_at' => null,
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['invalidated']++;
                        $summary['events'][] = [
                            'type'    => 'INVALIDATED',
                            'id'      => $id,
                            'symbol'  => $symbol,
                            'details' => "Price {$currentPrice} pierced SL {$sl} before entering zone",
                        ];
                        continue;
                    }

                    // Check trade trigger: live price touched or dipped into entry zone [entryLow, entryHigh]
                    if ($currentPrice <= $entryHigh && $currentPrice >= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'ACTIVE',
                            ':exit_price'   => null,
                            ':pnl_r'        => 0.00,
                            ':triggered_at' => $nowStr,
                            ':closed_at'    => null,
                            ':id'           => $id,
                        ]);
                        $summary['triggered']++;
                        $summary['events'][] = [
                            'type'      => 'TRIGGERED',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'LONG',
                            'fill_price'=> $currentPrice,
                        ];
                    }
                } else {
                    // SHORT setup
                    if ($currentPrice >= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'INVALIDATED',
                            ':outcome'      => 'NONE',
                            ':exit_price'   => $sl,
                            ':pnl_r'        => 0.00,
                            ':triggered_at' => null,
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['invalidated']++;
                        $summary['events'][] = [
                            'type'    => 'INVALIDATED',
                            'id'      => $id,
                            'symbol'  => $symbol,
                            'details' => "Price {$currentPrice} pierced SL {$sl} before entering zone",
                        ];
                        continue;
                    }

                    // Check trade trigger: live price touched or rallied into entry zone [entryLow, entryHigh]
                    if ($currentPrice >= $entryLow && $currentPrice <= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'ACTIVE',
                            ':exit_price'   => null,
                            ':pnl_r'        => 0.00,
                            ':triggered_at' => $nowStr,
                            ':closed_at'    => null,
                            ':id'           => $id,
                        ]);
                        $summary['triggered']++;
                        $summary['events'][] = [
                            'type'      => 'TRIGGERED',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'SHORT',
                            'fill_price'=> $currentPrice,
                        ];
                    }
                }
            }

            // =================================================================
            // State 2: TRIGGERED / IN TRADE -> TP1_HIT / TP2_HIT / SL_HIT
            // =================================================================
            elseif ($status === 'TRIGGERED' && ($outcome === 'NONE' || $outcome === 'ACTIVE' || $outcome === 'IN_TRADE')) {
                $summary['in_trade']++;

                if ($dir === 'LONG') {
                    // Guard: Skip TP evaluation for legacy malformed signals where TP is inside entry zone
                    if ($tp1 <= $entryHigh) {
                        $updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => $nowStr, ':id' => $id]);
                        $summary['invalidated']++;
                        $summary['events'][] = ['type' => 'INVALIDATED', 'id' => $id, 'symbol' => $symbol, 'details' => "Malformed LONG: tp1={$tp1} <= entryHigh={$entryHigh}"];
                        continue;
                    }
                    // Check TP2 (Target 2 Hit = +3.0R)
                    if ($tp2 !== null && $tp2 > 0 && $currentPrice >= $tp2) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'TP2_HIT',
                            ':exit_price'   => $tp2,
                            ':pnl_r'        => 3.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['tp2_hits']++;
                        $resolvedOutcomes[] = 'TP2_HIT';
                        $summary['events'][] = [
                            'type'      => 'TP2_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'LONG',
                            'exit_price'=> $tp2,
                            'pnl_r'     => 3.00,
                        ];
                    }
                    // Check TP1 (Target 1 Hit = +2.0R)
                    elseif ($currentPrice >= $tp1) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'TP1_HIT',
                            ':exit_price'   => $tp1,
                            ':pnl_r'        => 2.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['tp1_hits']++;
                        $resolvedOutcomes[] = 'TP1_HIT';
                        $summary['events'][] = [
                            'type'      => 'TP1_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'LONG',
                            'exit_price'=> $tp1,
                            'pnl_r'     => 2.00,
                        ];
                    }
                    // Check SL (Stop Loss Hit = -1.0R)
                    elseif ($currentPrice <= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'SL_HIT',
                            ':exit_price'   => $sl,
                            ':pnl_r'        => -1.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['sl_hits']++;
                        $resolvedOutcomes[] = 'SL_HIT';
                        $summary['events'][] = [
                            'type'      => 'SL_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'LONG',
                            'exit_price'=> $sl,
                            'pnl_r'     => -1.00,
                        ];
                    }
                } else {
                    // SHORT trade evaluation
                    // Guard: Skip TP evaluation for legacy malformed signals where TP is inside entry zone
                    if ($tp1 >= $entryLow) {
                        $updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => $nowStr, ':id' => $id]);
                        $summary['invalidated']++;
                        $summary['events'][] = ['type' => 'INVALIDATED', 'id' => $id, 'symbol' => $symbol, 'details' => "Malformed SHORT: tp1={$tp1} >= entryLow={$entryLow}"];
                        continue;
                    }
                    if ($tp2 !== null && $tp2 > 0 && $currentPrice <= $tp2) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'TP2_HIT',
                            ':exit_price'   => $tp2,
                            ':pnl_r'        => 3.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['tp2_hits']++;
                        $resolvedOutcomes[] = 'TP2_HIT';
                        $summary['events'][] = [
                            'type'      => 'TP2_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'SHORT',
                            'exit_price'=> $tp2,
                            'pnl_r'     => 3.00,
                        ];
                    } elseif ($currentPrice <= $tp1) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'TP1_HIT',
                            ':exit_price'   => $tp1,
                            ':pnl_r'        => 2.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['tp1_hits']++;
                        $resolvedOutcomes[] = 'TP1_HIT';
                        $summary['events'][] = [
                            'type'      => 'TP1_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'SHORT',
                            'exit_price'=> $tp1,
                            'pnl_r'     => 2.00,
                        ];
                    } elseif ($currentPrice >= $sl) {
                        $updateStmt->execute([
                            ':status'       => 'TRIGGERED',
                            ':outcome'      => 'SL_HIT',
                            ':exit_price'   => $sl,
                            ':pnl_r'        => -1.00,
                            ':triggered_at' => $t['triggered_at'] ?? $t['created_at'],
                            ':closed_at'    => $nowStr,
                            ':id'           => $id,
                        ]);
                        $summary['sl_hits']++;
                        $resolvedOutcomes[] = 'SL_HIT';
                        $summary['events'][] = [
                            'type'      => 'SL_HIT',
                            'id'        => $id,
                            'symbol'    => $symbol,
                            'direction' => 'SHORT',
                            'exit_price'=> $sl,
                            'pnl_r'     => -1.00,
                        ];
                    }
                }
            }
        }

        // Process Dynamic Risk Adaptation if any outcomes resolved
        if (!empty($resolvedOutcomes)) {
            $this->processRiskAdaptation($resolvedOutcomes);
        }

        $summary['evaluated'] = count($trades);
        $summary['resolved'] = $summary['tp1_hits'] + $summary['tp2_hits'] + $summary['sl_hits'];
        $summary['net_pnl_r'] = ($summary['tp1_hits'] * 2.0) + ($summary['tp2_hits'] * 3.0) - ($summary['sl_hits'] * 1.0);
        $summary['duration_ms'] = round((microtime(true) - $startTime) * 1000, 1);
        $summary['duration_sec'] = round((microtime(true) - $startTime), 2);
        $this->recordHeartbeat($summary);

        return $summary;
    }

    /**
     * Alias for evaluateAllActiveTrades() for backwards-compatibility.
     */
    public function evaluateActiveTrades(bool $sendTelegramAlerts = false): array
    {
        return $this->evaluateAllActiveTrades();
    }

    /**
     * Synchronize live ticker prices to logs/live_feed_cache.json for sub-millisecond API response.
     */
    private function updateLivePriceCache(array $tickerMap): void
    {
        try {
            $cache = ['tickers' => [], 'derivatives' => [], 'cached_at' => date('Y-m-d H:i:s')];
            if (file_exists($this->cacheFile)) {
                $raw = @file_get_contents($this->cacheFile);
                if ($raw) {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $cache = array_merge($cache, $decoded);
                    }
                }
            }

            foreach ($tickerMap as $symbol => $price) {
                if (!isset($cache['tickers'][$symbol])) {
                    $cache['tickers'][$symbol] = [];
                }
                $cache['tickers'][$symbol]['price'] = $price;
                $cache['tickers'][$symbol]['updated_at'] = date('Y-m-d H:i:s');
            }
            $cache['cached_at'] = date('Y-m-d H:i:s');

            @file_put_contents($this->cacheFile, json_encode($cache, JSON_UNESCAPED_SLASHES), LOCK_EX);
        } catch (Throwable $e) {}
    }

    /**
     * Record evaluator telemetry & heartbeat to bot_settings.
     */
    private function recordHeartbeat(array $summary): void
    {
        try {
            $statusText = sprintf(
                "Evaluated: %d pending, %d in trade | +%d triggered, +%d TP1, +%d TP2, -%d SL in %.1fms",
                $summary['pending'],
                $summary['in_trade'],
                $summary['triggered'],
                $summary['tp1_hits'],
                $summary['tp2_hits'],
                $summary['sl_hits'],
                $summary['duration_ms']
            );

            $stmt = $this->pdo->prepare("
                INSERT INTO `bot_settings` (`setting_key`, `setting_value`, `updated_at`)
                VALUES (:k, :v, NOW())
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()
            ");

            $stmt->execute([':k' => 'last_eval_time', ':v' => $summary['timestamp']]);
            $stmt->execute([':k' => 'last_eval_status', ':v' => $statusText]);
        } catch (Throwable $e) {}
    }

    /**
     * Handle risk adaptation (consecutive SL and drawdown defense) on trade resolution.
     */
    private function processRiskAdaptation(array $resolvedOutcomes): void
    {
        try {
            $consecutiveSl = (int) $this->getSetting('consecutive_sl_count', '0');
            $drawdownActive = (int) $this->getSetting('drawdown_defense_active', '0');
            $tradesRemaining = (int) $this->getSetting('drawdown_trades_remaining', '0');

            foreach ($resolvedOutcomes as $out) {
                if ($out === 'SL_HIT') {
                    $consecutiveSl++;
                    if ($drawdownActive === 1) {
                        $tradesRemaining = max(0, $tradesRemaining - 1);
                    }
                    if ($consecutiveSl >= 3 && $drawdownActive !== 1) {
                        $drawdownActive = 1;
                        $tradesRemaining = 10;
                        $this->saveSetting('min_ai_confidence', '75.00');
                        $this->saveSetting('risk_per_trade_pct', '0.50');
                    }
                } elseif ($out === 'TP1_HIT' || $out === 'TP2_HIT') {
                    $consecutiveSl = 0;
                    if ($drawdownActive === 1) {
                        $tradesRemaining = max(0, $tradesRemaining - 1);
                        if ($tradesRemaining <= 0) {
                            $drawdownActive = 0;
                            $this->saveSetting('min_ai_confidence', '60.00');
                            $this->saveSetting('risk_per_trade_pct', '1.00');
                        }
                    }
                }
            }

            $this->saveSetting('consecutive_sl_count', (string) $consecutiveSl);
            $this->saveSetting('drawdown_defense_active', (string) $drawdownActive);
            $this->saveSetting('drawdown_trades_remaining', (string) $tradesRemaining);
        } catch (Throwable $e) {}
    }

    private function getSetting(string $key, string $default = ''): string
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `bot_settings` WHERE `setting_key` = :k LIMIT 1");
            $stmt->execute([':k' => $key]);
            $val = $stmt->fetchColumn();
            return ($val !== false) ? (string) $val : $default;
        } catch (Throwable $e) {
            return $default;
        }
    }

    private function saveSetting(string $key, string $value): void
    {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `bot_settings` (`setting_key`, `setting_value`, `updated_at`)
                VALUES (:k, :v, NOW())
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = NOW()
            ");
            $stmt->execute([':k' => $key, ':v' => $value]);
        } catch (Throwable $e) {}
    }
}
