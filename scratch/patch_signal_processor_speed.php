<?php
$file = 'c:/wamp64/www/Trading_bot/engine/signal_processor.php';
$content = file_get_contents($file);

// 1. Update detectSmtDivergence signature and body
$targetSmt = <<<'PHP'
    public function detectSmtDivergence(): array
    {
        $result = ['bullish_smt' => false, 'bearish_smt' => false];

        try {
            $btcCandles = $this->api->getKlines('BTCUSDT', '15m', 40);
            $ethCandles = $this->api->getKlines('ETHUSDT', '15m', 40);
PHP;

$replaceSmt = <<<'PHP'
    public function detectSmtDivergence(?array $btcCandles = null, ?array $ethCandles = null): array
    {
        $result = ['bullish_smt' => false, 'bearish_smt' => false];

        try {
            if ($btcCandles === null || count($btcCandles) < 15) {
                $btcCandles = $this->api->getKlines('BTCUSDT', '15m', 40);
            }
            if ($ethCandles === null || count($ethCandles) < 15) {
                $ethCandles = $this->api->getKlines('ETHUSDT', '15m', 40);
            }
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetSmt = str_replace("\n", "\r\n", $targetSmt);
    $replaceSmt = str_replace("\n", "\r\n", $replaceSmt);
}
$content = str_replace($targetSmt, $replaceSmt, $content);

// 2. In runScan, move getBatchKlines before SMT detection and pass cached klines
$targetRunScanTop = <<<'PHP'
        // 1. Detect active intermarket SMT divergence & Cache BTC klines for cross-market comparison
        $smt = $this->detectSmtDivergence();
        $btc15mCandles = [];
        try {
            $btc15mCandles = $this->api->getKlines('BTCUSDT', '15m', 40);
        } catch (Throwable $e) {}

        // Parallel Kline Retrieval: Batch fetch 15m & 1h klines concurrently for all pairs (< 1.2s total latency)
        $klineRequests = [];
        foreach ($pairs as $p) {
            foreach ($timeframes as $tf) {
                $klineRequests[] = ['symbol' => $p, 'interval' => $tf];
            }
        }
        $batchCandles = [];
        try {
            $batchCandles = $this->api->getBatchKlines($klineRequests, 100);
        } catch (Throwable $e) {
            $stats['errors'][] = "Batch kline fetch warning: " . $e->getMessage();
        }
PHP;

$replaceRunScanTop = <<<'PHP'
        // Parallel Kline Retrieval: Batch fetch 15m & 1h klines concurrently for all pairs (< 1.2s total latency)
        $klineRequests = [];
        foreach ($pairs as $p) {
            foreach ($timeframes as $tf) {
                $klineRequests[] = ['symbol' => $p, 'interval' => $tf];
            }
        }
        $batchCandles = [];
        try {
            $batchCandles = $this->api->getBatchKlines($klineRequests, 100);
        } catch (Throwable $e) {
            $stats['errors'][] = "Batch kline fetch warning: " . $e->getMessage();
        }

        // Detect active intermarket SMT divergence using batch klines (0ms extra network latency)
        $btc15mCandles = $batchCandles['BTCUSDT|15m'] ?? [];
        $eth15mCandles = $batchCandles['ETHUSDT|15m'] ?? [];
        $smt = $this->detectSmtDivergence($btc15mCandles, $eth15mCandles);
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetRunScanTop = str_replace("\n", "\r\n", $targetRunScanTop);
    $replaceRunScanTop = str_replace("\n", "\r\n", $replaceRunScanTop);
}
$content = str_replace($targetRunScanTop, $replaceRunScanTop, $content);

// 3. Remove usleep(100000) inside pairs loop
$targetSleep = <<<'PHP'
        foreach ($pairs as $symbolIndex => $symbol) {
            // Polite 100ms sleep between symbols to preserve Binance API rate limits
            if ($symbolIndex > 0) {
                usleep(100000);
            }
PHP;

$replaceSleep = <<<'PHP'
        foreach ($pairs as $symbolIndex => $symbol) {
PHP;

if (strpos($content, "\r\n") !== false) {
    $targetSleep = str_replace("\n", "\r\n", $targetSleep);
    $replaceSleep = str_replace("\n", "\r\n", $replaceSleep);
}
$content = str_replace($targetSleep, $replaceSleep, $content);

file_put_contents($file, $content);
echo "signal_processor.php patched for high-speed batch execution!\n";

