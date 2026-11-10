<?php
$url = "https://fapi.binance.com/fapi/v1/klines?symbol=PIPPINUSDT&interval=15m&limit=5";
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_TIMEOUT => 5
]);
$res = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $code\n";
$arr = json_decode((string)$res, true);
if (is_array($arr)) {
    echo "Count: " . count($arr) . "\n";
    echo "Sample candle: " . json_encode($arr[0]) . "\n";
} else {
    echo "Response: $res\n";
}

