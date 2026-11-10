<?php
$_GET['symbol'] = 'PIPPINUSDT';
$_GET['interval'] = '15m';
$_GET['limit'] = 5;

ob_start();
include __DIR__ . '/../api/get_chart_klines.php';
$out = ob_get_clean();

$data = json_decode($out, true);
echo "Proxy Success: " . ($data['success'] ? 'true' : 'false') . "\n";
echo "Candle count: " . ($data['count'] ?? 0) . "\n";
if (!empty($data['candles'])) {
    echo "First candle: " . json_encode($data['candles'][0]) . "\n";
}

