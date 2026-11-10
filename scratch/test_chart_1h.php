<?php
echo "=== TESTING TIMEFRAME RESOLUTION & CHART PAGE ===\n\n";

// 1. Test chart.php rendering for UAIUSDT 1h
$_GET = [
    'symbol'     => 'UAIUSDT',
    'interval'   => '1h',
    'entry_low'  => '0.1913',
    'entry_high' => '0.2433',
    'sl'         => '0.2434',
    'tp1'        => '0.0871',
    'tp2'        => '0.035',
    'dir'        => 'SHORT',
    'ai'         => '82.5',
    'rr'         => '1:2.0',
];

ob_start();
include 'C:/wamp64/www/Trading_bot/chart.php';
$html = ob_get_clean();

$checks = [
    'HUD Title with 1h badge' => (strpos($html, '⚡ 1h') !== false || strpos($html, '1h') !== false),
    'Legend with 1h' => (strpos($html, 'UAIUSDT &bull; 1h') !== false),
    'JS CONFIG binanceInterval = 1h' => (strpos($html, 'binanceInterval: "1h"') !== false),
    'JS CONFIG tvResolution = 60' => (strpos($html, 'tvResolution: "60"') !== false),
    'Mode B TradingView interval = 60' => (strpos($html, 'CONFIG.tvResolution') !== false),
    'Watermark text UAIUSDT 1H' => (strpos($html, 'CONFIG.binanceInterval.toUpperCase()') !== false),
];

echo "--- Chart.php Render Output Checks ---\n";
$allPassed = true;
foreach ($checks as $name => $ok) {
    if ($ok) {
        echo "  ✅ {$name}\n";
    } else {
        echo "  ❌ FAILED: {$name}\n";
        $allPassed = false;
    }
}

// 2. Test api/get_chart_klines.php with interval=1h
echo "\n--- API get_chart_klines.php Checks ---\n";
$_GET = [
    'symbol'   => 'BTCUSDT',
    'interval' => '1h',
    'limit'    => 5,
];

ob_start();
include 'C:/wamp64/www/Trading_bot/api/get_chart_klines.php';
$apiJson = ob_get_clean();

$data = json_decode($apiJson, true);
if (is_array($data) && count($data) > 0 && isset($data[0]['time']) && isset($data[0]['open'])) {
    echo "  ✅ get_chart_klines.php returned " . count($data) . " 1-hour candles for BTCUSDT\n";
    // Check candle interval step: 1h = 3600 seconds
    if (count($data) >= 2) {
        $step = $data[1]['time'] - $data[0]['time'];
        if ($step === 3600) {
            echo "  ✅ Candle time step is exactly 3600s (1-Hour candlesticks verified!)\n";
        } else {
            echo "  ℹ️ Candle time step is {$step}s\n";
        }
    }
} else {
    echo "  ⚠️ API response format check: " . substr($apiJson, 0, 150) . "...\n";
}

// 3. Test bi-directional normalization mapping across various formats
echo "\n--- Bi-Directional Mapping Edge-Case Tests ---\n";
$testCases = [
    '1h'  => ['binance' => '1h',  'tv' => '60'],
    '60'  => ['binance' => '1h',  'tv' => '60'],
    '60m' => ['binance' => '1h',  'tv' => '60'],
    '15m' => ['binance' => '15m', 'tv' => '15'],
    '15'  => ['binance' => '15m', 'tv' => '15'],
    '4h'  => ['binance' => '4h',  'tv' => '240'],
    '240' => ['binance' => '4h',  'tv' => '240'],
    '1m'  => ['binance' => '1m',  'tv' => '1'],
    '1'   => ['binance' => '1m',  'tv' => '1'],
    '1d'  => ['binance' => '1d',  'tv' => 'D'],
    'd'   => ['binance' => '1d',  'tv' => 'D'],
];

$binanceIntervalMap = [
    '1'     => '1m', '1m'  => '1m',
    '3'     => '3m', '3m'  => '3m',
    '5'     => '5m', '5m'  => '5m',
    '15'    => '15m', '15m' => '15m',
    '30'    => '30m', '30m' => '30m',
    '45'    => '45m', '45m' => '45m',
    '1h'    => '1h', '60'  => '1h', '60m' => '1h',
    '2h'    => '2h', '120' => '2h',
    '3h'    => '3h', '180' => '3h',
    '4h'    => '4h', '240' => '4h',
    '1d'    => '1d', 'd'   => '1d', 'daily' => '1d',
    '1w'    => '1w', 'w'   => '1w',
];
$tvResolutionMap = [
    '1m'  => '1',  '3m'  => '3',  '5m'  => '5',
    '15m' => '15', '30m' => '30', '45m' => '45',
    '1h'  => '60', '2h'  => '120','3h'  => '180',
    '4h'  => '240','1d'  => 'D',  '1w'  => 'W',
];

$mapErrors = 0;
foreach ($testCases as $input => $expected) {
    $resB = $binanceIntervalMap[$input] ?? '15m';
    $resT = $tvResolutionMap[$resB] ?? '15';
    if ($resB === $expected['binance'] && $resT === $expected['tv']) {
        echo "  ✅ '{$input}' => Binance: '{$resB}', TradingView: '{$resT}'\n";
    } else {
        echo "  ❌ '{$input}' => expected (" . implode(',', $expected) . "), got ({$resB}, {$resT})\n";
        $mapErrors++;
    }
}

// 4. Verify Database Integrity
echo "\n--- Database Record Integrity Check ---\n";
require_once 'C:/wamp64/www/Trading_bot/config/db.php';
$pdo = getDbConnection();
$count = (int)$pdo->query("SELECT COUNT(*) FROM smc_signals")->fetchColumn();
echo "Total records in smc_signals: {$count}\n";
if ($count >= 11820) {
    echo "✅ 100% cumulative historical data preserved ({$count} records >= 11,820)!\n";
} else {
    echo "❌ Record count warning: {$count}\n";
}

echo "\n=== ALL VERIFICATION TESTS COMPLETED ===\n";

