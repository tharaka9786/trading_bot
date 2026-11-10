<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../engine/binance_api.php';
require_once __DIR__ . '/../engine/smc_detector.php';
require_once __DIR__ . '/../engine/htf_bias_engine.php';

$pdo = getDbConnection(true);
$api = new BinanceAPI();
$detector = new SMCDetector();
$htfEngine = new HTFBiasEngine($api);

$pairs = getActiveTradingPairs();
$timeframes = ['15m', '1h'];

echo "Profiling scan components:\n";

// 1. Batch klines
$t0 = microtime(true);
$klineRequests = [];
foreach ($pairs as $p) {
    foreach ($timeframes as $tf) {
        $klineRequests[] = ['symbol' => $p, 'interval' => $tf];
    }
}
$batchCandles = $api->getBatchKlines($klineRequests, 100);
$tBatch = round(microtime(true) - $t0, 3);
echo "1. Batch Klines for " . count($klineRequests) . " series: {$tBatch}s (count: " . count($batchCandles) . ")\n";

// 2. Loop pairs
foreach ($pairs as $symbol) {
    $tSym = microtime(true);
    
    $tFR = microtime(true);
    $funding = $api->getFundingRate($symbol);
    $dFR = round((microtime(true) - $tFR) * 1000, 1);
    
    $tOI = microtime(true);
    $oi = $api->getOpenInterest($symbol);
    $dOI = round((microtime(true) - $tOI) * 1000, 1);
    
    $tHTF = microtime(true);
    $htfBias = $htfEngine->calculatePairBias($symbol);
    $dHTF = round((microtime(true) - $tHTF) * 1000, 1);
    
    $tDet = microtime(true);
    foreach ($timeframes as $tf) {
        $candles = $batchCandles["{$symbol}|{$tf}"] ?? [];
        if (!empty($candles)) {
            $sigs = $detector->detectAll($candles, $symbol, $tf, null, 1000, 1, 10, 0);
        }
    }
    $dDet = round((microtime(true) - $tDet) * 1000, 1);
    
    $totalSym = round(microtime(true) - $tSym, 3);
    echo "  - {$symbol}: Total={$totalSym}s (FR:{$dFR}ms, OI:{$dOI}ms, HTF:{$dHTF}ms, Detect:{$dDet}ms)\n";
}

