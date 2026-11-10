<?php
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/Trading_bot/chart.php?symbol=PIPPINUSDT&interval=15&direction=SHORT&entry_low=0.01381&entry_high=0.01390&sl=0.01390&tp1=0.01360&tp2=0.01350';
$_GET = [
    'symbol' => 'PIPPINUSDT',
    'interval' => '15',
    'direction' => 'SHORT',
    'entry_low' => '0.01381',
    'entry_high' => '0.01390',
    'sl' => '0.01390',
    'tp1' => '0.01360',
    'tp2' => '0.01350'
];

ob_start();
include __DIR__ . '/../chart.php';
$html = ob_get_clean();

echo "Rendered HTML Length: " . strlen($html) . " bytes\n";

$checks = [
    'Lightweight Charts Script Tag' => strpos($html, 'lightweight-charts@4.1.3') !== false,
    'TradingView tv.js Tag' => strpos($html, 's3.tradingview.com/tv.js') !== false,
    'Auto-Marked SMC View Button' => strpos($html, '⚡ Auto-Marked SMC View') !== false,
    'Standard TV Widget Button' => strpos($html, '🌐 Standard TV Widget') !== false,
    'CONFIG.symbol = PIPPINUSDT' => strpos($html, 'symbol: "PIPPINUSDT"') !== false,
    'CONFIG.direction = SHORT' => strpos($html, 'direction: "SHORT"') !== false,
    'CONFIG.binanceInterval = 15m' => strpos($html, 'binanceInterval: "15m"') !== false,
    'CONFIG.entryLow = 0.01381' => strpos($html, 'entryLow: 0.01381') !== false,
    'CONFIG.entryHigh = 0.0139' => strpos($html, 'entryHigh: 0.0139') !== false,
    'CONFIG.sl = 0.0139' => strpos($html, 'sl: 0.0139') !== false,
    'CONFIG.tp1 = 0.0136' => strpos($html, 'tp1: 0.0136') !== false,
    'CONFIG.tp2 = 0.0135' => strpos($html, 'tp2: 0.0135') !== false,
    'Precision >= 5' => preg_match('/precision:\s*[5-8]/', $html) === 1,
    'STOP LOSS Line Title' => strpos($html, "🛑 STOP LOSS (-1.0R)") !== false,
    'TARGET 1 Line Title' => strpos($html, "🎯 TARGET 1 (+2.0R)") !== false,
    'TARGET 2 Line Title' => strpos($html, "🎯 TARGET 2 (+3.0R)") !== false,
    'ENTRY Lines Title' => strpos($html, "⚡ ENTRY HIGH") !== false && strpos($html, "⚡ ENTRY LOW") !== false,
    'Direction Marker' => strpos($html, "🔽 SHORT ENTRY") !== false,
    'HUD Entry Formatted' => strpos($html, '0.01381') !== false && strpos($html, '0.01390') !== false,
    'HUD SL Formatted' => strpos($html, '0.01390') !== false,
    'HUD TP1 Formatted' => strpos($html, '0.01360') !== false,
    'HUD TP2 Formatted' => strpos($html, '0.01350') !== false,
    'Mode A active by default' => strpos($html, 'id="btnModeA" class="view-toggle-btn active"') !== false,
];

$allPassed = true;
foreach ($checks as $name => $passed) {
    echo ($passed ? "[PASS] " : "[FAIL] ") . $name . "\n";
    if (!$passed) $allPassed = false;
}

echo "\nResult: " . ($allPassed ? "ALL 22 CHECKS PASSED PERFECTLY!" : "SOME CHECKS FAILED") . "\n";

