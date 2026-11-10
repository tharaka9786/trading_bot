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

preg_match('/<script type="text\/javascript">\s*\(function\(\)\s*\{([\s\S]*?)\}\)\(\);\s*<\/script>/', $html, $m);
if (!empty($m[0])) {
    file_put_contents(__DIR__ . '/extracted_chart.js', $m[0]);
    echo "Extracted JS successfully (" . strlen($m[0]) . " bytes)\n";
} else {
    echo "Could not extract JS block\n";
}

