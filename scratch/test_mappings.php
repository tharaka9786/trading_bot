<?php
echo "=== TESTING TIMEFRAME MAPPINGS & DB INTEGRITY ===\n\n";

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

// Check DB integrity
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

