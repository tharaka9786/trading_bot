<?php
// 1. Patch chart.php
$chartFile = 'C:/wamp64/www/Trading_bot/chart.php';
$chartRaw = file_get_contents($chartFile);
$chartSrc = str_replace("\r\n", "\n", $chartRaw);

$chartOldInterval = <<<'PHP'
// 2. Interval resolution
$rawInterval = strtolower(trim((string) ($_GET['interval'] ?? '15')));
$binanceIntervalMap = [
    '1' => '1m', '1m' => '1m',
    '3' => '3m', '3m' => '3m',
    '5' => '5m', '5m' => '5m',
    '15' => '15m', '15m' => '15m',
    '30' => '30m', '30m' => '30m',
    '45' => '45m', '45m' => '45m',
    '60' => '1h', '1h' => '1h',
    '120' => '2h', '2h' => '2h',
    '180' => '3h', '3h' => '3h',
    '240' => '4h', '4h' => '4h',
    'd' => '1d', '1d' => '1d', 'daily' => '1d',
    'w' => '1w', '1w' => '1w',
];
$binanceInterval = $binanceIntervalMap[$rawInterval] ?? '15m';

$tvIntervalMap = [
    '1' => '1', '1m' => '1',
    '3' => '3', '3m' => '3',
    '5' => '5', '5m' => '5',
    '15' => '15', '15m' => '15',
    '30' => '30', '30m' => '30',
    '45' => '45', '45m' => '45',
    '60' => '60', '1h' => '60',
    '120' => '120', '2h' => '120',
    '180' => '180', '3h' => '180',
    '240' => '240', '4h' => '240',
    'd' => 'D', '1d' => 'D', 'daily' => 'D',
    'w' => 'W', '1w' => 'W',
];
$intervalNumeric = $tvIntervalMap[$rawInterval] ?? (preg_replace('/[^0-9]/', '', $rawInterval) ?: '15');
PHP;

$chartNewInterval = <<<'PHP'
// 2. Interval resolution & strict bi-directional normalization mapping
$rawInterval = strtolower(trim((string) ($_GET['interval'] ?? '15m')));

// Map to Binance Futures Kline Interval
$binanceIntervalMap = [
    '1'     => '1m',
    '1m'    => '1m',
    '3'     => '3m',
    '3m'    => '3m',
    '5'     => '5m',
    '5m'    => '5m',
    '15'    => '15m',
    '15m'   => '15m',
    '30'    => '30m',
    '30m'   => '30m',
    '45'    => '45m',
    '45m'   => '45m',
    '1h'    => '1h',
    '60'    => '1h',
    '60m'   => '1h',
    '2h'    => '2h',
    '120'   => '2h',
    '3h'    => '3h',
    '180'   => '3h',
    '4h'    => '4h',
    '240'   => '4h',
    '1d'    => '1d',
    'd'     => '1d',
    'daily' => '1d',
    '1w'    => '1w',
    'w'     => '1w',
];

// Map to TradingView Standard Widget Resolution
$tvResolutionMap = [
    '1m'  => '1',
    '3m'  => '3',
    '5m'  => '5',
    '15m' => '15',
    '30m' => '30',
    '45m' => '45',
    '1h'  => '60',
    '2h'  => '120',
    '3h'  => '180',
    '4h'  => '240',
    '1d'  => 'D',
    '1w'  => 'W',
];

$binanceInterval = $binanceIntervalMap[$rawInterval] ?? '15m';
$tvResolution    = $tvResolutionMap[$binanceInterval] ?? '15';
$intervalNumeric = $tvResolution;
PHP;

if (strpos($chartSrc, $chartOldInterval) === false) {
    die("ERROR: Could not find chartOldInterval in chart.php\n");
}
$chartSrc = str_replace($chartOldInterval, $chartNewInterval, $chartSrc);
echo "✅ Updated interval resolution in chart.php\n";

// Update HUD symbol display to include timeframe badge pill:
$hudOldSymbol = '<span class="hud-symbol"><?php echo htmlspecialchars($symbol); ?></span>';
$hudNewSymbol = '<span class="hud-symbol"><?php echo htmlspecialchars($symbol); ?></span><span class="hud-tf-pill" style="background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.35);color:#38bdf8;padding:2px 7px;border-radius:4px;font-size:11px;font-weight:700;font-family:\'JetBrains Mono\',monospace;letter-spacing:0.5px;">⚡ <?php echo htmlspecialchars($binanceInterval); ?></span>';

