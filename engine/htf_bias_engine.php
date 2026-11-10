<?php
/**
 * Binance SMC Trading Bot - Multi-Timeframe Bias Engine (HTF Alignment Matrix)
 * Evaluates 1D (Macro) and 4H (Intermediate) Market Structure, EMA Regimes,
 * and Dealing Range POIs with 15-minute caching to eliminate counter-trend retail traps.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/binance_api.php';

class HTFBiasEngine
{
    private BinanceAPI $api;
    private string $cacheDir;
    private int $cacheTtlSeconds;
    private static array $memoryCache = [];

    /**
     * @param BinanceAPI|null $api
     * @param string|null $cacheDir Directory for caching HTF bias telemetry
     * @param int $cacheTtlSeconds Cache validity in seconds (default 15 minutes = 900s)
     */
    public function __construct(
        ?BinanceAPI $api = null,
        ?string $cacheDir = null,
        int $cacheTtlSeconds = 900
    ) {
        $this->api = $api ?? new BinanceAPI();
        $this->cacheDir = $cacheDir ?? (__DIR__ . '/../logs');
        $this->cacheTtlSeconds = $cacheTtlSeconds;

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    /**
     * Retrieve cached HTF bias from disk/memory without making network calls.
     * Guaranteed 0ms blocking; returns neutral defaults if cache is missing.
     *
     * @param string $symbol e.g. 'BTCUSDT'
     * @return array
     */
    public function getCachedPairBias(string $symbol): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . "htf_bias_{$symbol}.json";

        // 1. In-memory cache
        if (isset(self::$memoryCache[$symbol]['data'])) {
            $res = self::$memoryCache[$symbol]['data'];
            $res['cached'] = true;
            return $res;
        }

        // 2. Disk cache (accept even if older than TTL to guarantee non-blocking instantaneous renders)
        if (file_exists($cacheFile)) {
            $fileData = @file_get_contents($cacheFile);
            if ($fileData) {
                $json = json_decode($fileData, true);
                if (is_array($json) && isset($json['data']) && is_array($json['data'])) {
                    self::$memoryCache[$symbol] = $json;
                    $res = $json['data'];
                    $res['cached'] = true;
                    return $res;
                }
            }
        }

        // 3. Graceful fallback neutral default
        return [
            'symbol'         => $symbol,
            'daily_bias'     => 'NEUTRAL',
            'four_h_bias'    => 'NEUTRAL',
            'daily_details'  => ['bias' => 'NEUTRAL', 'net_score' => 0, 'current_price' => null],
            'four_h_details' => ['bias' => 'NEUTRAL', 'net_score' => 0, 'current_price' => null],
            'cached'         => true,
            'cached_at'      => 'Cached (Offline/Default)',
            'expires_at'     => 'N/A',
        ];
    }

    /**
     * Calculate Daily and 4H Bias for a given symbol with 15-minute caching.
     *
     * @param string $symbol e.g. 'BTCUSDT', 'ETHUSDT', 'SOLUSDT'
     * @param bool $forceRefresh Bypass cache if true
     * @return array{
     *     symbol: string,
     *     daily_bias: string,
     *     four_h_bias: string,
     *     daily_details: array,
     *     four_h_details: array,
     *     cached: bool,
     *     cached_at: string,
     *     expires_at: string
     * }
     */
    public function calculatePairBias(string $symbol, bool $forceRefresh = false): array
    {
        $symbol = strtoupper(trim($symbol));
        $cacheFile = $this->cacheDir . DIRECTORY_SEPARATOR . "htf_bias_{$symbol}.json";

        // 1. Check in-memory static cache
        $now = time();
        if (!$forceRefresh && isset(self::$memoryCache[$symbol])) {
            $mem = self::$memoryCache[$symbol];
            if (($mem['timestamp'] ?? 0) + $this->cacheTtlSeconds > $now) {
                $res = $mem['data'];
                $res['cached'] = true;
                return $res;
            }
        }

        // 2. Check disk cache
        if (!$forceRefresh && file_exists($cacheFile)) {
            $fileData = @file_get_contents($cacheFile);
            if ($fileData) {
                $json = json_decode($fileData, true);
                if (is_array($json) && isset($json['timestamp']) && ($json['timestamp'] + $this->cacheTtlSeconds > $now)) {
                    self::$memoryCache[$symbol] = $json;
                    $res = $json['data'];
                    $res['cached'] = true;
                    return $res;
                }
            }
        }

        // 3. Fetch Fresh Klines: 1D (Daily) and 4H with non-blocking graceful fallback
        try {
            $candles1d = $this->api->getKlines($symbol, '1d', 150);
            $candles4h = $this->api->getKlines($symbol, '4h', 80);
        } catch (Throwable $e) {
            return $this->getCachedPairBias($symbol);
        }

        if (empty($candles1d) || empty($candles4h)) {
            // Fallback default from cache or neutral
            return $this->getCachedPairBias($symbol);
        }

        // 4. Calculate Daily Macro Bias
        $dailyDetails = $this->evaluateDailyBias($candles1d);
        $dailyBias = $dailyDetails['bias'];

        // 5. Calculate 4H Intermediate Trend & POI Bias
        $fourHDetails = $this->evaluate4hBias($candles4h);
        $fourHBias = $fourHDetails['bias'];

        $biasResult = [
            'symbol'         => $symbol,
            'daily_bias'     => $dailyBias,
            'four_h_bias'    => $fourHBias,
            'daily_details'  => $dailyDetails,
            'four_h_details' => $fourHDetails,
            'cached'         => false,
            'cached_at'      => date('Y-m-d H:i:s'),
            'expires_at'     => date('Y-m-d H:i:s', $now + $this->cacheTtlSeconds),
        ];

        // 6. Save to cache
        $cachePayload = [
            'timestamp' => $now,
            'data'      => $biasResult,
        ];
        @file_put_contents($cacheFile, json_encode($cachePayload, JSON_PRETTY_PRINT));
        self::$memoryCache[$symbol] = $cachePayload;

        return $biasResult;
    }

    /**
     * Calculate Composite HTF Alignment Score (0.0% to 100.0%) for a proposed trade direction.
     *
     * @param string $direction 'LONG' or 'SHORT'
     * @param array $biasData Output from calculatePairBias()
     * @return float Score percentage (e.g. 100.0, 70.0, 40.0, 0.0)
     */
    public function calculateSetupHtfScore(string $direction, array $biasData): float
    {
        $dir = strtoupper(trim($direction));
        $daily = strtoupper(trim($biasData['daily_bias'] ?? 'NEUTRAL'));
        $fourH = strtoupper(trim($biasData['four_h_bias'] ?? 'NEUTRAL'));

        $isDailyBull = ($daily === 'BULLISH');
        $isDailyBear = ($daily === 'BEARISH');
        $isDailyNeut = ($daily === 'NEUTRAL');

        $is4hBull = ($fourH === 'BULLISH');
        $is4hBear = ($fourH === 'BEARISH');
        $is4hNeut = ($fourH === 'NEUTRAL');

        if ($dir === 'LONG') {
            // Case 1: Full Institutional Confluence (1D Bull + 4H Bull)
            if ($isDailyBull && $is4hBull) {
                return 100.0;
            }
            // Case 2: Direct Counter-Trend Trap (Opposes both 1D & 4H)
            if ($isDailyBear && $is4hBear) {
                return 0.0;
            }
            // Case 3: 4H agrees, 1D is neutral / pullback
            if ($is4hBull && $isDailyNeut) {
                return 70.0;
            }
            // Case 4: 1D macro agrees, 4H is neutral consolidation
            if ($isDailyBull && $is4hNeut) {
                return 70.0;
            }
            // Case 5: Conflicting timeframes (1D Bull, 4H Bear OR 1D Bear, 4H Bull)
            if (($isDailyBull && $is4hBear) || ($isDailyBear && $is4hBull)) {
                return 40.0;
            }
            // Case 6: Trade direction opposes one timeframe while other is neutral
            if (($isDailyBear && $is4hNeut) || ($isDailyNeut && $is4hBear)) {
                return 30.0;
            }
            // Case 7: Both neutral
            return 50.0;
        }

        if ($dir === 'SHORT') {
            // Case 1: Full Institutional Confluence (1D Bear + 4H Bear)
            if ($isDailyBear && $is4hBear) {
                return 100.0;
            }
            // Case 2: Direct Counter-Trend Trap (Opposes both 1D & 4H)
            if ($isDailyBull && $is4hBull) {
                return 0.0;
            }
            // Case 3: 4H agrees, 1D is neutral / pullback
            if ($is4hBear && $isDailyNeut) {
                return 70.0;
            }
            // Case 4: 1D macro agrees, 4H is neutral consolidation
            if ($isDailyBear && $is4hNeut) {
                return 70.0;
            }
            // Case 5: Conflicting timeframes (1D Bear, 4H Bull OR 1D Bull, 4H Bear)
            if (($isDailyBear && $is4hBull) || ($isDailyBull && $is4hBear)) {
                return 40.0;
            }
            // Case 6: Trade direction opposes one timeframe while other is neutral
            if (($isDailyBull && $is4hNeut) || ($isDailyNeut && $is4hBull)) {
                return 30.0;
            }
            // Case 7: Both neutral
            return 50.0;
        }

        return 50.0;
    }

    /**
     * Evaluate Daily Macro Bias:
     * 1. 50 EMA and 200 EMA slope/crossover.
     * 2. Swing High / Swing Low market structure.
     */
    private function evaluateDailyBias(array $candles): array
    {
        $count = count($candles);
        if ($count < 20) {
            return ['bias' => 'NEUTRAL', 'score' => 0, 'reason' => 'Insufficient candles'];
        }

        $latest = end($candles);
        $currentClose = (float) $latest['close'];

        // 1. Calculate 50 EMA and 200 EMA
        $ema50Arr = $this->calculateEMA($candles, 50);
        $ema200Arr = $this->calculateEMA($candles, min(200, max(50, (int) ($count * 0.9))));

        $ema50 = end($ema50Arr);
        $ema200 = end($ema200Arr);

        // Slope of EMA 50 over last 3 candles
        $prevEma50 = $ema50Arr[max(0, count($ema50Arr) - 4)] ?? $ema50;
        $ema50Slope = $ema50 - $prevEma50;

        $bullishPoints = 0;
        $bearishPoints = 0;

        // EMA regime evaluation
        if ($ema50 > $ema200) {
            $bullishPoints += 1.5;
        } else {
            $bearishPoints += 1.5;
        }

        if ($currentClose > $ema50) {
            $bullishPoints += 1.0;
        } else {
            $bearishPoints += 1.0;
        }

        if ($ema50Slope > 0) {
            $bullishPoints += 0.5;
        } else {
            $bearishPoints += 0.5;
        }

        // 2. Daily Market Structure (Higher Highs / Lower Lows)
        $swings = $this->extractSwings($candles, 2, 2);
        $swingHighs = array_values(array_filter($swings, static fn(array $s): bool => $s['type'] === 'HIGH'));
        $swingLows = array_values(array_filter($swings, static fn(array $s): bool => $s['type'] === 'LOW'));

        $highCount = count($swingHighs);
        $lowCount = count($swingLows);

        if ($highCount >= 2 && $lowCount >= 2) {
            $lastHigh = $swingHighs[$highCount - 1]['price'];
            $prevHigh = $swingHighs[$highCount - 2]['price'];
            $lastLow = $swingLows[$lowCount - 1]['price'];
            $prevLow = $swingLows[$lowCount - 2]['price'];

            // Higher High & Higher Low = Bullish Structure
            if ($lastHigh > $prevHigh && $lastLow > $prevLow) {
                $bullishPoints += 2.0;
            }
            // Lower High & Lower Low = Bearish Structure
            elseif ($lastHigh < $prevHigh && $lastLow < $prevLow) {
                $bearishPoints += 2.0;
            }
            // Breakout above recent high
            elseif ($currentClose > $lastHigh) {
                $bullishPoints += 1.5;
            }
            // Breakdown below recent low
            elseif ($currentClose < $lastLow) {
                $bearishPoints += 1.5;
            }
        }

        $netScore = $bullishPoints - $bearishPoints;
        if ($netScore >= 1.5) {
            $bias = 'BULLISH';
        } elseif ($netScore <= -1.5) {
            $bias = 'BEARISH';
        } else {
            $bias = 'NEUTRAL';
        }

        return [
            'bias'            => $bias,
            'net_score'       => round($netScore, 2),
            'bullish_points'  => round($bullishPoints, 2),
            'bearish_points'  => round($bearishPoints, 2),
            'ema50'           => round($ema50, 2),
            'ema200'          => round($ema200, 2),
            'ema50_slope'     => round($ema50Slope, 4),
            'current_price'   => $currentClose,
        ];
    }

    /**
     * Evaluate 4H Intermediate Trend & POI Bias:
     * 1. 4H market structure (swings).
     * 2. Current price position within 4H Dealing Range (Premium vs Discount).
     */
    private function evaluate4hBias(array $candles): array
    {
        $count = count($candles);
        if ($count < 20) {
            return ['bias' => 'NEUTRAL', 'score' => 0, 'reason' => 'Insufficient candles'];
        }

        $latest = end($candles);
        $currentClose = (float) $latest['close'];

        // 1. Swings & Structure on 4H
        $swings = $this->extractSwings($candles, 2, 2);
        $swingHighs = array_values(array_filter($swings, static fn(array $s): bool => $s['type'] === 'HIGH'));
        $swingLows = array_values(array_filter($swings, static fn(array $s): bool => $s['type'] === 'LOW'));

        $highCount = count($swingHighs);
        $lowCount = count($swingLows);

        $bullishPoints = 0.0;
        $bearishPoints = 0.0;

        // 2. 4H Dealing Range (Major Swing High to Swing Low)
        $rangeHigh = (float) $candles[0]['high'];
        $rangeLow = (float) $candles[0]['low'];

        for ($i = 0; $i < $count; $i++) {
            if ((float) $candles[$i]['high'] > $rangeHigh) $rangeHigh = (float) $candles[$i]['high'];
            if ((float) $candles[$i]['low'] < $rangeLow) $rangeLow = (float) $candles[$i]['low'];
        }

        $rangeDiff = $rangeHigh - $rangeLow;
        $drPos = ($rangeDiff > 0.0001) ? round(($currentClose - $rangeLow) / $rangeDiff, 4) : 0.50;
        $inDiscount = ($drPos <= 0.50);
        $inPremium = ($drPos > 0.50);

        // 3. 4H Structure Points
        if ($highCount >= 2 && $lowCount >= 2) {
            $lastHigh = $swingHighs[$highCount - 1]['price'];
            $prevHigh = $swingHighs[$highCount - 2]['price'];
            $lastLow = $swingLows[$lowCount - 1]['price'];
            $prevLow = $swingLows[$lowCount - 2]['price'];

            if ($lastHigh > $prevHigh && $lastLow > $prevLow) {
                $bullishPoints += 2.0;
            } elseif ($lastHigh < $prevHigh && $lastLow < $prevLow) {
                $bearishPoints += 2.0;
            }

            if ($currentClose > $lastHigh) {
                $bullishPoints += 1.5;
            } elseif ($currentClose < $lastLow) {
                $bearishPoints += 1.5;
            }
        }

        // 4. Confluence with Dealing Range POI:
        // Price in Discount supports institutional accumulation for long expansion
        if ($inDiscount) {
            $bullishPoints += 1.0;
        } else {
            $bearishPoints += 1.0;
        }

        // 5. Short-term 4H EMA 50 trend alignment
        $ema50Arr = $this->calculateEMA($candles, 50);
        $ema50 = end($ema50Arr);
        if ($currentClose > $ema50) {
            $bullishPoints += 1.0;
        } else {
            $bearishPoints += 1.0;
        }

        $netScore = $bullishPoints - $bearishPoints;
        if ($netScore >= 1.5) {
            $bias = 'BULLISH';
        } elseif ($netScore <= -1.5) {
            $bias = 'BEARISH';
        } else {
            $bias = 'NEUTRAL';
        }

        return [
            'bias'           => $bias,
            'net_score'      => round($netScore, 2),
            'bullish_points' => round($bullishPoints, 2),
            'bearish_points' => round($bearishPoints, 2),
            'dealing_range'  => [
                'high'     => $rangeHigh,
                'low'      => $rangeLow,
                'position' => $drPos,
                'zone'     => $inDiscount ? 'DISCOUNT' : 'PREMIUM',
            ],
            'ema50'          => round($ema50, 2),
            'current_price'  => $currentClose,
        ];
    }

    /**
     * Exponential Moving Average Calculation.
     */
    private function calculateEMA(array $candles, int $period): array
    {
        $count = count($candles);
        if ($count === 0) return [];

        $multiplier = 2.0 / ($period + 1);
        $ema = [];
        $ema[0] = (float) $candles[0]['close'];

        for ($i = 1; $i < $count; $i++) {
            $close = (float) $candles[$i]['close'];
            $ema[$i] = ($close - $ema[$i - 1]) * $multiplier + $ema[$i - 1];
        }

        return $ema;
    }

    /**
     * Lightweight Swing Pivot Extraction.
     */
    private function extractSwings(array $candles, int $left = 2, int $right = 2): array
    {
        $total = count($candles);
        $swings = [];

        for ($i = $left; $i < $total - $right; $i++) {
            $high = (float) $candles[$i]['high'];
            $low = (float) $candles[$i]['low'];

            $isHigh = true;
            $isLow = true;

            for ($k = 1; $k <= $left; $k++) {
                if ((float) $candles[$i - $k]['high'] >= $high) $isHigh = false;
                if ((float) $candles[$i - $k]['low'] <= $low) $isLow = false;
            }
            for ($k = 1; $k <= $right; $k++) {
                if ((float) $candles[$i + $k]['high'] >= $high) $isHigh = false;
                if ((float) $candles[$i + $k]['low'] <= $low) $isLow = false;
            }

            if ($isHigh) {
                $swings[] = ['type' => 'HIGH', 'index' => $i, 'price' => $high];
            }
            if ($isLow) {
                $swings[] = ['type' => 'LOW', 'index' => $i, 'price' => $low];
            }
        }

        return $swings;
    }
}

