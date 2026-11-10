<?php
/**
 * Binance SMC Trading Bot - Binance USDT-M Futures Data Ingestion Module
 * Exclusively communicates with Binance USDT-M Futures API (FAPI).
 * Features Multi-Endpoint Failover, SSL Auto-Fallback for WAMP, and Detailed Diagnostics.
 */

declare(strict_types=1);

class BinanceAPIException extends Exception
{
    private array $diagnosticDetails = [];

    public function __construct(string $message, int $code = 0, ?Throwable $previous = null, array $diagnosticDetails = [])
    {
        parent::__construct($message, $code, $previous);
        $this->diagnosticDetails = $diagnosticDetails;
    }

    public function getDiagnosticDetails(): array
    {
        return $this->diagnosticDetails;
    }
}

class BinanceAPI
{
    /**
     * Binance USDT-M Futures Public Endpoints Cluster
     */
    public const DEFAULT_FUTURES_ENDPOINTS = [
        'https://fapi.binance.com',
        'https://fapi1.binance.com',
        'https://fapi2.binance.com',
        'https://fapi3.binance.com',
    ];

    private array $endpoints;
    private ?string $activeEndpoint = null;
    private int $timeout;
    private string $userAgent;
    private bool $allowInsecureLocalSsl;
    private bool $usedSslFallback = false;
    private array $lastDiagnostics = [];
    private static array $fundingRateCache = [];
    private static array $openInterestCache = [];

    /**
     * @param array<string>|null $endpoints Candidate Futures base URLs
     * @param int $timeout cURL timeout in seconds (default 15s)
     * @param string $userAgent Realistic desktop browser User-Agent
     * @param bool $allowInsecureLocalSsl Allow auto-fallback to bypass SSL peer verification for localhost/WAMP
     */
    public function __construct(
        ?array $endpoints = null,
        int $timeout = 6,
        string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        bool $allowInsecureLocalSsl = true
    ) {
        $this->endpoints = $endpoints ?? self::DEFAULT_FUTURES_ENDPOINTS;
        $this->timeout = min($timeout, 6);
        $this->userAgent = $userAgent;
        $this->allowInsecureLocalSsl = $allowInsecureLocalSsl;
    }

    /**
     * Fetch USDT-M Futures klines / candlestick data for a given symbol and interval.
     *
     * @param string $symbol Futures contract pair (e.g. BTCUSDT, ETHUSDT)
     * @param string $interval Candlestick interval (e.g. 15m, 1h, 4h)
     * @param int $limit Number of candles (1 to 1500)
     * @return array<int, array{
     *     open_time: int,
     *     open: float,
     *     high: float,
     *     low: float,
     *     close: float,
     *     volume: float,
     *     close_time: int,
     *     is_closed: bool
     * }> Chronologically sorted candles (oldest to newest)
     */
    public function getKlines(
        string $symbol = 'BTCUSDT',
        string $interval = '15m',
        int $limit = 100,
        ?int $startTime = null,
        ?int $endTime = null
    ): array {
        try {
            $symbol = strtoupper(trim($symbol));
            $limit = max(1, min($limit, 1500));

            $params = [
                'symbol'   => $symbol,
                'interval' => $interval,
                'limit'    => $limit,
            ];

            if ($startTime !== null) {
                $params['startTime'] = $startTime;
            }
            if ($endTime !== null) {
                $params['endTime'] = $endTime;
            }

            $rawData = $this->requestWithFailover('/fapi/v1/klines', $params);

            if (!is_array($rawData)) {
                return [];
            }

            $nowMs = (int) round(microtime(true) * 1000);
            $candles = [];

            foreach ($rawData as $item) {
                if (!is_array($item) || count($item) < 7) {
                    continue;
                }

                $openTime = (int) $item[0];
                $closeTime = (int) $item[6];

                $candles[] = [
                    'open_time'          => $openTime,
                    'open_time_colombo'  => self::formatMsToColomboTime($openTime),
                    'open'               => (float) $item[1],
                    'high'               => (float) $item[2],
                    'low'                => (float) $item[3],
                    'close'              => (float) $item[4],
                    'volume'             => (float) $item[5],
                    'close_time'         => $closeTime,
                    'close_time_colombo' => self::formatMsToColomboTime($closeTime),
                    'is_closed'          => ($closeTime < $nowMs),
                ];
            }

            // Ensure chronological order (oldest to newest)
            usort($candles, static fn(array $a, array $b): int => $a['open_time'] <=> $b['open_time']);

            return $candles;
        } catch (Throwable $e) {
            // Graceful non-blocking failure: return empty array rather than fatal unhandled exception
            return [];
        }
    }

