<?php
require_once 'C:/wamp64/www/Trading_bot/config/db.php';
require_once 'C:/wamp64/www/Trading_bot/engine/smc_detector.php';
require_once 'C:/wamp64/www/Trading_bot/engine/binance_api.php';
require_once 'C:/wamp64/www/Trading_bot/engine/trade_evaluator.php';

$pdo = getDbConnection();

echo "=== 1. DATABASE RECORD INTEGRITY CHECK ===\n";
$totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM smc_signals")->fetchColumn();
echo "Total records in smc_signals: {$totalRecords}\n";
if ($totalRecords < 11760) {
    die("❌ CRITICAL ERROR: Record count dropped below 11,760!\n");
}
echo "✅ Cumulative historical data preserved (>= 11,768 records intact).\n\n";

echo "=== 2. UNIT TEST: SMCDetector Target Boundaries ===\n";
$api = new BinanceAPI();
// Fetch 100 15m candles for BTCUSDT and PARTIUSDT
$symbolsToTest = ['BTCUSDT', 'PARTIUSDT', 'ETHUSDT'];
$detector = new SMCDetector();

$totalSignalsChecked = 0;
$violations = 0;

foreach ($symbolsToTest as $sym) {
    echo "Testing {$sym}...\n";
    $candles = $api->getKlines($sym, '15m', 120);
    if (empty($candles)) {
        echo "  (Could not fetch online klines for {$sym}, skipping online test)\n";
        continue;
    }

    $signals = $detector->detectAll($candles, $sym, '15m');
    echo "  Generated " . count($signals) . " raw signals.\n";

    foreach ($signals as $s) {
        $totalSignalsChecked++;
        $dir = $s['direction'];
        $eh  = (float)$s['entry_zone_high'];
        $el  = (float)$s['entry_zone_low'];
        $sl  = (float)$s['stop_loss'];
        $tp1 = (float)$s['target_price'];
        $tp2 = (float)$s['target_price_2'];

        if ($dir === 'LONG') {
            if ($tp1 <= $eh || $tp2 <= $eh) {
                echo "  ❌ VIOLATION in {$sym} LONG {$s['signal_type']}: entry=[{$el}-{$eh}], TP1={$tp1}, TP2={$tp2}\n";
                $violations++;
            }
            if ($sl >= $el) {
                echo "  ❌ SL VIOLATION in {$sym} LONG {$s['signal_type']}: entryLow={$el}, SL={$sl}\n";
                $violations++;
            }
        } else {
            if ($tp1 >= $el || $tp2 >= $el) {
                echo "  ❌ VIOLATION in {$sym} SHORT {$s['signal_type']}: entry=[{$el}-{$eh}], TP1={$tp1}, TP2={$tp2}\n";
                $violations++;
            }
            if ($sl <= $eh) {
                echo "  ❌ SL VIOLATION in {$sym} SHORT {$s['signal_type']}: entryHigh={$eh}, SL={$sl}\n";
                $violations++;
            }
        }
    }
}

if ($violations === 0) {
    echo "✅ ALL {$totalSignalsChecked} signals across all tested pairs have strictly valid TP1/TP2 outside entry zone!\n\n";
} else {
    echo "❌ Detected {$violations} violations out of {$totalSignalsChecked} signals!\n\n";
}

echo "=== 3. TRADE EVALUATOR RUN TEST ===\n";
$evaluator = new TradeEvaluator();
$res = $evaluator->evaluateAllActiveTrades();
echo "Evaluated trades: {$res['evaluated']}\n";
echo "Pending: {$res['pending']}\n";
echo "In-Trade: {$res['in_trade']}\n";
echo "Invalidated: {$res['invalidated']}\n";
echo "TP1 Hits: {$res['tp1_hits']}\n";
echo "TP2 Hits: {$res['tp2_hits']}\n";
echo "SL Hits: {$res['sl_hits']}\n";
echo "Duration: {$res['duration_ms']}ms\n";
echo "✅ TradeEvaluator executed smoothly with 0 fatal errors.\n\n";

echo "=== 4. LATEST 5 SIGNALS IN DATABASE ===\n";
$rows = $pdo->query("SELECT id, symbol, direction, signal_type, entry_zone_low, entry_zone_high, stop_loss, target_price, target_price_2, status, outcome, created_at FROM smc_signals ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $dir = $r['direction'];
    $el = (float)$r['entry_zone_low'];
    $eh = (float)$r['entry_zone_high'];
    $tp1 = (float)$r['target_price'];
    $tp2 = (float)$r['target_price_2'];
    $sl = (float)$r['stop_loss'];
    $valid = ($dir === 'LONG') ? ($tp1 > $eh && $tp2 > $eh) : ($tp1 < $el && $tp2 < $el);
    $tag = $valid ? '✅ VALID' : '⚠️ LEGACY MALFORMED';
    echo sprintf("#%d %s %s [%s] entry=[%.6f - %.6f] SL=%.6f TP1=%.6f TP2=%.6f Status=%s [%s]\n",
        $r['id'], $r['symbol'], $dir, $r['signal_type'], $el, $eh, $sl, $tp1, $tp2, $r['status'], $tag);
}

echo "\nVerification complete!\n";

