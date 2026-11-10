<?php
/**
 * Binance SMC Trading Bot - Multi-Pair Signal Processor & Persistence Engine
 * Orchestrates multi-pair Futures scanning, deduplication, state transitions,
 * cross-market SMT divergence tracking, derivatives telemetry, and Telegram notifications.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/binance_api.php';
require_once __DIR__ . '/smc_detector.php';
require_once __DIR__ . '/telegram_notifier.php';
require_once __DIR__ . '/htf_bias_engine.php';

class SignalProcessor
{
    private PDO $pdo;
    private BinanceAPI $api;
    private SMCDetector $detector;
    private ?TelegramNotifier $notifier = null;
    private HTFBiasEngine $htfEngine;
    private ?array $modelRules = null;

    public function __construct(
        ?PDO $pdo = null,
        ?BinanceAPI $api = null,
        ?SMCDetector $detector = null,
        ?TelegramNotifier $notifier = null,
        ?HTFBiasEngine $htfEngine = null
    ) {
        $this->pdo = $pdo ?? getDbConnection(true);
        $this->api = $api ?? new BinanceAPI();
        $this->detector = $detector ?? new SMCDetector();
        $this->notifier = $notifier; // Telegram alerts deactivated
        $this->htfEngine = $htfEngine ?? new HTFBiasEngine($this->api);
        $this->loadModelRules();
    }

    /**
     * Load trained ML model rules from JSON for zero-daemon PHP inference.
     */
    private function loadModelRules(): void
    {
        $rulesFile = __DIR__ . '/../ml/model_rules.json';
        if (file_exists($rulesFile)) {
            $raw = @file_get_contents($rulesFile);
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && isset($decoded['weights'], $decoded['scaler'])) {
                    $this->modelRules = $decoded;
                }
            }
        }
    }

    /**
     * Track Cross-Market SMT Divergence between BTCUSDT and ETHUSDT.
     * Bullish SMT: One asset forms a lower low while the other forms a higher low.
     * Bearish SMT: One asset forms a higher high while the other fails to take its high.
     *
     * @return array{bullish_smt: bool, bearish_smt: bool}
     */
    public function detectSmtDivergence(?array $btcCandles = null, ?array $ethCandles = null): array
    {
        $result = ['bullish_smt' => false, 'bearish_smt' => false];

        try {
            if ($btcCandles === null || count($btcCandles) < 15) {
                $btcCandles = $this->api->getKlines('BTCUSDT', '15m', 40);
            }
            if ($ethCandles === null || count($ethCandles) < 15) {
                $ethCandles = $this->api->getKlines('ETHUSDT', '15m', 40);
            }

            if (count($btcCandles) < 15 || count($ethCandles) < 15) {
                return $result;
            }

            $btcSwings = $this->detector->detectSwings($btcCandles, 2, 2);
            $ethSwings = $this->detector->detectSwings($ethCandles, 2, 2);

            $btcHighs = array_values(array_filter($btcSwings, static fn($s) => $s['type'] === 'SWING_HIGH'));
            $btcLows  = array_values(array_filter($btcSwings, static fn($s) => $s['type'] === 'SWING_LOW'));
            $ethHighs = array_values(array_filter($ethSwings, static fn($s) => $s['type'] === 'SWING_HIGH'));
            $ethLows  = array_values(array_filter($ethSwings, static fn($s) => $s['type'] === 'SWING_LOW'));

            // Check Bullish SMT (Swing Lows)
            $bCount = count($btcLows);
            $eCount = count($ethLows);
            if ($bCount >= 2 && $eCount >= 2) {
                $btcCurrLow = (float) $btcLows[$bCount - 1]['price'];
                $btcPrevLow = (float) $btcLows[$bCount - 2]['price'];
                $ethCurrLow = (float) $ethLows[$eCount - 1]['price'];
                $ethPrevLow = (float) $ethLows[$eCount - 2]['price'];

                $btcLowerLow = ($btcCurrLow < $btcPrevLow);
                $ethLowerLow = ($ethCurrLow < $ethPrevLow);

                if (($btcLowerLow && !$ethLowerLow) || (!$btcLowerLow && $ethLowerLow)) {
                    $result['bullish_smt'] = true;
                }
            }

            // Check Bearish SMT (Swing Highs)
            $bhCount = count($btcHighs);
            $ehCount = count($ethHighs);
            if ($bhCount >= 2 && $ehCount >= 2) {
                $btcCurrHigh = (float) $btcHighs[$bhCount - 1]['price'];
                $btcPrevHigh = (float) $btcHighs[$bhCount - 2]['price'];
                $ethCurrHigh = (float) $ethHighs[$ehCount - 1]['price'];
                $ethPrevHigh = (float) $ethHighs[$ehCount - 2]['price'];

                $btcHigherHigh = ($btcCurrHigh > $btcPrevHigh);
                $ethHigherHigh = ($ethCurrHigh > $ethPrevHigh);

                if (($btcHigherHigh && !$ethHigherHigh) || (!$btcHigherHigh && $ethHigherHigh)) {
                    $result['bearish_smt'] = true;
                }
            }
        } catch (Throwable $e) {}

        return $result;
    }

    /**
     * Cross-Market SMT Divergence: Compare target asset against BTCUSDT swing highs/lows.
     * Bullish SMT: Altcoin forms a Lower Low while BTC forms a Higher Low (relative strength), or vice-versa.
     * Bearish SMT: Altcoin forms a Higher High while BTC fails to take its high (relative weakness), or vice-versa.
     *
     * @param string $symbol Target symbol
     * @param array $candles Target candles
     * @param array|null $btcCandles BTC reference candles
     * @return array{bullish_smt: bool, bearish_smt: bool}
     */
    public function detectPairSmtDivergence(string $symbol, array $candles, ?array $btcCandles): array
    {
        $result = ['bullish_smt' => false, 'bearish_smt' => false];
        if (empty($btcCandles) || count($candles) < 15 || count($btcCandles) < 15) {
            return $result;
        }

        // If scanning BTC itself, compare against ETH
        if ($symbol === 'BTCUSDT') {
            return $this->detectSmtDivergence();
        }

        try {
            $altSwings = $this->detector->detectSwings($candles, 2, 2);
            $btcSwings = $this->detector->detectSwings($btcCandles, 2, 2);

            $altHighs = array_values(array_filter($altSwings, static fn($s) => $s['type'] === 'SWING_HIGH'));
            $altLows  = array_values(array_filter($altSwings, static fn($s) => $s['type'] === 'SWING_LOW'));
            $btcHighs = array_values(array_filter($btcSwings, static fn($s) => $s['type'] === 'SWING_HIGH'));
            $btcLows  = array_values(array_filter($btcSwings, static fn($s) => $s['type'] === 'SWING_LOW'));

            // Check Bullish SMT (Swing Lows)
            $aCount = count($altLows);
            $bCount = count($btcLows);
            if ($aCount >= 2 && $bCount >= 2) {
                $altCurrLow = (float) $altLows[$aCount - 1]['price'];
                $altPrevLow = (float) $altLows[$aCount - 2]['price'];
                $btcCurrLow = (float) $btcLows[$bCount - 1]['price'];
                $btcPrevLow = (float) $btcLows[$bCount - 2]['price'];

                $altLowerLow = ($altCurrLow < $altPrevLow);
                $btcLowerLow = ($btcCurrLow < $btcPrevLow);

                if (($altLowerLow && !$btcLowerLow) || (!$altLowerLow && $btcLowerLow)) {
                    $result['bullish_smt'] = true;
                }
            }

            // Check Bearish SMT (Swing Highs)
            $ahCount = count($altHighs);
            $bhCount = count($btcHighs);
            if ($ahCount >= 2 && $bhCount >= 2) {
                $altCurrHigh = (float) $altHighs[$ahCount - 1]['price'];
                $altPrevHigh = (float) $altHighs[$ahCount - 2]['price'];
                $btcCurrHigh = (float) $btcHighs[$bhCount - 1]['price'];
                $btcPrevHigh = (float) $btcHighs[$bhCount - 2]['price'];

                $altHigherHigh = ($altCurrHigh > $altPrevHigh);
                $btcHigherHigh = ($btcCurrHigh > $btcPrevHigh);

                if (($altHigherHigh && !$btcHigherHigh) || (!$altHigherHigh && $btcHigherHigh)) {
                    $result['bearish_smt'] = true;
                }
            }
        } catch (Throwable $e) {}

        return $result;
    }

    /**
     * Run full multi-pair & multi-timeframe SMC scan.
     *
     * @param bool $sendTelegramAlerts Whether to dispatch real-time alerts for new signals
     * @return array Execution summary report
     */
    public function runScan(bool $sendTelegramAlerts = false): array
    {
        $startTime = microtime(true);
        $pairs = $this->getConfiguredPairs();
        $timeframes = $this->getConfiguredTimeframes();
        $riskSettings = $this->getRiskSettings();

        // Parallel Kline Retrieval: Batch fetch 15m & 1h klines concurrently for all pairs (< 1.2s total latency)
        $klineRequests = [];
        foreach ($pairs as $p) {
            foreach ($timeframes as $tf) {
                $klineRequests[] = ['symbol' => $p, 'interval' => $tf];
            }
        }
        $batchCandles = [];
        try {
            $batchCandles = $this->api->getBatchKlines($klineRequests, 100);
        } catch (Throwable $e) {
            $stats['errors'][] = "Batch kline fetch warning: " . $e->getMessage();
        }

        // Detect active intermarket SMT divergence using batch klines (0ms extra network latency)
        $btc15mCandles = $batchCandles['BTCUSDT|15m'] ?? [];
        $eth15mCandles = $batchCandles['ETHUSDT|15m'] ?? [];
        $smt = $this->detectSmtDivergence($btc15mCandles, $eth15mCandles);

        $stats = [
            'timestamp'            => date('Y-m-d H:i:s'),
            'pairs'                => $pairs,
            'timeframes'           => $timeframes,
            'smt_divergence'       => $smt,
            'combinations_scanned' => 0,
            'new_signals_detected' => 0,
            'signals_updated'      => 0,
            'alerts_dispatched'    => 0,
            'errors'               => [],
        ];

        // Active 60-minute cooldown lock statement: checks if pair has active setup in same direction
        $activeStmt = $this->pdo->prepare("
            SELECT id, symbol, direction, signal_type, timeframe,
                   entry_zone_high, entry_zone_low, stop_loss, target_price, target_price_2,
                   risk_reward, ai_confidence_score, status, outcome, confluences
            FROM `smc_signals`
            WHERE `symbol` = :symbol
              AND `direction` = :direction
              AND `status` IN ('PENDING', 'TRIGGERED')
              AND `created_at` >= NOW() - INTERVAL 60 MINUTE
            ORDER BY `ai_confidence_score` DESC, `created_at` DESC
            LIMIT 1
        ");

        $updateActiveStmt = $this->pdo->prepare("
            UPDATE `smc_signals` SET
                `entry_zone_high`     = :entry_zone_high,
                `entry_zone_low`      = :entry_zone_low,
                `stop_loss`           = :stop_loss,
                `target_price`        = :target_price,
                `target_price_2`      = :target_price_2,
                `risk_reward`         = :risk_reward,
                `signal_type`         = :signal_type,
                `timeframe`           = :timeframe,
                `confluences`         = :confluences,
                `ai_confidence_score` = :ai_confidence_score,
                `pos_size_qty`        = :pos_size_qty,
                `pos_margin_usd`      = :pos_margin_usd,
                `risk_usd`            = :risk_usd
            WHERE `id` = :id
        ");

        $insertStmt = $this->pdo->prepare("
            INSERT INTO `smc_signals` (
                `symbol`, `timeframe`, `direction`, `signal_type`,
                `entry_zone_high`, `entry_zone_low`, `stop_loss`,
                `target_price`, `target_price_2`, `risk_reward`,
                `status`, `created_at`,
                `htf_daily_bias`, `htf_4h_bias`, `feat_htf_score`,
                `feat_volume_ratio`, `feat_body_pct`, `feat_htf_aligned`, `feat_fvg_atr`,
                `feat_is_discount_premium`, `feat_liquidity_swept`, `feat_displacement_score`,
                `feat_in_ote_zone`, `feat_is_killzone`, `feat_has_smt`,
                `feat_bos_body_closed`, `feat_is_unmitigated`, `feat_inducement_swept`, `feat_has_eqh_eql`,
                `confluences`,
                `funding_rate`, `open_interest`,
                `pos_size_qty`, `pos_margin_usd`, `risk_usd`,
                `ai_confidence_score`
            ) VALUES (
                :symbol, :timeframe, :direction, :signal_type,
                :entry_zone_high, :entry_zone_low, :stop_loss,
                :target_price, :target_price_2, :risk_reward,
                :status, :created_at,
                :htf_daily_bias, :htf_4h_bias, :feat_htf_score,
                :feat_volume_ratio, :feat_body_pct, :feat_htf_aligned, :feat_fvg_atr,
                :feat_is_discount_premium, :feat_liquidity_swept, :feat_displacement_score,
                :feat_in_ote_zone, :feat_is_killzone, :feat_has_smt,
                :feat_bos_body_closed, :feat_is_unmitigated, :feat_inducement_swept, :feat_has_eqh_eql,
                :confluences,
                :funding_rate, :open_interest,
                :pos_size_qty, :pos_margin_usd, :risk_usd,
                :ai_confidence_score
            )
        ");

        // Strict floor: never below 60.0%
        $minAiConfidence = max(60.0, $this->getMinAiConfidence());

        // Prepare local cache structure for decoupled high-performance live feed
        $cacheFile = __DIR__ . '/../logs/live_feed_cache.json';
        $cachedTelemetry = [
            'derivatives' => [],
            'tickers'     => [],
            'cached_at'   => date('Y-m-d H:i:s'),
        ];
        if (file_exists($cacheFile)) {
            $existingCacheRaw = @file_get_contents($cacheFile);
            if ($existingCacheRaw) {
                $decoded = json_decode($existingCacheRaw, true);
                if (is_array($decoded)) {
                    $cachedTelemetry = array_merge($cachedTelemetry, $decoded);
                    if (!isset($cachedTelemetry['derivatives'])) $cachedTelemetry['derivatives'] = [];
                    if (!isset($cachedTelemetry['tickers'])) $cachedTelemetry['tickers'] = [];
                }
            }
        }

        foreach ($pairs as $symbolIndex => $symbol) {

            try {
                // Fetch live derivatives telemetry for symbol
                $fundingRate = $this->api->getFundingRate($symbol);
                $openInterest = $this->api->getOpenInterest($symbol);

                // Fetch Multi-Timeframe Bias Matrix (1D Macro + 4H POI)
                $htfBias = $this->htfEngine->calculatePairBias($symbol);

                $latestSymbolPrice = null;
                $candidateSignals = [];

                foreach ($timeframes as $tf) {
                    $stats['combinations_scanned']++;

                    try {
                        // 1. Ingest closed Futures candles from concurrent multi-cURL batch buffer
                        $candlesKey = "{$symbol}|{$tf}";
                        $candles = $batchCandles[$candlesKey] ?? [];
                        if (empty($candles)) {
                            $candles = $this->api->getKlines($symbol, $tf, 100);
                        }
                        if (empty($candles)) {
                            continue;
                        }

                        $lastCandle = end($candles);
                        if (!empty($lastCandle['close'])) {
                            $latestSymbolPrice = (float) $lastCandle['close'];
                        }

                        // 2. Detect SMC Setups with Tier 2 Enhancements & Cross-Market SMT vs BTCUSDT
                        $pairSmt = $this->detectPairSmtDivergence($symbol, $candles, $btc15mCandles);
                        $hasSmtForSymbol = ($pairSmt['bullish_smt'] || $pairSmt['bearish_smt']) ? 1 : 0;
                        $detectedSignals = $this->detector->detectAll(
                            $candles,
                            $symbol,
                            $tf,
                            null,
                            $riskSettings['account_balance'],
                            $riskSettings['risk_per_trade_pct'],
                            $riskSettings['default_leverage'],
                            $hasSmtForSymbol
                        );

                        // 3. Screen setups through MTF Alignment & Strict AI Confidence Gatekeeper
                        foreach ($detectedSignals as $sig) {
                            $htfScore = $this->htfEngine->calculateSetupHtfScore($sig['direction'], $htfBias);
                            $sig['htf_daily_bias'] = $htfBias['daily_bias'];
                            $sig['htf_4h_bias'] = $htfBias['four_h_bias'];
                            $sig['feat_htf_score'] = $htfScore;
                            $sig['feat_htf_aligned'] = ($htfScore >= 70.0) ? 1 : 0;

                            // HARD FILTER: Discard any setup where feat_htf_score < 50.0%
                            if ($htfScore < 50.0) {
                                continue;
                            }

                            $isBullishSmtMatch = ($sig['direction'] === 'LONG' && ($pairSmt['bullish_smt'] || $smt['bullish_smt']));
                            $isBearishSmtMatch = ($sig['direction'] === 'SHORT' && ($pairSmt['bearish_smt'] || $smt['bearish_smt']));
                            $sig['feat_has_smt'] = ($isBullishSmtMatch || $isBearishSmtMatch) ? 1 : 0;
                            $sig['funding_rate'] = $fundingRate;
                            $sig['open_interest'] = $openInterest;

                            // Compute real-time AI win probability score (0.00% - 100.00%)
                            $aiConfidence = $this->computeAiConfidence($sig);
                            $sig['ai_confidence_score'] = $aiConfidence;

                            // REQUIREMENT 1: Strict Minimum AI Confidence Gatekeeper (Garbage Rejection)
                            // Strictly DROP and DO NOT save any setup where ai_score < minAiConfidence (>= 60.0%)
                            if ($aiConfidence < $minAiConfidence) {
                                continue;
                            }

                            // REQUIREMENT: Strict Target Placement Boundaries (Outside Entry Zone Guarantee)
                            // LONG: tp1 & tp2 MUST be strictly > entry_zone_high
                            // SHORT: tp1 & tp2 MUST be strictly < entry_zone_low
                            $zoneHigh = (float) ($sig['entry_zone_high'] ?? 0);
                            $zoneLow  = (float) ($sig['entry_zone_low'] ?? 0);
                            $sl       = (float) ($sig['stop_loss'] ?? 0);
                            $tp1      = (float) ($sig['target_price'] ?? 0);
                            $tp2      = (float) ($sig['target_price_2'] ?? 0);

                            if ($sig['direction'] === 'LONG') {
                                if ($tp1 <= $zoneHigh || $tp2 <= $zoneHigh) {
                                    $baseEntry = $zoneHigh;
                                    $riskDist  = max($baseEntry - $sl, $baseEntry * 0.008);
                                    $sig['target_price']   = round($baseEntry + ($riskDist * 2.0), 8);
                                    $sig['target_price_2'] = round($baseEntry + ($riskDist * 3.0), 8);
                                }
                            } else {
                                if ($tp1 >= $zoneLow || $tp2 >= $zoneLow) {
                                    $baseEntry = $zoneLow;
                                    $riskDist  = max($sl - $baseEntry, $baseEntry * 0.008);
                                    $sig['target_price']   = round($baseEntry - ($riskDist * 2.0), 8);
                                    $sig['target_price_2'] = round($baseEntry - ($riskDist * 3.0), 8);
                                }
                            }

                            $candidateSignals[] = $sig;
                        }

                        // 4. Update status of existing PENDING signals for this pair/timeframe
                        $updated = $this->updatePendingSignals($symbol, $tf, $candles);
                        $stats['signals_updated'] += $updated;

                    } catch (Throwable $e) {
                        $stats['errors'][] = "[{$symbol} {$tf}]: " . $e->getMessage();
                    }
                }

                // =============================================================
                // REQUIREMENT 2 & 3: Price-Zone Clustering & Active Cooldown Lock
                // =============================================================
                if (!empty($candidateSignals)) {
                    $consolidatedSetups = $this->consolidateAndSelectBestSetups($candidateSignals, 0.008);

                    foreach ($consolidatedSetups as $sig) {
                        $direction = $sig['direction'];
                        $newScore  = (float) $sig['ai_confidence_score'];

                        // Check existing active setup in same direction within 60 minutes
                        $activeStmt->execute([
                            ':symbol'    => $symbol,
                            ':direction' => $direction,
                        ]);
                        $existingActive = $activeStmt->fetch(PDO::FETCH_ASSOC);

                        if ($existingActive) {
                            $existingScore = (float) ($existingActive['ai_confidence_score'] ?? 0);

                            if ($newScore > $existingScore) {
                                // Superior institutional setup detected: Update existing record coordinates in place
                                $confluencesStr = $this->formatConfluencesForDb($sig['confluences'] ?? []);
                                $updateActiveStmt->execute([
                                    ':entry_zone_high'     => $sig['entry_zone_high'],
                                    ':entry_zone_low'      => $sig['entry_zone_low'],
                                    ':stop_loss'           => $sig['stop_loss'],
                                    ':target_price'        => $sig['target_price'],
                                    ':target_price_2'      => $sig['target_price_2'],
                                    ':risk_reward'         => $sig['risk_reward'],
                                    ':signal_type'         => $sig['signal_type'],
                                    ':timeframe'           => $sig['timeframe'],
                                    ':confluences'         => $confluencesStr,
                                    ':ai_confidence_score' => $newScore,
                                    ':pos_size_qty'        => $sig['pos_size_qty'] ?? null,
                                    ':pos_margin_usd'      => $sig['pos_margin_usd'] ?? null,
                                    ':risk_usd'            => $sig['risk_usd'] ?? null,
                                    ':id'                  => $existingActive['id'],
                                ]);
                                $stats['signals_updated']++;
                            }
                            // Else if newScore <= existingScore: discard completely (no duplicate noise)
                        } else {
                            // No active setup in 60m: Insert fresh PENDING setup
                            $sig['created_at'] = date('Y-m-d H:i:s');
                            $sig['status']     = 'PENDING';

                            $confluencesStr = $this->formatConfluencesForDb($sig['confluences'] ?? []);

                            $insertStmt->execute([
                                ':symbol'                   => $sig['symbol'],
                                ':timeframe'                => $sig['timeframe'],
                                ':direction'                => $sig['direction'],
                                ':signal_type'              => $sig['signal_type'],
                                ':entry_zone_high'          => $sig['entry_zone_high'],
                                ':entry_zone_low'           => $sig['entry_zone_low'],
                                ':stop_loss'                => $sig['stop_loss'],
                                ':target_price'             => $sig['target_price'],
                                ':target_price_2'           => $sig['target_price_2'],
                                ':risk_reward'              => $sig['risk_reward'],
                                ':status'                   => $sig['status'],
                                ':created_at'               => $sig['created_at'],
                                ':htf_daily_bias'           => $sig['htf_daily_bias'],
                                ':htf_4h_bias'              => $sig['htf_4h_bias'],
                                ':feat_htf_score'           => $sig['feat_htf_score'],
                                ':feat_volume_ratio'        => $sig['feat_volume_ratio'] ?? null,
                                ':feat_body_pct'            => $sig['feat_body_pct'] ?? null,
                                ':feat_htf_aligned'         => $sig['feat_htf_aligned'] ?? 0,
                                ':feat_fvg_atr'             => $sig['feat_fvg_atr'] ?? null,
                                ':feat_is_discount_premium' => $sig['feat_is_discount_premium'] ?? null,
                                ':feat_liquidity_swept'     => $sig['feat_liquidity_swept'] ?? 0,
                                ':feat_displacement_score'  => $sig['feat_displacement_score'] ?? null,
                                ':feat_in_ote_zone'          => $sig['feat_in_ote_zone'] ?? 0,
                                ':feat_is_killzone'          => $sig['feat_is_killzone'] ?? 0,
                                ':feat_has_smt'              => $sig['feat_has_smt'] ?? 0,
                                ':feat_bos_body_closed'      => $sig['feat_bos_body_closed'] ?? 0,
                                ':feat_is_unmitigated'       => $sig['feat_is_unmitigated'] ?? 1,
                                ':feat_inducement_swept'     => $sig['feat_inducement_swept'] ?? 0,
                                ':feat_has_eqh_eql'          => $sig['feat_has_eqh_eql'] ?? 0,
                                ':confluences'               => $confluencesStr,
                                ':funding_rate'             => $fundingRate,
                                ':open_interest'            => $openInterest,
                                ':pos_size_qty'             => $sig['pos_size_qty'] ?? null,
                                ':pos_margin_usd'           => $sig['pos_margin_usd'] ?? null,
                                ':risk_usd'                 => $sig['risk_usd'] ?? null,
                                ':ai_confidence_score'      => $newScore,
                            ]);

                            $newSignalId = (int) $this->pdo->lastInsertId();
                            $sig['id'] = $newSignalId;
                            $stats['new_signals_detected']++;
                        }
                    }
                }
                // Cache telemetry for this symbol
                $cachedTelemetry['derivatives'][$symbol] = [
                    'funding' => $fundingRate,
                    'oi'      => $openInterest,
                ];
                if (!isset($cachedTelemetry['tickers'][$symbol])) {
                    $cachedTelemetry['tickers'][$symbol] = [];
                }
                $cachedTelemetry['tickers'][$symbol]['symbol'] = $symbol;
                if ($latestSymbolPrice !== null) {
                    $cachedTelemetry['tickers'][$symbol]['price'] = $latestSymbolPrice;
                }
                $cachedTelemetry['tickers'][$symbol]['funding_rate'] = $fundingRate;
                $cachedTelemetry['tickers'][$symbol]['open_interest'] = $openInterest;

            } catch (Throwable $symErr) {
                $stats['errors'][] = "[{$symbol}]: " . $symErr->getMessage();
            }
        }

        // Write updated decoupled cache
        $cachedTelemetry['cached_at'] = date('Y-m-d H:i:s');
        @file_put_contents($cacheFile, json_encode($cachedTelemetry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

        $stats['execution_time_sec'] = round(microtime(true) - $startTime, 2);
        return $stats;
    }

    /**
     * Update existing PENDING signals against latest price mitigation.
     */
    private function updatePendingSignals(string $symbol, string $timeframe, array $candles): int
    {
        $stmt = $this->pdo->prepare("
            SELECT id, direction, entry_zone_high, entry_zone_low, stop_loss, status
            FROM `smc_signals`
            WHERE `symbol` = :symbol
              AND `timeframe` = :timeframe
              AND `status` = 'PENDING'
        ");
        $stmt->execute([':symbol' => $symbol, ':timeframe' => $timeframe]);
        $pendingSignals = $stmt->fetchAll();

        if (empty($pendingSignals)) {
            return 0;
        }

        $updateStmt = $this->pdo->prepare("UPDATE `smc_signals` SET `status` = :status WHERE `id` = :id");
        $updatedCount = 0;

        $recentCandles = array_slice($candles, -5);

        foreach ($pendingSignals as $signal) {
            $direction = $signal['direction'];
            $zoneHigh = (float) $signal['entry_zone_high'];
            $zoneLow = (float) $signal['entry_zone_low'];
            $sl = (float) $signal['stop_loss'];
            $newStatus = 'PENDING';

            foreach ($recentCandles as $c) {
                if ($direction === 'LONG') {
                    if ($c['low'] <= $sl) {
                        $newStatus = 'INVALIDATED';
                        break;
                    }
                    if ($c['low'] <= $zoneHigh && $c['high'] >= $zoneLow) {
                        $newStatus = 'TRIGGERED';
                    }
                } else {
                    if ($c['high'] >= $sl) {
                        $newStatus = 'INVALIDATED';
                        break;
                    }
                    if ($c['high'] >= $zoneLow && $c['low'] <= $zoneHigh) {
                        $newStatus = 'TRIGGERED';
                    }
                }
            }

            if ($newStatus !== 'PENDING') {
                $updateStmt->execute([':status' => $newStatus, ':id' => $signal['id']]);
                $updatedCount++;
            }
        }

        return $updatedCount;
    }

    /**
     * Read active pairs array from bot_settings.
     */
    public function getConfiguredPairs(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT setting_value FROM bot_settings WHERE setting_key = 'active_pairs' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();

            if (!empty($val)) {
                $pairs = array_map('trim', explode(',', (string) $val));
                $filtered = array_filter($pairs);
                if (!empty($filtered)) {
                    return array_values($filtered);
                }
            }
        } catch (Throwable $e) {}

        if (function_exists('getActiveTradingPairs')) {
            return getActiveTradingPairs();
        }

        return [
            'BTCUSDT', 'ETHUSDT', 'SOLUSDT',
            'PARTIUSDT', 'JELLYJELLYUSDT', 'NIGHTUSDT', 'HOMEUSDT',
            'TURBOUSDT', 'ANIMEUSDT', 'TAKEUSDT', 'ICNTUSDT',
            'PIPPINUSDT', 'CCUSDT', 'DASHUSDT', 'PUMPUSDT',
            'UAIUSDT', 'JASMYUSDT'
        ];
    }

    /**
     * Read active timeframes array from bot_settings.
     */
    public function getConfiguredTimeframes(): array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT setting_value FROM bot_settings WHERE setting_key = 'timeframes' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();

            if (!empty($val)) {
                $tfs = array_map('trim', explode(',', (string) $val));
                return array_filter($tfs);
            }
        } catch (Throwable $e) {}

        return ['15m', '1h'];
    }

    /**
     * Read risk configuration settings from bot_settings.
     */
    public function getRiskSettings(): array
    {
        $settings = [
            'account_balance'    => 2000.0,
            'risk_per_trade_pct' => 1.0,
            'default_leverage'   => 10,
        ];
        try {
            $stmt = $this->pdo->prepare("SELECT setting_key, setting_value FROM bot_settings WHERE setting_key IN ('account_balance', 'risk_per_trade_pct', 'default_leverage')");
            $stmt->execute();
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($row['setting_key'] === 'account_balance' && is_numeric($row['setting_value'])) {
                    $settings['account_balance'] = (float) $row['setting_value'];
                }
                if ($row['setting_key'] === 'risk_per_trade_pct' && is_numeric($row['setting_value'])) {
                    $settings['risk_per_trade_pct'] = (float) $row['setting_value'];
                }
                if ($row['setting_key'] === 'default_leverage' && is_numeric($row['setting_value'])) {
                    $settings['default_leverage'] = (int) $row['setting_value'];
                }
            }
        } catch (Throwable $e) {}

        return $settings;
    }

    /**
     * Compute AI quality confidence score (0.00% to 100.00%) using trained 10-feature ML model rules.
     * Evaluates Logistic Regression Sigmoid equation natively in PHP (<1ms).
     *
     * @param array $signal Signal with extracted features
     * @return float Probability percentage (e.g. 84.50)
     */
    public function computeAiConfidence(array $signal): float
    {
        if ($this->modelRules === null || empty($this->modelRules['weights']) || empty($this->modelRules['scaler'])) {
            return $this->computeFallbackConfidence($signal);
        }

        $weights = $this->modelRules['weights'] ?? [];
        $scaler = $this->modelRules['scaler'] ?? [];
        $means = $scaler['means'] ?? [];
        $stds = $scaler['stds'] ?? [];
        $intercept = (float) ($weights['intercept'] ?? 0.0);

        $features = [
            'feat_volume_ratio'        => (float) ($signal['feat_volume_ratio'] ?? 1.0),
            'feat_body_pct'            => (float) ($signal['feat_body_pct'] ?? 0.5),
            'feat_htf_aligned'         => (float) ($signal['feat_htf_aligned'] ?? 0),
            'feat_htf_score'           => (float) ($signal['feat_htf_score'] ?? (($signal['feat_htf_aligned'] ?? 0) ? 80.0 : 30.0)),
            'feat_fvg_atr'             => (float) ($signal['feat_fvg_atr'] ?? 1.5),
            'feat_is_discount_premium' => (float) ($signal['feat_is_discount_premium'] ?? 0.5),
            'feat_liquidity_swept'     => (float) ($signal['feat_liquidity_swept'] ?? 0),
            'feat_displacement_score'  => (float) ($signal['feat_displacement_score'] ?? 0.5),
            'feat_in_ote_zone'          => (float) ($signal['feat_in_ote_zone'] ?? 0),
            'feat_is_killzone'          => (float) ($signal['feat_is_killzone'] ?? 0),
            'feat_has_smt'              => (float) ($signal['feat_has_smt'] ?? 0),
            'feat_bos_body_closed'      => (float) ($signal['feat_bos_body_closed'] ?? 0),
            'feat_is_unmitigated'       => (float) ($signal['feat_is_unmitigated'] ?? 1),
            'feat_inducement_swept'     => (float) ($signal['feat_inducement_swept'] ?? 0),
            'feat_has_eqh_eql'          => (float) ($signal['feat_has_eqh_eql'] ?? 0),
        ];

        $modelFeatures = $this->modelRules['features'] ?? array_keys($features);

        $z = $intercept;
        foreach ($modelFeatures as $key) {
            if (!isset($features[$key])) {
                continue;
            }
            $val = $features[$key];
            $mean = (float) ($means[$key] ?? 0.0);
            $std = (float) ($stds[$key] ?? 1.0);
            if ($std <= 0.00001) {
                $std = 1.0;
            }
            $scaled = ($val - $mean) / $std;
            $w = (float) ($weights[$key] ?? 0.0);
            $z += $w * $scaled;
        }

        // Logistic Sigmoid Function: P(Win) = 1 / (1 + e^-z)
        $probability = 1.0 / (1.0 + exp(-$z));
        $score = round($probability * 100.0, 2);

        // Confluence Scoring Boosters
        $dir = strtoupper((string) ($signal['direction'] ?? 'LONG'));
        $drPos = (float) ($signal['feat_is_discount_premium'] ?? 0.5);
        $hasSmt = (int) ($signal['feat_has_smt'] ?? 0);
        $inOte = (int) ($signal['feat_in_ote_zone'] ?? 0);

        // 1. Deep Discount (<35%) or Deep Premium (>65%): +6% boost
        if (($dir === 'LONG' && $drPos <= 0.35) || ($dir === 'SHORT' && $drPos >= 0.65)) {
            $score += 6.0;
        }
        // 2. SMT Divergence confirmation: +10% boost
        if ($hasSmt === 1) {
            $score += 10.0;
        }
        // 3. OTE Fibonacci alignment: +5% boost
        if ($inOte === 1) {
            $score += 5.0;
        }
        // 4. Judas Swing / Session Killzone: +5% boost
        if (!empty($signal['confluences']) && strpos((string)$signal['confluences'], 'JUDAS_SWING') !== false) {
            $score += 5.0;
        }

        // Clamp between 5.00% and 99.00%
        return min(99.00, max(5.00, round($score, 2)));
    }

    /**
     * Fallback heuristic scoring if model rules file is unavailable.
     */
    private function computeFallbackConfidence(array $signal): float
    {
        $base = 50.0;
        $volRatio = (float) ($signal['feat_volume_ratio'] ?? 1.0);
        $bodyPct = (float) ($signal['feat_body_pct'] ?? 0.5);
        $htf = (int) ($signal['feat_htf_aligned'] ?? 0);
        $fvgAtr = (float) ($signal['feat_fvg_atr'] ?? 1.5);
        $drPos = (float) ($signal['feat_is_discount_premium'] ?? 0.5);
        $liqSwept = (int) ($signal['feat_liquidity_swept'] ?? 0);
        $dispScore = (float) ($signal['feat_displacement_score'] ?? 0.5);
        $inOte = (int) ($signal['feat_in_ote_zone'] ?? 0);
        $isKz = (int) ($signal['feat_is_killzone'] ?? 0);
        $hasSmt = (int) ($signal['feat_has_smt'] ?? 0);
        $dir = strtoupper((string) ($signal['direction'] ?? 'LONG'));

        if ($volRatio >= 1.5) {
            $base += 10.0;
        } elseif ($volRatio >= 1.2) {
            $base += 5.0;
        } elseif ($volRatio < 0.8) {
            $base -= 10.0;
        }

        if ($bodyPct >= 0.60) {
            $base += 8.0;
        } elseif ($bodyPct < 0.40) {
            $base -= 6.0;
        }

        if ($htf === 1) {
            $base += 8.0;
        } else {
            $base -= 6.0;
        }

        if ($fvgAtr >= 1.0 && $fvgAtr <= 2.5) {
            $base += 4.0;
        }

        if (($dir === 'LONG' && $drPos < 0.40) || ($dir === 'SHORT' && $drPos > 0.60)) {
            $base += 10.0;
        }

        if ($liqSwept === 1) {
            $base += 12.0;
        }

        if ($dispScore >= 0.70) {
            $base += 8.0;
        }

        // Tier 2 Knowledge Confluences
        if ($inOte === 1) {
            $base += 10.0; // Optimal Trade Entry Fib confluence
        }

        if ($isKz === 1) {
            $base += 8.0; // London / NY AM session volume alignment
        }

        if ($hasSmt === 1) {
            $base += 10.0; // Intermarket correlation divergence confirmation
        }

        return min(95.0, max(10.0, round($base, 2)));
    }

    /**
     * Read minimum AI confidence threshold for Telegram dispatch.
     */
    public function getMinAiConfidence(): float
    {
        try {
            $stmt = $this->pdo->prepare("SELECT setting_value FROM bot_settings WHERE setting_key = 'min_ai_confidence' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();

            if ($val !== false && is_numeric($val)) {
                return (float) $val;
            }
        } catch (Throwable $e) {}

        return 60.00;
    }

    /**
     * Consolidate overlapping / adjacent candidate setups into distinct price-zone clusters,
     * select the setup with the highest AI confidence per cluster, merge other pattern names into confluences,
     * and select the single best setup per pair/direction (at most 1 per pair).
     *
     * @param array<array> $candidates High-conviction candidates for a symbol across all timeframes
     * @param float $tolerancePct Price variance threshold (default 0.008 = 0.8%)
     * @return array<array> Consolidated best setups (at most 1 per pair)
     */
    public function consolidateAndSelectBestSetups(array $candidates, float $tolerancePct = 0.008): array
    {
        if (empty($candidates)) {
            return [];
        }

        // 1. Separate candidates by direction
        $byDirection = [];
        foreach ($candidates as $cand) {
            $dir = strtoupper($cand['direction'] ?? 'LONG');
            $byDirection[$dir][] = $cand;
        }

        $bestByDirection = [];

        foreach ($byDirection as $dir => $list) {
            // Sort candidates descending by AI confidence score
            usort($list, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });

            // Cluster overlapping / adjacent setups
            $clusters = [];
            foreach ($list as $cand) {
                $candLow  = (float) ($cand['entry_zone_low'] ?? 0);
                $candHigh = (float) ($cand['entry_zone_high'] ?? 0);
                $candMid  = ($candLow + $candHigh) / 2.0;

                $matchedClusterIndex = null;
                foreach ($clusters as $idx => $cluster) {
                    $leader = $cluster['leader'];
                    $leaderLow  = (float) ($leader['entry_zone_low'] ?? 0);
                    $leaderHigh = (float) ($leader['entry_zone_high'] ?? 0);
                    $leaderMid  = ($leaderLow + $leaderHigh) / 2.0;

                    // Condition A: Entry zones overlap
                    $overlaps = (max($candLow, $leaderLow) <= min($candHigh, $leaderHigh));

                    // Condition B: Midpoint price variance <= tolerancePct (0.8%)
                    $variance = abs($candMid - $leaderMid) / max(1e-8, min($candMid, $leaderMid));

                    if ($overlaps || $variance <= $tolerancePct) {
                        $matchedClusterIndex = $idx;
                        break;
                    }
                }

                if ($matchedClusterIndex !== null) {
                    $clusters[$matchedClusterIndex]['members'][] = $cand;
                } else {
                    $clusters[] = [
                        'leader'  => $cand,
                        'members' => [$cand],
                    ];
                }
            }

            // Consolidate confluences within each cluster
            $consolidatedClusters = [];
            foreach ($clusters as $cluster) {
                $leader = $cluster['leader'];
                $confluencesList = $this->extractConfluencesList($leader['confluences'] ?? []);

                foreach ($cluster['members'] as $member) {
                    if ($member === $leader) {
                        continue;
                    }

                    // Convert overlapping pattern type into confluence tag
                    $tag = $this->patternTypeToConfluenceTag($member['signal_type'] ?? '');
                    if ($tag !== '' && !in_array($tag, $confluencesList, true)) {
                        $confluencesList[] = $tag;
                    }

                    // Import any other confluences from this member
                    $memberConfs = $this->extractConfluencesList($member['confluences'] ?? []);
                    foreach ($memberConfs as $mc) {
                        if (!in_array($mc, $confluencesList, true)) {
                            $confluencesList[] = $mc;
                        }
                    }

                    // Mark multi-timeframe confirmation if patterns span multiple timeframes
                    if (($member['timeframe'] ?? '') !== ($leader['timeframe'] ?? '')) {
                        $mtfTag = 'MTF_' . strtoupper((string)$member['timeframe']) . '_POI';
                        if (!in_array($mtfTag, $confluencesList, true)) {
                            $confluencesList[] = $mtfTag;
                        }
                    }
                }

                $leader['confluences'] = json_encode(array_values($confluencesList));
                $consolidatedClusters[] = $leader;
            }

            // Select the single highest-scoring cluster setup for this direction
            usort($consolidatedClusters, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });

            if (!empty($consolidatedClusters[0])) {
                $bestByDirection[$dir] = $consolidatedClusters[0];
            }
        }

        // To guarantee at most 1 distinct high-conviction setup per pair per scan:
        // If both LONG and SHORT candidates passed, select the one with the highest AI confidence score.
        if (count($bestByDirection) > 1) {
            usort($bestByDirection, static function ($a, $b) {
                return ($b['ai_confidence_score'] <=> $a['ai_confidence_score']);
            });
            return [$bestByDirection[0]];
        }

        return array_values($bestByDirection);
    }

    /**
     * Map a raw SMC signal type into a standard confluence tag.
     */
    private function patternTypeToConfluenceTag(string $type): string
    {
        $u = strtoupper(trim($type));
        if ($u === '') return '';
        if (str_contains($u, 'FVG')) return 'FVG_CONFLUENCE';
        if (str_contains($u, 'BPR')) return 'BPR_CONFLUENCE';
        if (str_contains($u, 'ORDER_BLOCK') || str_contains($u, '_OB')) return 'ORDER_BLOCK_CONFLUENCE';
        if (str_contains($u, 'BREAKER')) return 'BREAKER_CONFLUENCE';
        if (str_contains($u, 'IDM') || str_contains($u, 'INDUCEMENT')) return 'IDM_CONFLUENCE';
        if (str_contains($u, 'EQH') || str_contains($u, 'EQL')) return 'EQH_EQL_CONFLUENCE';
        if (str_contains($u, 'SWEEP') || str_contains($u, 'LIQUIDITY')) return 'LIQUIDITY_SWEEP_CONFLUENCE';
        if (str_contains($u, 'CHOCH')) return 'CHOCH_CONFLUENCE';
        if (str_contains($u, 'BOS')) return 'BOS_CONFLUENCE';
        return $u . '_CONFLUENCE';
    }

    /**
     * Extract a clean array of string confluences from array, json, or comma-separated string.
     *
     * @param mixed $confluences
     * @return array<string>
     */
    private function extractConfluencesList($confluences): array
    {
        if (empty($confluences)) {
            return [];
        }
        if (is_array($confluences)) {
            return array_values(array_filter(array_map('strval', $confluences)));
        }
        if (is_string($confluences)) {
            $decoded = json_decode($confluences, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('strval', $decoded)));
            }
            $parts = explode(',', $confluences);
            return array_values(array_filter(array_map('trim', $parts)));
        }
        return [];
    }

    /**
     * Format and fit confluences array into smc_signals varchar(255) column safely.
     */
    private function formatConfluencesForDb($confluences): ?string
    {
        $list = $this->extractConfluencesList($confluences);
        if (empty($list)) {
            return null;
        }

        $json = json_encode(array_values($list));
        if ($json === false) {
            return null;
        }

        // varchar(255) safety boundary
        while (strlen($json) > 250 && count($list) > 1) {
            array_pop($list);
            $json = json_encode(array_values($list));
        }

        return $json;
    }
}
