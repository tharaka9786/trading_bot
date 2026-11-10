<?php
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/Trading_bot/chart.php?symbol=BTCUSDT&interval=15&direction=LONG&entry_low=68200&entry_high=68400&sl=67500&tp1=69800&tp2=70500&pnl_r=2.5&ai=88.5';
$_GET = [
    'symbol' => 'BTCUSDT',
    'interval' => '15',
    'direction' => 'LONG',
    'entry_low' => '68200',
    'entry_high' => '68400',
    'sl' => '67500',
    'tp1' => '69800',
    'tp2' => '70500',
    'pnl_r' => '2.5',
    'ai' => '88.5'
];

ob_start();
include __DIR__ . '/../chart.php';
$html = ob_get_clean();

$checks = [
    'BTC Symbol' => strpos($html, 'symbol: "BTCUSDT"') !== false,
    'LONG Direction' => strpos($html, 'direction: "LONG"') !== false,
    'BTC TV Symbol' => strpos($html, 'tvSymbol: "BINANCE:BTCUSDT.P"') !== false,
    'AI Pill 88.5%' => strpos($html, '88.5% AI Win Conf.') !== false,
    'PnL Chip +2.5R' => strpos($html, '+2.5R') !== false,
    'LONG Direction Marker' => strpos($html, '🔼 LONG ENTRY') !== false,
    'Winner Marker' => strpos($html, '🎯 WINNER (+2.5R)') !== false,
    'Precision 2' => strpos($html, 'precision: 2') !== false,
];

foreach ($checks as $name => $passed) {
    echo ($passed ? "[PASS] " : "[FAIL] ") . $name . "\n";
}