if (strpos($chartSrc, $hudOldSymbol) !== false) {
    $chartSrc = str_replace($hudOldSymbol, $hudNewSymbol, $chartSrc);
    echo "✅ Added timeframe badge pill to HUD in chart.php\n";
} else {
    echo "⚠️ hudOldSymbol not found in chart.php\n";
}

// Update JS CONFIG to inject tvResolution
$configOld = <<<'JS'
                binanceInterval: "<?php echo htmlspecialchars($binanceInterval, ENT_QUOTES, 'UTF-8'); ?>",
                intervalNumeric: "<?php echo htmlspecialchars($intervalNumeric, ENT_QUOTES, 'UTF-8'); ?>",
JS;
$configNew = <<<'JS'
                binanceInterval: "<?php echo htmlspecialchars($binanceInterval, ENT_QUOTES, 'UTF-8'); ?>",
                tvResolution: "<?php echo htmlspecialchars($tvResolution, ENT_QUOTES, 'UTF-8'); ?>",
                intervalNumeric: "<?php echo htmlspecialchars($tvResolution, ENT_QUOTES, 'UTF-8'); ?>",
JS;

if (strpos($chartSrc, $configOld) !== false) {
    $chartSrc = str_replace($configOld, $configNew, $chartSrc);
    echo "✅ Updated JS CONFIG in chart.php\n";
} else {
    echo "⚠️ configOld not found in chart.php\n";
}

// Update TradingView Mode B widget interval
$tvWidgetOld = '"interval": CONFIG.intervalNumeric,';
$tvWidgetNew = '"interval": CONFIG.tvResolution || CONFIG.intervalNumeric,';
if (strpos($chartSrc, $tvWidgetOld) !== false) {
    $chartSrc = str_replace($tvWidgetOld, $tvWidgetNew, $chartSrc);
    echo "✅ Updated Mode B widget interval in chart.php\n";
}

$chartSrcCrlf = str_replace("\n", "\r\n", $chartSrc);
file_put_contents($chartFile, $chartSrcCrlf);
echo "✅ Successfully written chart.php (" . strlen($chartSrcCrlf) . " bytes)\n";

// 2. Patch api/get_chart_klines.php
$apiFile = 'C:/wamp64/www/Trading_bot/api/get_chart_klines.php';
$apiRaw = file_get_contents($apiFile);
$apiSrc = str_replace("\r\n", "\n", $apiRaw);

$apiOld = <<<'PHP'
$rawInterval = strtolower(trim((string) ($_GET['interval'] ?? '15m')));
$validIntervals = ['1m', '3m', '5m', '15m', '30m', '1h', '2h', '4h', '6h', '8h', '12h', '1d'];
$interval = in_array($rawInterval, $validIntervals, true) ? $rawInterval : '15m';
PHP;

$apiNew = <<<'PHP'
$rawInterval = strtolower(trim((string) ($_GET['interval'] ?? '15m')));

// Strict Bi-Directional Timeframe Mapping to Binance Futures Kline Interval
$binanceIntervalMap = [
    '1'     => '1m',
    '1m'    => '1m',
    '3'     => '3m',
    '3m'    => '3m',
    '5'     => '5m',
    '5m'    => '5m',
    '15'    => '15m',
    '15m'   => '15m',
    '30'    => '30m',
    '30m'   => '30m',
    '45'    => '45m',
    '45m'   => '45m',
    '1h'    => '1h',
    '60'    => '1h',
    '60m'   => '1h',
    '2h'    => '2h',
    '120'   => '2h',
    '3h'    => '3h',
    '180'   => '3h',
    '4h'    => '4h',
    '240'   => '4h',
    '1d'    => '1d',
    'd'     => '1d',
    'daily' => '1d',
    '1w'    => '1w',
    'w'     => '1w',
];

$interval = $binanceIntervalMap[$rawInterval] ?? '15m';
PHP;

if (strpos($apiSrc, $apiOld) === false) {
    die("ERROR: Could not find apiOld in api/get_chart_klines.php\n");
}
$apiSrc = str_replace($apiOld, $apiNew, $apiSrc);
$apiSrcCrlf = str_replace("\n", "\r\n", $apiSrc);
file_put_contents($apiFile, $apiSrcCrlf);
echo "✅ Successfully written api/get_chart_klines.php (" . strlen($apiSrcCrlf) . " bytes)\n";

