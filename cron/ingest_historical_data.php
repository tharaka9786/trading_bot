<?php
/**
 * Binance SMC Trading Bot - Multi-Month Historical Dataset Ingestion
 * Safely fetches 1,000 - 1,500 historical candles across pairs (BTCUSDT, ETHUSDT, SOLUSDT)
 * and timeframes (15m, 1h), detects SMC setups with the foundational SMC Theory engine,
 * sequentially resolves trade outcomes (TP1, TP2, SL), and appends records to smc_signals.
 *
 * CRITICAL DATA INTEGRITY:
 * Performs deduplication. No existing records are deleted, truncated, or dropped.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../engine/binance_api.php';
require_once __DIR__ . '/../engine/smc_detector.php';
require_once __DIR__ . '/../engine/signal_processor.php';
require_once __DIR__ . '/../engine/outcome_evaluator.php';

$isCli = (php_sapi_name() === 'cli');

function logIngest(string $msg, string $type = 'info'): void
{
    global $isCli;
    $time = date('Y-m-d H:i:s');
    if ($isCli) {
        $prefix = ($type === 'success') ? "\033[32m[SUCCESS]\033[0m" : (($type === 'error') ? "\033[31m[ERROR]\033[0m" : "\033[36m[INFO]\033[0m");
        echo "[{$time}] {$prefix} {$msg}" . PHP_EOL;
    } else {
        $color = ($type === 'success') ? '#10b981' : (($type === 'error') ? '#ef4444' : '#38bdf8');
        echo "<div style='font-family: monospace; color: {$color}; margin: 3px 0;'>[{$time}] [{$type}] {$msg}</div>";
    }
}

$startTime = microtime(true);

try {
    $pdo = getDbConnection(true);
    $api = new BinanceAPI();
    $detector = new SMCDetector(0.0005);
    $processor = new SignalProcessor($pdo, $api);
    $evaluator = new OutcomeEvaluator($pdo, $api);

    // Initial record check
    $initialCount = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    logIngest("Pre-ingestion historical dataset size: {$initialCount} records.", 'info');

    $pairs = ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'];
    $timeframes = ['15m', '1h'];

    // Prepared statements for deduplication & insertion
    $checkStmt = $pdo->prepare("
        SELECT id FROM `smc_signals`
        WHERE `symbol` = :symbol
          AND `timeframe` = :timeframe
          AND `signal_type` = :signal_type
          AND `created_at` = :created_at
        LIMIT 1
    ");

    $insertStmt = $pdo->prepare("
        INSERT INTO `smc_signals` (
            `symbol`, `timeframe`, `direction`, `signal_type`,
            `entry_zone_high`, `entry_zone_low`, `stop_loss`,
            `target_price`, `target_price_2`, `risk_reward`,
            `status`, `outcome`, `exit_price`, `pnl_r`,
            `triggered_at`, `closed_at`, `created_at`,
            `feat_volume_ratio`, `feat_body_pct`, `feat_htf_aligned`, `feat_fvg_atr`,
            `feat_is_discount_premium`, `feat_liquidity_swept`, `feat_displacement_score`,
            `feat_in_ote_zone`, `feat_is_killzone`, `feat_has_smt`,
            `feat_bos_body_closed`, `feat_is_unmitigated`, `feat_inducement_swept`, `feat_has_eqh_eql`,
            `funding_rate`, `open_interest`,
            `pos_size_qty`, `pos_margin_usd`, `risk_usd`,
            `ai_confidence_score`
        ) VALUES (
            :symbol, :timeframe, :direction, :signal_type,
            :entry_zone_high, :entry_zone_low, :stop_loss,
            :target_price, :target_price_2, :risk_reward,
            :status, :outcome, :exit_price, :pnl_r,
            :triggered_at, :closed_at, :created_at,
            :feat_volume_ratio, :feat_body_pct, :feat_htf_aligned, :feat_fvg_atr,
            :feat_is_discount_premium, :feat_liquidity_swept, :feat_displacement_score,
            :feat_in_ote_zone, :feat_is_killzone, :feat_has_smt,
            :feat_bos_body_closed, :feat_is_unmitigated, :feat_inducement_swept, :feat_has_eqh_eql,
            :funding_rate, :open_interest,
            :pos_size_qty, :pos_margin_usd, :risk_usd,
            :ai_confidence_score
        )
    ");

    $stats = [
        'combinations'    => 0,
        'candles_fetched' => 0,
        'setups_detected' => 0,
        'signals_inserted'=> 0,
        'duplicates_skipped'=> 0,
        'resolved_tp1'    => 0,
        'resolved_tp2'    => 0,
        'resolved_sl'     => 0,
        'still_active'    => 0,
    ];

    foreach ($pairs as $symbol) {
        // Fetch current funding rate & OI baseline
        $fundingRate = $api->getFundingRate($symbol);
        $openInterest = $api->getOpenInterest($symbol);

        foreach ($timeframes as $tf) {
            $stats['combinations']++;
            $candleLimit = ($tf === '1h') ? 1500 : 1200; // 1500 1h candles = ~62 days (2+ months); 1200 15m candles = ~12.5 days

            logIngest("Fetching {$candleLimit} historical candles for {$symbol} ({$tf})...", 'info');
            $candles = $api->getKlines($symbol, $tf, $candleLimit);

            if (empty($candles)) {
                logIngest("No candles returned for {$symbol} ({$tf}). Skipping.", 'error');
                continue;
            }

            $candleCount = count($candles);
            $stats['candles_fetched'] += $candleCount;
            $oldestTime = $candles[0]['open_time_colombo'] ?? 'N/A';
            $newestTime = $candles[$candleCount - 1]['open_time_colombo'] ?? 'N/A';
            logIngest("Ingested {$candleCount} closed candles for {$symbol} {$tf} (Range: {$oldestTime} -> {$newestTime}).", 'success');

            // Detect SMC setups using Foundational SMC Theory engine
            $detectedSetups = $detector->detectAll($candles, $symbol, $tf, null, 2000.0, 1.0, 10, 0);
            $setupCount = count($detectedSetups);
            $stats['setups_detected'] += $setupCount;
            logIngest("Detected {$setupCount} SMC setups for {$symbol} {$tf}.", 'info');

            // Sequentially resolve outcomes and persist non-duplicate setups
            foreach ($detectedSetups as $setup) {
                // Deduplication check
                $checkStmt->execute([
                    ':symbol'      => $setup['symbol'],
                    ':timeframe'   => $setup['timeframe'],
                    ':signal_type' => $setup['signal_type'],
                    ':created_at'  => $setup['created_at'],
                ]);
                $existingId = $checkStmt->fetchColumn();

                if ($existingId !== false) {
                    $stats['duplicates_skipped']++;
                    continue;
                }

                // Evaluate outcome against future historical candles in dataset
                $outcome = 'NONE';
                $exitPrice = null;
                $pnlR = 0.00;
                $closedAt = null;
                $triggeredAt = null;

                if ($setup['status'] === 'TRIGGERED') {
                    $triggeredAt = $setup['created_at'];
                    $evalResult = $evaluator->evaluateSingleTrade($setup, $candles);

                    $outcome = $evalResult['outcome'];
                    $exitPrice = $evalResult['exit_price'];
                    $pnlR = (float) $evalResult['pnl_r'];
                    $closedAt = $evalResult['closed_at'];

                    if ($outcome === 'TP1_HIT') $stats['resolved_tp1']++;
                    elseif ($outcome === 'TP2_HIT') $stats['resolved_tp2']++;
                    elseif ($outcome === 'SL_HIT') $stats['resolved_sl']++;
                    elseif ($outcome === 'ACTIVE') $stats['still_active']++;
                }

                $setup['outcome'] = $outcome;
                $setup['exit_price'] = $exitPrice;
                $setup['pnl_r'] = $pnlR;
                $setup['triggered_at'] = $triggeredAt;
                $setup['closed_at'] = $closedAt;
                $setup['funding_rate'] = $fundingRate;
                $setup['open_interest'] = $openInterest;

                // Compute AI confidence score using expanded feature vector
                $aiConfidence = $processor->computeAiConfidence($setup);
                $setup['ai_confidence_score'] = $aiConfidence;

                // Insert new signal safely
                $insertStmt->execute([
                    ':symbol'                   => $setup['symbol'],
                    ':timeframe'                => $setup['timeframe'],
                    ':direction'                => $setup['direction'],
                    ':signal_type'              => $setup['signal_type'],
                    ':entry_zone_high'          => $setup['entry_zone_high'],
                    ':entry_zone_low'           => $setup['entry_zone_low'],
                    ':stop_loss'                => $setup['stop_loss'],
                    ':target_price'             => $setup['target_price'],
                    ':target_price_2'           => $setup['target_price_2'],
                    ':risk_reward'              => $setup['risk_reward'],
                    ':status'                   => $setup['status'],
                    ':outcome'                  => $outcome,
                    ':exit_price'               => $exitPrice,
                    ':pnl_r'                    => $pnlR,
                    ':triggered_at'             => $triggeredAt,
                    ':closed_at'                => $closedAt,
                    ':created_at'               => $setup['created_at'],
                    ':feat_volume_ratio'        => $setup['feat_volume_ratio'] ?? null,
                    ':feat_body_pct'            => $setup['feat_body_pct'] ?? null,
                    ':feat_htf_aligned'         => $setup['feat_htf_aligned'] ?? 0,
                    ':feat_fvg_atr'             => $setup['feat_fvg_atr'] ?? null,
                    ':feat_is_discount_premium' => $setup['feat_is_discount_premium'] ?? null,
                    ':feat_liquidity_swept'     => $setup['feat_liquidity_swept'] ?? 0,
                    ':feat_displacement_score'  => $setup['feat_displacement_score'] ?? null,
                    ':feat_in_ote_zone'          => $setup['feat_in_ote_zone'] ?? 0,
                    ':feat_is_killzone'          => $setup['feat_is_killzone'] ?? 0,
                    ':feat_has_smt'              => $setup['feat_has_smt'] ?? 0,
                    ':feat_bos_body_closed'      => $setup['feat_bos_body_closed'] ?? 0,
                    ':feat_is_unmitigated'       => $setup['feat_is_unmitigated'] ?? 1,
                    ':feat_inducement_swept'     => $setup['feat_inducement_swept'] ?? 0,
                    ':feat_has_eqh_eql'          => $setup['feat_has_eqh_eql'] ?? 0,
                    ':funding_rate'             => $fundingRate,
                    ':open_interest'            => $openInterest,
                    ':pos_size_qty'             => $setup['pos_size_qty'] ?? null,
                    ':pos_margin_usd'           => $setup['pos_margin_usd'] ?? null,
                    ':risk_usd'                 => $setup['risk_usd'] ?? null,
                    ':ai_confidence_score'      => $aiConfidence,
                ]);

                $stats['signals_inserted']++;
            }
        }
    }

    $finalCount = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    $netAdded = $finalCount - $initialCount;
    $duration = round(microtime(true) - $startTime, 2);

    logIngest("---------------------------------------------------------", 'info');
    logIngest("HISTORICAL DATA INGESTION SUMMARY:", 'success');
    logIngest("- Initial Dataset: {$initialCount} records", 'info');
    logIngest("- Total Historical Candles Ingested: {$stats['candles_fetched']}", 'info');
    logIngest("- SMC Setups Detected: {$stats['setups_detected']}", 'info');
    logIngest("- Duplicates Skipped (Preserved): {$stats['duplicates_skipped']}", 'info');
    logIngest("- New Signals Appended: +{$stats['signals_inserted']} records", 'success');
    logIngest("- Outcomes Resolved: +{$stats['resolved_tp1']} TP1, +{$stats['resolved_tp2']} TP2, -{$stats['resolved_sl']} SL, {$stats['still_active']} active", 'success');
    logIngest("- Final Unified Dataset Size: {$finalCount} records (Net +{$netAdded})", 'success');
    logIngest("- Completed in {$duration}s", 'info');
    logIngest("---------------------------------------------------------", 'info');

} catch (Throwable $e) {
    logIngest("Fatal ingestion error: " . $e->getMessage(), 'error');
}

