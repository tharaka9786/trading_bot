<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../engine/signal_processor.php';
require_once __DIR__ . '/../engine/trade_evaluator.php';

$pdo = getDbConnection(true);

echo "1. Testing Cadence B (TradeEvaluator)...\n";
$evaluator = new TradeEvaluator($pdo);
$t0 = microtime(true);
$evalRes = $evaluator->evaluateAllActiveTrades();
$elapsedB = round((microtime(true) - $t0) * 1000, 1);
echo "   Cadence B completed in {$elapsedB}ms:\n";
echo "   - Tickers read: {$evalRes['tickers_read']}\n";
echo "   - Evaluated trades: {$evalRes['evaluated']}\n";
echo "   - Pending: {$evalRes['pending']}\n";
echo "   - In Trade: {$evalRes['in_trade']}\n";
echo "   - Triggered: {$evalRes['triggered']}\n";
echo "   - TP1 hits: {$evalRes['tp1_hits']}\n";
echo "   - TP2 hits: {$evalRes['tp2_hits']}\n";
echo "   - SL hits: {$evalRes['sl_hits']}\n";

echo "\n2. Testing Cadence A (SignalProcessor concurrent scan)...\n";
$processor = new SignalProcessor($pdo);
$t1 = microtime(true);
$scanRes = $processor->runScan(false);
$elapsedA = round(microtime(true) - $t1, 2);
echo "   Cadence A completed in {$elapsedA}s:\n";
echo "   - Combinations scanned: {$scanRes['combinations_scanned']}\n";
echo "   - New signals detected: {$scanRes['new_signals_detected']}\n";
echo "   - Signals updated: {$scanRes['signals_updated']}\n";
if (!empty($scanRes['errors'])) {
    echo "   - Errors: " . implode("; ", $scanRes['errors']) . "\n";
}

$total = $pdo->query('SELECT COUNT(*) FROM smc_signals')->fetchColumn();
echo "\nTotal smc_signals count after test: {$total}\n";