    /**
     * Convert Binance UTC millisecond timestamp to Asia/Colombo standard datetime string.
     */
    public static function formatMsToColomboTime(int|float $ms): string
    {
        $dt = DateTime::createFromFormat('U.u', sprintf('%.3f', $ms / 1000));
        if ($dt === false) {
            $dt = new DateTime('@' . (int) ($ms / 1000));
        }
        $dt->setTimezone(new DateTimeZone('Asia/Colombo'));
        return $dt->format('Y-m-d H:i:s');
    }

    /**
     * Get 24-hour ticker statistics (price, 24h change %, volume) for a given symbol.
     *
     * @param string $symbol Futures contract pair (e.g. BTCUSDT)
     * @return array|null 24h stats or null on failure
     */
    public function get24hrTicker(string $symbol = 'BTCUSDT'): ?array
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $data = $this->requestWithFailover('/fapi/v1/ticker/24hr', ['symbol' => $symbol]);
            if (is_array($data) && isset($data['lastPrice'])) {
                return [
                    'symbol'             => $data['symbol'],
                    'price'              => (float) $data['lastPrice'],
                    'price_change'       => (float) ($data['priceChange'] ?? 0),
                    'price_change_pct'   => (float) ($data['priceChangePercent'] ?? 0),
                    'high_24h'           => (float) ($data['highPrice'] ?? 0),
                    'low_24h'            => (float) ($data['lowPrice'] ?? 0),
                    'volume_24h'         => (float) ($data['volume'] ?? 0),
                    'quote_volume_24h'   => (float) ($data['quoteVolume'] ?? 0),
                ];
            }
        } catch (Throwable $e) {}

        return null;
    }

    /**
     * Fetch 24hr ticker price change statistics for multiple symbols efficiently.
     * Queries bulk /fapi/v1/ticker/24hr in a single HTTP request and falls back to individual calls if needed.
     *
     * @param array $symbols Array of symbol strings
     * @return array<string, array> Keyed by symbol
     */
    public function getMultiple24hrTickers(array $symbols = ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']): array
    {
        $result = [];
        $symbolsUpper = array_map('strtoupper', $symbols);
        $symbolMap = array_flip($symbolsUpper);

        try {
            $data = $this->requestWithFailover('/fapi/v1/ticker/24hr');
            if (is_array($data)) {
                foreach ($data as $item) {
                    if (isset($item['symbol']) && isset($symbolMap[$item['symbol']])) {
                        $s = $item['symbol'];
                        $result[$s] = [
                            'symbol'           => $s,
                            'price'            => (float) $item['lastPrice'],
                            'price_change'     => (float) ($item['priceChange'] ?? 0),
                            'price_change_pct' => (float) ($item['priceChangePercent'] ?? 0),
                            'high_24h'         => (float) ($item['highPrice'] ?? 0),
                            'low_24h'          => (float) ($item['lowPrice'] ?? 0),
                            'volume_24h'       => (float) ($item['volume'] ?? 0),
                            'quote_volume_24h' => (float) ($item['quoteVolume'] ?? 0),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {}

        // Do not cascade into individual requests if bulk was empty to avoid cascading timeouts
        if (!empty($result)) {
            foreach ($symbolsUpper as $s) {
                if (!isset($result[$s])) {
                    $t = $this->get24hrTicker($s);
                    if ($t !== null) {
                        $result[$s] = $t;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Get the live USDT-M Futures mark/index price for a given symbol.
     *
     * @param string $symbol Futures pair symbol (e.g. BTCUSDT)
     * @return float|null Current price or null on failure
     */
    /**
     * Fetch all live USDT-M Futures ticker prices in a single batch request (Weight = 1).
     *
     * @return array<string, float> Associative map of [symbol => price]
     */
    public function getAllTickerPrices(): array
    {
        try {
            $data = $this->requestWithFailover('/fapi/v1/ticker/price');
            $map = [];
            if (is_array($data)) {
                foreach ($data as $item) {
                    if (isset($item['symbol'], $item['price'])) {
                        $map[$item['symbol']] = (float) $item['price'];
                    }
                }
            }
            return $map;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Fetch klines concurrently for multiple symbols & intervals using curl_multi_exec.
     * Completes all requests in parallel (< 1.5s total latency).
     *
     * @param array<int, array{symbol: string, interval: string}> $requests List of requests
     * @param int $limit Number of candles per request (default 100)
     * @return array<string, array<int, array>> Keyed by "SYMBOL|INTERVAL" containing parsed closed candles
     */
    public function getBatchKlines(array $requests, int $limit = 100): array
    {
        if (empty($requests)) {
            return [];
        }

        $activeBaseUrl = $this->activeEndpoint ?? self::DEFAULT_FUTURES_ENDPOINTS[0];
        $mh = curl_multi_init();
        $handles = [];
        $verifySsl = !($this->usedSslFallback && $this->allowInsecureLocalSsl);

        foreach ($requests as $req) {
            $sym = strtoupper(trim($req['symbol']));
            $intv = trim($req['interval']);
            $key = "{$sym}|{$intv}";

            $url = rtrim($activeBaseUrl, '/') . '/fapi/v1/klines?' . http_build_query([
                'symbol'   => $sym,
                'interval' => $intv,
                'limit'    => $limit,
            ]);

            $ch = curl_init($url);
            $options = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => min($this->timeout, 6),
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_ENCODING       => '',
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/json',
                    'Cache-Control: no-cache',
                ],
            ];

            if ($verifySsl) {
                $options[CURLOPT_SSL_VERIFYPEER] = true;
                $options[CURLOPT_SSL_VERIFYHOST] = 2;
                if (defined('CURLSSLOPT_NATIVE_CA')) {
                    $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
                }
            } else {
                $options[CURLOPT_SSL_VERIFYPEER] = false;
                $options[CURLOPT_SSL_VERIFYHOST] = 0;
            }

            curl_setopt_array($ch, $options);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running && $status === CURLM_OK);

        $results = [];
        $nowMs = (int) round(microtime(true) * 1000);

        foreach ($handles as $key => $ch) {
            $content = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $candles = [];

            if ($code === 200 && !empty($content)) {
                $rawData = json_decode((string) $content, true);
                if (is_array($rawData)) {
                    foreach ($rawData as $item) {
                        if (!is_array($item) || count($item) < 7) {
                            continue;
                        }
                        $openTime = (int) $item[0];
                        $closeTime = (int) $item[6];
                        $isClosed = ($nowMs >= $closeTime);

                        $candles[] = [
                            'open_time'  => $openTime,
                            'open'       => (float) $item[1],
                            'high'       => (float) $item[2],
                            'low'        => (float) $item[3],
                            'close'      => (float) $item[4],
                            'volume'     => (float) $item[5],
                            'close_time' => $closeTime,
                            'is_closed'  => $isClosed,
                        ];
                    }
                }
            }

            $results[$key] = $candles;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        return $results;
    }

    public function getCurrentPrice(string $symbol): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $data = $this->requestWithFailover('/fapi/v1/ticker/price', ['symbol' => $symbol]);

            if (is_array($data) && isset($data['price'])) {
                return (float) $data['price'];
            }

            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Get the latest USDT-M Futures funding rate for a given symbol.
     *
     * @param string $symbol Futures pair symbol (e.g. BTCUSDT)
     * @return float|null Current funding rate (e.g. 0.000100 for 0.0100%) or null on failure
     */
    public function getFundingRate(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $now = time();
            if (isset(self::$fundingRateCache[$symbol]) && (self::$fundingRateCache[$symbol]['expires'] > $now)) {
                return self::$fundingRateCache[$symbol]['rate'];
            }
            $data = $this->requestWithFailover('/fapi/v1/fundingRate', ['symbol' => $symbol, 'limit' => 1]);

            if (is_array($data) && !empty($data)) {
                $last = end($data);
                if (isset($last['fundingRate']) && is_numeric($last['fundingRate'])) {
                    $rate = (float) $last['fundingRate'];
                    self::$fundingRateCache[$symbol] = ['rate' => $rate, 'expires' => time() + 300];
                    return $rate;
                }
            }

            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Get the latest USDT-M Futures open interest for a given symbol.
     *
     * @param string $symbol Futures pair symbol (e.g. BTCUSDT)
     * @return float|null Total open interest contracts or null on failure
     */
    public function getOpenInterest(string $symbol = 'BTCUSDT'): ?float
    {
        try {
            $symbol = strtoupper(trim($symbol));
            $now = time();
            if (isset(self::$openInterestCache[$symbol]) && (self::$openInterestCache[$symbol]['expires'] > $now)) {
                return self::$openInterestCache[$symbol]['oi'];
            }
            $data = $this->requestWithFailover('/fapi/v1/openInterest', ['symbol' => $symbol]);

            if (is_array($data) && isset($data['openInterest']) && is_numeric($data['openInterest'])) {
                $oi = (float) $data['openInterest'];
                self::$openInterestCache[$symbol] = ['oi' => $oi, 'expires' => time() + 120];
                return $oi;
            }

            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Test Binance Futures API connectivity across cluster endpoints.
     *
     * @return bool True if ping succeeds on any cluster endpoint
     */
    public function ping(): bool
    {
        try {
            $res = $this->requestWithFailover('/fapi/v1/ping');
            return is_array($res);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Get Binance Futures server time in milliseconds.
     *
     * @return int Millisecond timestamp
     * @throws BinanceAPIException
     */
    public function getServerTime(): int
    {
        $res = $this->requestWithFailover('/fapi/v1/time');
        if (is_array($res) && isset($res['serverTime'])) {
            return (int) $res['serverTime'];
        }

        throw new BinanceAPIException("Failed to retrieve Binance Futures server time.");
    }

    /**
     * Returns the currently active working base URL.
     */
    public function getActiveBaseUrl(): ?string
    {
        return $this->activeEndpoint;
    }

    /**
     * Indicates whether SSL bypass was applied for local WAMP compatibility.
     */
    public function isUsingSslFallback(): bool
    {
        return $this->usedSslFallback;
    }

    /**
     * Retrieve the last attempt diagnostics log.
     */
    public function getLastDiagnostics(): array
    {
        return $this->lastDiagnostics;
    }

    /**
     * Execute an HTTP request with automatic Multi-Endpoint Failover and SSL error fallback.
     *
     * @param string $endpoint Futures API path (e.g. /fapi/v1/klines)
     * @param array<string, mixed> $params Query parameters
     * @return mixed Decoded JSON payload
     * @throws BinanceAPIException
     */
    private function requestWithFailover(string $endpoint, array $params = []): mixed
    {
        $candidateEndpoints = $this->endpoints;
        if ($this->activeEndpoint !== null) {
            $candidateEndpoints = array_values(array_unique(array_merge([$this->activeEndpoint], $candidateEndpoints)));
        }

        $this->lastDiagnostics = [];
        $lastException = null;

        foreach ($candidateEndpoints as $baseUrl) {
            $diagKey = $baseUrl;

            // Fast-path: If local SSL fallback was already established on this machine, reuse it directly
            $initialVerify = !($this->usedSslFallback && $this->allowInsecureLocalSsl);

            // Attempt 1: Fast request (TLS verified by default, or SSL fallback if previously established)
            try {
                $response = $this->executeCurl($baseUrl, $endpoint, $params, $initialVerify);
                $this->activeEndpoint = $baseUrl;
                $this->lastDiagnostics[$diagKey] = [
                    'status'   => 'success',
                    'ssl_mode' => $initialVerify ? 'verified' : 'local_fallback_insecure',
                    'url'      => $baseUrl . $endpoint,
                ];
                return $response;
            } catch (BinanceAPIException $e) {
                $lastException = $e;
                $details = $e->getDiagnosticDetails();
                $curlErrno = $details['curl_errno'] ?? 0;

                // Reset activeEndpoint if it just failed so failover skips to next cluster endpoint
                if ($this->activeEndpoint === $baseUrl) {
                    $this->activeEndpoint = null;
                }

                // Attempt 2: If failure is SSL-related (60, 51, 35, 77, 83) and verified mode was used
                $isSslIssue = in_array($curlErrno, [60, 51, 35, 77, 83], true);
                if ($initialVerify && $isSslIssue && $this->allowInsecureLocalSsl) {
                    try {
                        $response = $this->executeCurl($baseUrl, $endpoint, $params, false);
                        $this->activeEndpoint = $baseUrl;
                        $this->usedSslFallback = true;
                        $this->lastDiagnostics[$diagKey] = [
                            'status'   => 'success',
                            'ssl_mode' => 'local_fallback_insecure',
                            'url'      => $baseUrl . $endpoint,
                            'note'     => "SSL handshake failed ({$curlErrno}); applied local development SSL bypass.",
                        ];
                        return $response;
                    } catch (BinanceAPIException $sslEx) {
                        $lastException = $sslEx;
                        $this->lastDiagnostics[$diagKey] = [
                            'status'  => 'failed',
                            'details' => $sslEx->getDiagnosticDetails(),
                            'error'   => $sslEx->getMessage(),
                        ];
                    }
                } else {
                    $this->lastDiagnostics[$diagKey] = [
                        'status'  => 'failed',
                        'details' => $details,
                        'error'   => $e->getMessage(),
                    ];
                }
            }
        }

        $diagnosticSummary = [];
        foreach ($this->lastDiagnostics as $url => $diag) {
            $err = $diag['error'] ?? 'Unknown error';
            $diagnosticSummary[] = "[{$url}] => {$err}";
        }

        $compositeMsg = "All Binance Futures cluster endpoints failed. Details:\n" . implode("\n", $diagnosticSummary);
        throw new BinanceAPIException($compositeMsg, 0, $lastException, $this->lastDiagnostics);
    }

    /**
     * Executes single cURL transfer.
     */
    private function executeCurl(string $baseUrl, string $endpoint, array $params, bool $verifySsl): mixed
    {
        $url = rtrim($baseUrl, '/') . $endpoint;
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $ch = curl_init();

        $curlOptions = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => min($this->timeout, 6),
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Cache-Control: no-cache',
            ],
        ];

        if ($verifySsl) {
            $curlOptions[CURLOPT_SSL_VERIFYPEER] = true;
            $curlOptions[CURLOPT_SSL_VERIFYHOST] = 2;
            if (defined('CURLSSLOPT_NATIVE_CA')) {
                $curlOptions[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
            }
        } else {
            $curlOptions[CURLOPT_SSL_VERIFYPEER] = false;
            $curlOptions[CURLOPT_SSL_VERIFYHOST] = 0;
        }

        curl_setopt_array($ch, $curlOptions);

        $response = curl_exec($ch);
        $curlErrno = curl_errno($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $diag = [
            'url'        => $url,
            'curl_errno' => $curlErrno,
            'curl_error' => $curlError,
            'http_code'  => $httpCode,
            'verify_ssl' => $verifySsl,
        ];

        if ($curlErrno !== 0) {
            $errorType = ($curlErrno === 60 || $curlErrno === 51 || $curlErrno === 35) ? 'SSL Error' : 'cURL Network Error';
            throw new BinanceAPIException("{$errorType} [Errno {$curlErrno}]: {$curlError} (Target: {$url})", $curlErrno, null, $diag);
        }

        if ($response === false || $response === '') {
            throw new BinanceAPIException("Empty response received from Binance Futures endpoint [HTTP {$httpCode}] (Target: {$url})", $httpCode, null, $diag);
        }

        $decoded = json_decode((string) $response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new BinanceAPIException("JSON Decode Error: " . json_last_error_msg() . " [Raw: " . substr((string) $response, 0, 120) . "]", 0, null, $diag);
        }

        if ($httpCode !== 200) {
            $errorMsg = is_array($decoded) && isset($decoded['msg'])
                ? "Binance Futures Error [{$decoded['code']}]: {$decoded['msg']}"
                : "Binance Futures API returned HTTP status {$httpCode}";

            throw new BinanceAPIException("{$errorMsg} (Target: {$url})", $httpCode, null, $diag);
        }

        return $decoded;
    }
}
