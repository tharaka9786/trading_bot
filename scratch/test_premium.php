<?php
$ch = curl_init('https://fapi.binance.com/fapi/v1/premiumIndex');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
curl_setopt($ch, CURLOPT_ENCODING, '');
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
$raw = curl_exec($ch);
$err = curl_error($ch);
echo "Error: {$err}\nRaw len: " . strlen((string)$raw) . "\n";
$data = json_decode($raw, true);
if (is_array($data)) {
    echo "Count: " . count($data) . "\n";
    echo "First: " . $data[0]['symbol'] . " -> lastFundingRate: " . ($data[0]['lastFundingRate'] ?? 'none') . "\n";
}
