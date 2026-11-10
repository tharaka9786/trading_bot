<?php
$file = 'c:/wamp64/www/Trading_bot/engine/binance_api.php';
$content = file_get_contents($file);

// 1. Add static cache variables
$target1 = '    private array $lastDiagnostics = [];';
$replacement1 = "    private array \$lastDiagnostics = [];\n    private static array \$fundingRateCache = [];\n    private static array \$openInterestCache = [];";
if (strpos($content, "\r\n") !== false) {
    $replacement1 = str_replace("\n", "\r\n", $replacement1);
}
$content = str_replace($target1, $replacement1, $content);

// 2. Add caching to getFundingRate
$targetFunding = <<<'PHP'
    public function getFundingRate(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
PHP;

$replaceFunding = <<<'PHP'
    public function getFundingRate(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $now = time();
            if (isset(self::$fundingRateCache[$symbol]) && (self::$fundingRateCache[$symbol]['expires'] > $now)) {
                return self::$fundingRateCache[$symbol]['rate'];
            }
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetFunding = str_replace("\n", "\r\n", $targetFunding);
    $replaceFunding = str_replace("\n", "\r\n", $replaceFunding);
}
$content = str_replace($targetFunding, $replaceFunding, $content);

$targetSaveFunding = <<<'PHP'
                if (isset($last['fundingRate']) && is_numeric($last['fundingRate'])) {
                    return (float) $last['fundingRate'];
                }
PHP;

$replaceSaveFunding = <<<'PHP'
                if (isset($last['fundingRate']) && is_numeric($last['fundingRate'])) {
                    $rate = (float) $last['fundingRate'];
                    self::$fundingRateCache[$symbol] = ['rate' => $rate, 'expires' => time() + 300];
                    return $rate;
                }
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetSaveFunding = str_replace("\n", "\r\n", $targetSaveFunding);
    $replaceSaveFunding = str_replace("\n", "\r\n", $replaceSaveFunding);
}
$content = str_replace($targetSaveFunding, $replaceSaveFunding, $content);

// 3. Add caching to getOpenInterest
$targetOI = <<<'PHP'
    public function getOpenInterest(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
PHP;

$replaceOI = <<<'PHP'
    public function getOpenInterest(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $now = time();
            if (isset(self::$openInterestCache[$symbol]) && (self::$openInterestCache[$symbol]['expires'] > $now)) {
                return self::$openInterestCache[$symbol]['oi'];
            }
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetOI = str_replace("\n", "\r\n", $targetOI);
    $replaceOI = str_replace("\n", "\r\n", $replaceOI);
}
$content = str_replace($targetOI, $replaceOI, $content);

$targetSaveOI = <<<'PHP'
            if (is_array($data) && isset($data['openInterest']) && is_numeric($data['openInterest'])) {
                return (float) $data['openInterest'];
            }
PHP;

$replaceSaveOI = <<<'PHP'
            if (is_array($data) && isset($data['openInterest']) && is_numeric($data['openInterest'])) {
                $oi = (float) $data['openInterest'];
                self::$openInterestCache[$symbol] = ['oi' => $oi, 'expires' => time() + 120];
                return $oi;
            }
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetSaveOI = str_replace("\n", "\r\n", $targetSaveOI);
    $replaceSaveOI = str_replace("\n", "\r\n", $replaceSaveOI);
}
$content = str_replace($targetSaveOI, $replaceSaveOI, $content);

file_put_contents($file, $content);
echo "binance_api.php patched with caching!\n";

