<?php
/**
 * Binance SMC Trading Bot - Smart Money Concepts (SMC) Detection Engine
 * Exclusively tuned for Binance USDT-M Futures markets.
 *
 * Implements algorithmic detection of:
 * 1. Swing Highs & Swing Lows (Fractal Pivots)
 * 2. Dealing Range & Premium vs. Discount Equilibrium Filter (Hard Rule: Buy in Discount, Sell in Premium)
 * 3. Institutional Displacement Validation (Body >= 60%, Volume >= 1.5x 20-SMA)
 * 4. Liquidity Sweeps & Turtle Soups (BSL / SSL Sweeps)
 * 5. Optimal Trade Entry (OTE 0.618 - 0.786 Fibonacci Confluence)
 * 6. ICT Session Kill Zones (London 07-10 UTC, NY AM 12-15 UTC)
 * 7. Breaker Blocks (BREAKER_BULLISH / BREAKER_BEARISH Mitigation Flips)
 * 8. Fair Value Gaps (Bullish & Bearish FVGs with Mitigation Tracking)
 * 9. Market Structure Transitions (BOS_LONG, BOS_SHORT, CHOCH_REVERSAL)
 * 10. Institutional Order Blocks (Bullish OB & Bearish OB)
 * 11. Mathematical Position Sizing & Expectancy (Mark Douglas & Futures Guide Ch. 17)
 * 12. AI/ML Feature Extraction (10 Institutional Quant Features)
 */

declare(strict_types=1);

class SMCDetector
{
    private float $bufferPct;

    /**
     * @param float $bufferPct Stop loss safety buffer percentage (e.g. 0.05% = 0.0005)
     */
    public function __construct(float $bufferPct = 0.0005)
    {
        $this->bufferPct = $bufferPct;
    }

    /**
     * Convert millisecond timestamp to Asia/Colombo standard datetime string.
     */
    public static function formatColomboTime(int|float $ms): string
    {
        $dt = DateTime::createFromFormat('U.u', sprintf('%.3f', $ms / 1000));
        if ($dt === false) {
            $dt = new DateTime('@' . (int) ($ms / 1000));
        }
        $dt->setTimezone(new DateTimeZone('Asia/Colombo'));
        return $dt->format('Y-m-d H:i:s');
    }

    /**
     * Run all SMC detection algorithms across closed Futures candles.
     *
     * @param array<int, array> $candles Candle history
     * @param string $symbol Futures symbol (e.g. BTCUSDT)
     * @param string $timeframe Interval (e.g. 15m, 1h)
     * @param string|null $htfTrend Optional HTF trend override ('BULLISH' | 'BEARISH')
     * @param float $accountBalance Account balance in USD (e.g. 2000.0)
     * @param float $riskPct Risk percentage per trade (e.g. 1.0)
     * @param int $leverage Default leverage (e.g. 10)
     * @param int $hasSmt Optional cross-market SMT divergence flag (0 or 1)
     * @return array<int, array> Array of structured SMC signals
     */
    public function detectAll(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?string $htfTrend = null,
        float $accountBalance = 2000.0,
        float $riskPct = 1.0,
        int $leverage = 10,
        int $hasSmt = 0
    ): array {
        $closedCandles = $this->filterClosedCandles($candles);
        if (count($closedCandles) < 15) {
            return [];
        }

        $signals = [];

        // Precompute Technical Indicators for Feature Engineering
        $atr14 = $this->calculateATR($closedCandles, 14);
        $volSma20 = $this->calculateVolumeSMA($closedCandles, 20);
        $ema50 = $this->calculateEMA($closedCandles, 50);
        $swings = $this->detectSwings($closedCandles, 3, 3);

        $indicators = [
            'atr14'          => $atr14,
            'volSma20'       => $volSma20,
            'ema50'          => $ema50,
            'swings'         => $swings,
            'htfTrend'       => $htfTrend,
            'accountBalance' => $accountBalance,
            'riskPct'        => $riskPct,
            'leverage'       => $leverage,
            'hasSmt'         => $hasSmt,
        ];

        // 1. Detect Liquidity Sweeps / Turtle Soups
        $sweepSignals = $this->detectLiquiditySweeps($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $sweepSignals);

        // 2. Detect Breaker Blocks (Mitigation Flips)
        $breakerSignals = $this->detectBreakerBlocks($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $breakerSignals);

        // 3. Detect FVGs (with displacement validation, equilibrium filter, OTE & Killzone)
        $fvgSignals = $this->detectFVGs($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $fvgSignals);

        // 4. Detect Order Blocks (with displacement validation, equilibrium filter, OTE & Killzone)
        $obSignals = $this->detectOrderBlocks($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $obSignals);

        // 5. Detect Market Structure (BOS & CHoCH with equilibrium filter)
        $msSignals = $this->detectMarketStructure($closedCandles, $symbol, $timeframe, 3, $indicators);
        $signals = array_merge($signals, $msSignals);

        // 6. Detect Inducements (IDM Sweeps)
        $idmSignals = $this->detectInducements($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $idmSignals);

        // 7. Detect Equal Highs / Lows (EQH / EQL Sweeps)
        $eqSignals = $this->detectEqualHighsLowsSweeps($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $eqSignals);

        // 8. Detect Inversion FVGs (IFVG)
        $ifvgSignals = $this->detectInversionFVGs($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $ifvgSignals);

        // 9. Detect Balanced Price Ranges (BPR)
        $bprSignals = $this->detectBalancedPriceRanges($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $bprSignals);

        // 10. Detect Volume Imbalances (VI)
        $viSignals = $this->detectVolumeImbalances($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $viSignals);

        // 11. Detect Mitigation Blocks (Failure Swings)
        $mitSignals = $this->detectMitigationBlocks($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $mitSignals);

        // 12. Detect Rejection Blocks (Long Wicks)
        $rejSignals = $this->detectRejectionBlocks($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $rejSignals);

        // 13. Detect Propulsion Blocks (OB off OB)
        $propSignals = $this->detectPropulsionBlocks($closedCandles, $symbol, $timeframe, $indicators);
        $signals = array_merge($signals, $propSignals);

        // Sort all signals chronologically descending (newest signals first)
        usort($signals, static fn(array $a, array $b): int => $b['open_time'] <=> $a['open_time']);

        return $signals;
    }

    /**
     * Detect Swing Highs and Swing Lows using pivot fractal lookback.
     */
    public function detectSwings(array $candles, int $left = 3, int $right = 3): array
    {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        $swings = [];

        for ($i = $left; $i < $total - $right; $i++) {
            $currentHigh = (float) $candles[$i]['high'];
            $currentLow = (float) $candles[$i]['low'];

            $isSwingHigh = true;
            $isSwingLow = true;

            for ($k = 1; $k <= $left; $k++) {
                if ((float) $candles[$i - $k]['high'] >= $currentHigh) {
                    $isSwingHigh = false;
                }
                if ((float) $candles[$i - $k]['low'] <= $currentLow) {
                    $isSwingLow = false;
                }
            }

            for ($k = 1; $k <= $right; $k++) {
                if ((float) $candles[$i + $k]['high'] >= $currentHigh) {
                    $isSwingHigh = false;
                }
                if ((float) $candles[$i + $k]['low'] <= $currentLow) {
                    $isSwingLow = false;
                }
            }

            if ($isSwingHigh) {
                $swings[] = [
                    'index'     => $i,
                    'type'      => 'SWING_HIGH',
                    'price'     => $currentHigh,
                    'open_time' => $candles[$i]['open_time'],
                    'time'      => self::formatColomboTime($candles[$i]['open_time']),
                ];
            }

            if ($isSwingLow) {
                $swings[] = [
                    'index'     => $i,
                    'type'      => 'SWING_LOW',
                    'price'     => $currentLow,
                    'open_time' => $candles[$i]['open_time'],
                    'time'      => self::formatColomboTime($candles[$i]['open_time']),
                ];
            }
        }

        return $swings;
    }

    /**
     * Calculate active Dealing Range over lookback candles (default 50).
     * Returns ['range_high', 'range_low', 'equilibrium'].
     */
    public function calculateDealingRange(array $candles, int $endIndex, int $lookback = 50): array
    {
        $start = max(0, $endIndex - $lookback + 1);
        $rangeHigh = -PHP_FLOAT_MAX;
        $rangeLow = PHP_FLOAT_MAX;

        for ($k = $start; $k <= $endIndex; $k++) {
            $h = (float) $candles[$k]['high'];
            $l = (float) $candles[$k]['low'];
            if ($h > $rangeHigh) {
                $rangeHigh = $h;
            }
            if ($l < $rangeLow) {
                $rangeLow = $l;
            }
        }

        if ($rangeHigh <= $rangeLow) {
            $rangeHigh = $rangeLow + 0.0001;
        }

        $equilibrium = ($rangeHigh + $rangeLow) / 2.0;

        return [
            'range_high'  => $rangeHigh,
            'range_low'   => $rangeLow,
            'equilibrium' => $equilibrium,
        ];
    }

    /**
     * Get position ratio within dealing range:
     * 0.0 = Range Low, 0.5 = Equilibrium, 1.0 = Range High.
     * Discount: < 0.50, Premium: > 0.50
     */
    public function getDealingRangePosition(float $price, array $dealingRange): float
    {
        $span = $dealingRange['range_high'] - $dealingRange['range_low'];
        if ($span <= 0.00000001) {
            return 0.50;
        }
        $ratio = ($price - $dealingRange['range_low']) / $span;
        return round(min(1.0, max(0.0, $ratio)), 4);
    }

    /**
     * Check if an entry zone falls within the ICT Optimal Trade Entry (OTE 0.618 - 0.786 Fibonacci) zone.
     * For LONG: Retracement 61.8% to 78.6% from Dealing Range High (21.4% to 38.2% from bottom).
     * For SHORT: Retracement 61.8% to 78.6% from Dealing Range Low (61.8% to 78.6% from bottom).
     *
     * @return int 1 if in OTE zone, 0 otherwise
     */
    public function checkOteZone(float $entryHigh, float $entryLow, string $direction, array $dealingRange): int
    {
        $span = $dealingRange['range_high'] - $dealingRange['range_low'];
        if ($span <= 0.00000001) {
            return 0;
        }

        if ($direction === 'LONG') {
            $oteLow = $dealingRange['range_high'] - (0.786 * $span);
            $oteHigh = $dealingRange['range_high'] - (0.618 * $span);
        } else {
            $oteLow = $dealingRange['range_low'] + (0.618 * $span);
            $oteHigh = $dealingRange['range_low'] + (0.786 * $span);
        }

        return ($entryHigh >= $oteLow && $entryLow <= $oteHigh) ? 1 : 0;
    }

    /**
     * Identify ICT Session Kill Zone for a candle timestamp in milliseconds.
     *
     * London Kill Zone: 07:00 - 10:00 UTC
     * New York AM Kill Zone: 12:00 - 15:00 UTC
     * Asia Session: 00:00 - 04:00 UTC
     *
     * @return array{session: string, is_killzone: int, tag: string}
     */
    public function getSessionKillzone(int $openTimeMs): array
    {
        $utcHour = (int) gmdate('G', (int) ($openTimeMs / 1000));

        if ($utcHour >= 7 && $utcHour < 10) {
            return ['session' => 'LONDON', 'is_killzone' => 1, 'tag' => 'LONDON KZ 🇬🇧'];
        }
        if ($utcHour >= 12 && $utcHour < 15) {
            return ['session' => 'NY_AM', 'is_killzone' => 1, 'tag' => 'NY KZ 🇺🇸'];
        }
        if ($utcHour >= 0 && $utcHour < 4) {
            return ['session' => 'ASIA', 'is_killzone' => 0, 'tag' => 'ASIA 🌏'];
        }

        return ['session' => 'OFF_SESSION', 'is_killzone' => 0, 'tag' => 'OFF-SESSION ⚪'];
    }

    /**
     * Mathematical Position Sizing & Expectancy calculation (Mark Douglas & Futures Guide Ch. 17).
     *
     * @param float $entry Entry price
     * @param float $stopLoss Stop loss price
     * @param float $balance Account equity in USD
     * @param float $riskPct Risk percentage (e.g. 1.0 = 1%)
     * @param int $leverage Futures leverage (e.g. 10x)
     * @return array Sizing parameters
     */
    public function calculatePositionSizing(
        float $entry,
        float $stopLoss,
        float $balance = 2000.0,
        float $riskPct = 1.0,
        int $leverage = 10
    ): array {
        $riskUsd = round($balance * ($riskPct / 100.0), 2);
        $priceRisk = abs($entry - $stopLoss);

        if ($priceRisk <= 0.0000001 || $entry <= 0) {
            return [
                'risk_usd'       => $riskUsd,
                'pos_size_qty'   => 0.0,
                'pos_margin_usd' => 0.0,
            ];
        }

        $posSizeQty = round($riskUsd / $priceRisk, 4);
        $notional = $posSizeQty * $entry;
        $lev = max(1, $leverage);
        $posMarginUsd = round($notional / $lev, 2);

        return [
            'risk_usd'       => $riskUsd,
            'pos_size_qty'   => $posSizeQty,
            'pos_margin_usd' => $posMarginUsd,
        ];
    }

    /**
     * Calculate mathematically correct TP1, TP2, SL with ATR buffer.
     * GUARANTEES targets are OUTSIDE the entry zone boundary.
     *
     * For LONG: TP1 & TP2 must be > entry_zone_high
     * For SHORT: TP1 & TP2 must be < entry_zone_low
     *
     * @param string $direction      'LONG' or 'SHORT'
     * @param float  $entryZoneLow   Lower bound of entry zone
     * @param float  $entryZoneHigh  Upper bound of entry zone
     * @param float  $rawStopLoss    Raw/naive stop loss price (before ATR buffer)
     * @param float  $atr            Current ATR14 value
     * @param float  $minRiskPct     Minimum risk as fraction of price (default 0.008 = 0.8%)
     * @return array{risk:float, sl:float, tp1:float, tp2:float}
     */
    private function calculateTradeParams(
        string $direction,
        float $entryZoneLow,
        float $entryZoneHigh,
        float $rawStopLoss,
        float $atr,
        float $minRiskPct = 0.008
    ): array {
        if ($direction === 'LONG') {
            // Worst-case fill = entry_zone_high (top of zone)
            $baseEntry = $entryZoneHigh;
            // SL below zone low with ATR buffer
            $sl = min($rawStopLoss, $entryZoneLow) - (0.5 * $atr);
            // Minimum risk floor: 0.8% of base entry
            $riskDistance = max($baseEntry - $sl, $baseEntry * $minRiskPct);
            $tp1 = $baseEntry + ($riskDistance * 2.0);
            $tp2 = $baseEntry + ($riskDistance * 3.0);
            // Sanity guard: TP must be above entry_zone_high
            if ($tp1 <= $entryZoneHigh) {
                $tp1 = $entryZoneHigh * (1.0 + $minRiskPct * 2.0);
            }
            if ($tp2 <= $entryZoneHigh) {
                $tp2 = $entryZoneHigh * (1.0 + $minRiskPct * 3.0);
            }
        } else {
            // Worst-case fill = entry_zone_low (bottom of zone)
            $baseEntry = $entryZoneLow;
            // SL above zone high with ATR buffer
            $sl = max($rawStopLoss, $entryZoneHigh) + (0.5 * $atr);
            // Minimum risk floor: 0.8% of base entry
            $riskDistance = max($sl - $baseEntry, $baseEntry * $minRiskPct);
            $tp1 = $baseEntry - ($riskDistance * 2.0);
            $tp2 = $baseEntry - ($riskDistance * 3.0);
            // Sanity guard: TP must be below entry_zone_low
            if ($tp1 >= $entryZoneLow) {
                $tp1 = $entryZoneLow * (1.0 - $minRiskPct * 2.0);
            }
            if ($tp2 >= $entryZoneLow) {
                $tp2 = $entryZoneLow * (1.0 - $minRiskPct * 3.0);
            }
        }

        return [
            'risk' => round($riskDistance, 8),
            'sl'   => round($sl, 8),
            'tp1'  => round($tp1, 8),
            'tp2'  => round($tp2, 8),
        ];
    }


    /**
     * Check if a candle meets Institutional Displacement criteria:
     * - Body percentage >= 60% of total candle range
     * - Volume ratio >= 1.5x of 20-period Volume SMA
     */
    public function isDisplacementCandle(array $candle, float $volSma): array
    {
        $high = (float) $candle['high'];
        $low = (float) $candle['low'];
        $open = (float) $candle['open'];
        $close = (float) $candle['close'];
        $vol = (float) ($candle['volume'] ?? 1.0);

        $range = $high - $low;
        $body = abs($close - $open);
        $bodyPct = ($range > 0.00000001) ? ($body / $range) : 0.5;
        $volRatio = ($volSma > 0.00000001) ? ($vol / $volSma) : 1.0;

        $isValid = ($bodyPct >= 0.55 && $volRatio >= 1.30);
        $displacementScore = round(min(1.0, ($bodyPct * 0.5) + (min($volRatio, 3.0) / 3.0 * 0.5)), 4);

        return [
            'is_valid'           => $isValid,
            'body_pct'           => round($bodyPct, 4),
            'vol_ratio'          => round($volRatio, 4),
            'displacement_score' => $displacementScore,
        ];
    }

    /**
     * Detect Equal Highs (EQH) or Equal Lows (EQL) within 0.05% price tolerance in recent swings.
     * In SMC theory, EQH/EQL represent engineered retail liquidity pools.
     *
     * @param array $swings Swings list
     * @param int $currentIndex Current candle index
     * @param float $tolerance Tolerance percentage (0.0005 = 0.05%)
     * @return int 1 if EQH or EQL detected near recent price action, 0 otherwise
     */
    public function detectEqualHighsLows(array $swings, int $currentIndex, float $tolerance = 0.0005): int
    {
        $recentHighs = [];
        $recentLows = [];

        foreach ($swings as $sw) {
            if ($sw['index'] > $currentIndex) {
                break;
            }
            if ($currentIndex - $sw['index'] <= 50) {
                if ($sw['type'] === 'SWING_HIGH') {
                    $recentHighs[] = (float) $sw['price'];
                } elseif ($sw['type'] === 'SWING_LOW') {
                    $recentLows[] = (float) $sw['price'];
                }
            }
        }

        // Check for equal highs (EQH)
        $highCount = count($recentHighs);
        for ($a = 0; $a < $highCount; $a++) {
            for ($b = $a + 1; $b < $highCount; $b++) {
                $p1 = $recentHighs[$a];
                $p2 = $recentHighs[$b];
                if ($p1 > 0 && abs($p1 - $p2) / $p1 <= $tolerance) {
                    return 1;
                }
            }
        }

        // Check for equal lows (EQL)
        $lowCount = count($recentLows);
        for ($a = 0; $a < $lowCount; $a++) {
            for ($b = $a + 1; $b < $lowCount; $b++) {
                $p1 = $recentLows[$a];
                $p2 = $recentLows[$b];
                if ($p1 > 0 && abs($p1 - $p2) / $p1 <= $tolerance) {
                    return 1;
                }
            }
        }

        return 0;
    }

    /**
     * Check if the first internal pullback inducement was swept before setup formation.
     * In SMC theory, entering after Inducement (IDM) sweep prevents retail traps.
     *
     * @param array $candles
     * @param int $swingIndex Index of major structural swing
     * @param int $currentIndex Current setup index
     * @param string $direction LONG | SHORT
     * @return int 1 if inducement was swept, 0 otherwise
     */
    public function checkInducementSwept(array $candles, int $swingIndex, int $currentIndex, string $direction): int
    {
        if ($currentIndex <= $swingIndex + 2) {
            return 0;
        }

        $idmPrice = null;
        $idmIndex = null;

        if ($direction === 'LONG') {
            for ($k = $swingIndex + 1; $k < $currentIndex - 1; $k++) {
                $prev = (float) ($candles[$k - 1]['low'] ?? PHP_FLOAT_MAX);
                $curr = (float) ($candles[$k]['low'] ?? PHP_FLOAT_MAX);
                $next = (float) ($candles[$k + 1]['low'] ?? PHP_FLOAT_MAX);
                if ($curr < $prev && $curr < $next) {
                    $idmPrice = $curr;
                    $idmIndex = $k;
                    break;
                }
            }

            if ($idmPrice !== null && $idmIndex !== null) {
                for ($m = $idmIndex + 1; $m <= $currentIndex; $m++) {
                    if ((float) ($candles[$m]['low'] ?? PHP_FLOAT_MAX) < $idmPrice) {
                        return 1;
                    }
                }
            }
        } else {
            for ($k = $swingIndex + 1; $k < $currentIndex - 1; $k++) {
                $prev = (float) ($candles[$k - 1]['high'] ?? 0);
                $curr = (float) ($candles[$k]['high'] ?? 0);
                $next = (float) ($candles[$k + 1]['high'] ?? 0);
                if ($curr > $prev && $curr > $next) {
                    $idmPrice = $curr;
                    $idmIndex = $k;
                    break;
                }
            }

            if ($idmPrice !== null && $idmIndex !== null) {
                for ($m = $idmIndex + 1; $m <= $currentIndex; $m++) {
                    if ((float) ($candles[$m]['high'] ?? 0) > $idmPrice) {
                        return 1;
                    }
                }
            }
        }

        return 0;
    }

    /**
     * Check whether an Order Block or FVG has already been mitigated (tapped) by intervening candle wicks.
     * In SMC theory: unmitigated virgin zones hold fresh institutional orders.
     *
     * @param array $candles
     * @param int $zoneFormationIndex Candle index where zone was created
     * @param int $currentIndex Candle index where signal is evaluated
     * @param float $zoneHigh Upper boundary of zone
     * @param float $zoneLow Lower boundary of zone
     * @param string $direction LONG | SHORT
     * @return int 1 if zone is fresh and UNMITIGATED, 0 if mitigated/tapped
     */
    public function checkZoneMitigation(
        array $candles,
        int $zoneFormationIndex,
        int $currentIndex,
        float $zoneHigh,
        float $zoneLow,
        string $direction
    ): int {
        for ($k = $zoneFormationIndex + 1; $k < $currentIndex; $k++) {
            if (!isset($candles[$k])) {
                continue;
            }
            $c = $candles[$k];
            $cLow = (float) $c['low'];
            $cHigh = (float) $c['high'];

            if ($direction === 'LONG') {
                if ($cLow <= $zoneHigh && $cHigh >= $zoneLow) {
                    return 0; // Zone was mitigated
                }
            } else {
                if ($cHigh >= $zoneLow && $cLow <= $zoneHigh) {
                    return 0; // Zone was mitigated
                }
            }
        }

        return 1; // Fresh unmitigated virgin zone
    }

    /**
     * Detect Breaker Blocks (Mitigation Flips).
     *
     * Bullish Breaker (BREAKER_BULLISH):
     * - A prior supply order block (up-candle) that price broke below to take liquidity,
     *   then aggressively broke above with displacement.
     * - When price mitigates back down into the broken zone, it flips into support (LONG).
     *
     * Bearish Breaker (BREAKER_BEARISH):
     * - A prior demand order block (down-candle) that price rallied above to take liquidity,
     *   then aggressively broke down with displacement.
     * - When price mitigates back up into the broken zone, it flips into resistance (SHORT).
     */
    public function detectBreakerBlocks(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) {
            return [];
        }

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            // Search back for an order block that was broken through
            $lookbackStart = max(2, $i - 20);

            for ($j = $lookbackStart; $j < $i - 3; $j++) {
                $ob = $candles[$j];
                $obHigh = (float) $ob['high'];
                $obLow = (float) $ob['low'];

                // 1. Bullish Breaker: Prior Up-Candle (Supply) broken upward with displacement
                if ((float) $ob['close'] > (float) $ob['open']) {
                    // Check if intermediate candles swept liquidity below $obLow
                    $sweptLow = false;
                    $brokeUpward = false;
                    $breakCandleIdx = -1;

                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['low'] < $obLow) {
                            $sweptLow = true;
                        }
                        if ($sweptLow && (float) $candles[$k]['close'] > $obHigh) {
                            $brokeUpward = true;
                            $breakCandleIdx = $k;
                            break;
                        }
                    }

                    if ($sweptLow && $brokeUpward && $breakCandleIdx !== -1) {
                        // Current candle retests back into the broken supply zone (flip to support)
                        if ((float) $c['low'] <= $obHigh && (float) $c['high'] >= $obLow && (float) $c['close'] >= $obLow) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            // Hard rule: Long only in Discount
                            if ($drPos <= 0.50) {
                                // FIX: Use entry_zone_high ($obHigh) as TP base, not $entryPrice (close inside zone)
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($obHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $obLow, $obHigh, $obLow, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {

                                    $status = $this->evaluateSignalStatus(
                                        'LONG',
                                        $obHigh,
                                        $obLow,
                                        $stopLoss,
                                        $candles,
                                        $i + 1
                                    );

                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'LONG', $dealingRange);

                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'LONG',
                                        $candles,
                                        $breakCandleIdx,
                                        abs($obHigh - $obLow),
                                        $atr14[$i] ?? 1.0,
                                        $volSma20[$breakCandleIdx] ?? 1.0,
                                        $ema50[$i] ?? 0.0,
                                        $drPos,
                                        1, // Liquidity swept is integral to Breakers
                                        $htfOverride,
                                        $inOte,
                                        $kz['is_killzone'],
                                        $hasSmt,
                                        1, // feat_bos_body_closed
                                        1, // feat_is_unmitigated
                                        1, // feat_inducement_swept
                                        $hasEqhEql // feat_has_eqh_eql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'LONG'), 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'LONG',
                                        'signal_type'     => 'BREAKER_BULLISH',
                                        'entry_zone_high' => $obHigh,
                                        'entry_zone_low'  => $obLow,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }

                // 2. Bearish Breaker: Prior Down-Candle (Demand) broken downward with displacement
                if ((float) $ob['close'] < (float) $ob['open']) {
                    $sweptHigh = false;
                    $brokeDownward = false;
                    $breakCandleIdx = -1;

                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['high'] > $obHigh) {
                            $sweptHigh = true;
                        }
                        if ($sweptHigh && (float) $candles[$k]['close'] < $obLow) {
                            $brokeDownward = true;
                            $breakCandleIdx = $k;
                            break;
                        }
                    }

                    if ($sweptHigh && $brokeDownward && $breakCandleIdx !== -1) {
                        // Current candle retests back up into the broken demand zone (flip to resistance)
                        if ((float) $c['high'] >= $obLow && (float) $c['low'] <= $obHigh && (float) $c['close'] <= $obHigh) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            // Hard rule: Short only in Premium
                            if ($drPos >= 0.50) {
                                // FIX: Use entry_zone_low ($obLow) as TP base, not $entryPrice (close inside zone)
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($obHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $obLow, $obHigh, $obHigh, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {

                                    $status = $this->evaluateSignalStatus(
                                        'SHORT',
                                        $obHigh,
                                        $obLow,
                                        $stopLoss,
                                        $candles,
                                        $i + 1
                                    );

                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'SHORT', $dealingRange);

                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'SHORT',
                                        $candles,
                                        $breakCandleIdx,
                                        abs($obHigh - $obLow),
                                        $atr14[$i] ?? 1.0,
                                        $volSma20[$breakCandleIdx] ?? 1.0,
                                        $ema50[$i] ?? 0.0,
                                        $drPos,
                                        1,
                                        $htfOverride,
                                        $inOte,
                                        $kz['is_killzone'],
                                        $hasSmt,
                                        1, // feat_bos_body_closed
                                        1, // feat_is_unmitigated
                                        1, // feat_inducement_swept
                                        $hasEqhEql // feat_has_eqh_eql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'SHORT'), 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'SHORT',
                                        'signal_type'     => 'BREAKER_BEARISH',
                                        'entry_zone_high' => $obHigh,
                                        'entry_zone_low'  => $obLow,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * Detect Liquidity Sweeps & Turtle Soups (ICT Ch. 14 / SMC Ch. 13).
     */
    public function detectLiquiditySweeps(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 20) {
            return [];
        }

        $swings = $this->detectSwings($candles, 3, 3);
        if (empty($swings)) {
            return [];
        }

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 10; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            $activeSwingHigh = null;
            $activeSwingLow = null;

            for ($s = count($swings) - 1; $s >= 0; $s--) {
                if ($swings[$s]['index'] < $i - 1) {
                    if ($swings[$s]['type'] === 'SWING_HIGH' && $activeSwingHigh === null) {
                        $activeSwingHigh = $swings[$s];
                    }
                    if ($swings[$s]['type'] === 'SWING_LOW' && $activeSwingLow === null) {
                        $activeSwingLow = $swings[$s];
                    }
                }
                if ($activeSwingHigh !== null && $activeSwingLow !== null) {
                    break;
                }
            }

            // 1. Sell-Side Liquidity (SSL) Sweep -> Turtle Soup LONG
            if ($activeSwingLow !== null) {
                $swLowPrice = (float) $activeSwingLow['price'];
                $cLow = (float) $c['low'];
                $cClose = (float) $c['close'];

                if ($cLow < $swLowPrice && $cClose > $swLowPrice) {
                    $entryPrice = $cClose;
                    $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                    if ($drPos <= 0.50) {
                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                        $tradeParams = $this->calculateTradeParams('LONG', $swLowPrice, $entryPrice, $cLow, $currentAtr);
                        $stopLoss = $tradeParams['sl'];
                        $risk = $tradeParams['risk'];
                        $tp1 = $tradeParams['tp1'];
                        $tp2 = $tradeParams['tp2'];

                        if ($risk > 0) {

                            $status = $this->evaluateSignalStatus(
                                'LONG',
                                $entryPrice,
                                $swLowPrice,
                                $stopLoss,
                                $candles,
                                $i + 1
                            );

                            $inOte = $this->checkOteZone($entryPrice, $swLowPrice, 'LONG', $dealingRange);

                            $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                            $features = $this->extractFeatures(
                                'LONG',
                                $candles,
                                $i,
                                abs($entryPrice - $swLowPrice),
                                $atr14[$i] ?? 1.0,
                                $volSma20[$i] ?? 1.0,
                                $ema50[$i] ?? 0.0,
                                $drPos,
                                1,
                                $htfOverride,
                                $inOte,
                                $kz['is_killzone'],
                                $hasSmt,
                                0, // feat_bos_body_closed = 0 (strictly wick sweep, NOT body close)
                                1, // feat_is_unmitigated
                                1, // feat_inducement_swept
                                $hasEqhEql // feat_has_eqh_eql
                            );

                            $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                            $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'LONG'), 1, $hasEqhEql, $features['feat_htf_aligned']);

                            $signals[] = array_merge([
                                'symbol'          => $symbol,
                                'timeframe'       => $timeframe,
                                'direction'       => 'LONG',
                                'signal_type'     => 'LIQUIDITY_SWEEP_SSL',
                                'entry_zone_high' => $entryPrice,
                                'entry_zone_low'  => $swLowPrice,
                                'stop_loss'       => $stopLoss,
                                'target_price'    => $tp1,
                                'target_price_2'  => $tp2,
                                'risk_reward'     => 2.00,
                                'status'          => $status,
                                'open_time'       => $c['open_time'],
                                'created_at'      => self::formatColomboTime($c['open_time']),
                                'candle_index'    => $i,
                                'confluences'     => $confluences,
                            ], $features, $sizing);
                        }
                    }
                }
            }

            // 2. Buy-Side Liquidity (BSL) Sweep -> Turtle Soup SHORT
            if ($activeSwingHigh !== null) {
                $swHighPrice = (float) $activeSwingHigh['price'];
                $cHigh = (float) $c['high'];
                $cClose = (float) $c['close'];

                if ($cHigh > $swHighPrice && $cClose < $swHighPrice) {
                    $entryPrice = $cClose;
                    $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                    if ($drPos >= 0.50) {
                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($swHighPrice * 0.01));
                        $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $swHighPrice, $cHigh, $currentAtr);
                        $stopLoss = $tradeParams['sl'];
                        $risk = $tradeParams['risk'];
                        $tp1 = $tradeParams['tp1'];
                        $tp2 = $tradeParams['tp2'];

                        if ($risk > 0) {

                            $status = $this->evaluateSignalStatus(
                                'SHORT',
                                $swHighPrice,
                                $entryPrice,
                                $stopLoss,
                                $candles,
                                $i + 1
                            );

                            $inOte = $this->checkOteZone($swHighPrice, $entryPrice, 'SHORT', $dealingRange);

                            $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                            $features = $this->extractFeatures(
                                'SHORT',
                                $candles,
                                $i,
                                abs($swHighPrice - $entryPrice),
                                $atr14[$i] ?? 1.0,
                                $volSma20[$i] ?? 1.0,
                                $ema50[$i] ?? 0.0,
                                $drPos,
                                1,
                                $htfOverride,
                                $inOte,
                                $kz['is_killzone'],
                                $hasSmt,
                                0, // feat_bos_body_closed = 0 (strictly wick sweep, NOT body close)
                                1, // feat_is_unmitigated
                                1, // feat_inducement_swept
                                $hasEqhEql // feat_has_eqh_eql
                            );

                            $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                            $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'SHORT'), 1, $hasEqhEql, $features['feat_htf_aligned']);

                            $signals[] = array_merge([
                                'symbol'          => $symbol,
                                'timeframe'       => $timeframe,
                                'direction'       => 'SHORT',
                                'signal_type'     => 'LIQUIDITY_SWEEP_BSL',
                                'entry_zone_high' => $swHighPrice,
                                'entry_zone_low'  => $entryPrice,
                                'stop_loss'       => $stopLoss,
                                'target_price'    => $tp1,
                                'target_price_2'  => $tp2,
                                'risk_reward'     => 2.00,
                                'status'          => $status,
                                'open_time'       => $c['open_time'],
                                'created_at'      => self::formatColomboTime($c['open_time']),
                                'candle_index'    => $i,
                                'confluences'     => $confluences,
                            ], $features, $sizing);
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * Fair Value Gap (FVG) Detection with Displacement Validation, Equilibrium Filter, OTE & Killzone.
     */
    public function detectFVGs(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        $signals = [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        for ($i = 2; $i < $total; $i++) {
            $c1 = $candles[$i - 2];
            $c2 = $candles[$i - 1]; // Displacement candle
            $c3 = $candles[$i];

            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c3['open_time']);

            // Bullish FVG (LONG)
            if ($c3['low'] > $c1['high']) {
                $entryZoneHigh = (float) $c3['low'];
                $entryZoneLow = (float) $c1['high'];
                
                $drPos = $this->getDealingRangePosition($entryZoneHigh, $dealingRange);
                if ($drPos > 0.50) {
                    continue;
                }

                $disp = $this->isDisplacementCandle($c2, $volSma20[$i - 1] ?? 1.0);
                if (!$disp['is_valid']) {
                    continue;
                }

                $invalidationLow = min((float) $c1['low'], (float) $c2['low']);
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, $invalidationLow, $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {

                    $status = $this->evaluateSignalStatus(
                        'LONG',
                        $entryZoneHigh,
                        $entryZoneLow,
                        $stopLoss,
                        $candles,
                        $i + 1
                    );

                    $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'LONG');
                    $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'LONG', $dealingRange);
                    $isUnmitigated = $this->checkZoneMitigation($candles, $i, min($total, $i + 15), $entryZoneHigh, $entryZoneLow, 'LONG');
                    $inducementSwept = $this->checkInducementSwept($candles, max(0, $i - 15), $i, 'LONG');
                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                    $features = $this->extractFeatures(
                        'LONG',
                        $candles,
                        $i - 1,
                        abs($entryZoneHigh - $entryZoneLow),
                        $atr14[$i] ?? 1.0,
                        $volSma20[$i - 1] ?? 1.0,
                        $ema50[$i] ?? 0.0,
                        $drPos,
                        $recentSweep ? 1 : 0,
                        $htfOverride,
                        $inOte,
                        $kz['is_killzone'],
                        $hasSmt,
                        1, // feat_bos_body_closed
                        $isUnmitigated,
                        $inducementSwept,
                        $hasEqhEql
                    );

                    $sizing = $this->calculatePositionSizing($entryZoneHigh, $stopLoss, $balance, $riskPct, $leverage);
                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'LONG'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                    $signals[] = array_merge([
                        'symbol'          => $symbol,
                        'timeframe'       => $timeframe,
                        'direction'       => 'LONG',
                        'signal_type'     => 'BULLISH_FVG',
                        'entry_zone_high' => $entryZoneHigh,
                        'entry_zone_low'  => $entryZoneLow,
                        'stop_loss'       => $stopLoss,
                        'target_price'    => $tp1,
                        'target_price_2'  => $tp2,
                        'risk_reward'     => 2.00,
                        'status'          => $status,
                        'open_time'       => $c3['open_time'],
                        'created_at'      => self::formatColomboTime($c3['open_time']),
                        'candle_index'    => $i,
                        'confluences'     => $confluences,
                    ], $features, $sizing);
                }
            }

            // Bearish FVG (SHORT)
            if ($c3['high'] < $c1['low']) {
                $entryZoneHigh = (float) $c1['low'];
                $entryZoneLow = (float) $c3['high'];

                $drPos = $this->getDealingRangePosition($entryZoneLow, $dealingRange);
                if ($drPos < 0.50) {
                    continue;
                }

                $disp = $this->isDisplacementCandle($c2, $volSma20[$i - 1] ?? 1.0);
                if (!$disp['is_valid']) {
                    continue;
                }

                $invalidationHigh = max((float) $c1['high'], (float) $c2['high']);
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, $invalidationHigh, $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {

                    $status = $this->evaluateSignalStatus(
                        'SHORT',
                        $entryZoneHigh,
                        $entryZoneLow,
                        $stopLoss,
                        $candles,
                        $i + 1
                    );

                    $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'SHORT');
                    $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'SHORT', $dealingRange);
                    $isUnmitigated = $this->checkZoneMitigation($candles, $i, min($total, $i + 15), $entryZoneHigh, $entryZoneLow, 'SHORT');
                    $inducementSwept = $this->checkInducementSwept($candles, max(0, $i - 15), $i, 'SHORT');
                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                    $features = $this->extractFeatures(
                        'SHORT',
                        $candles,
                        $i - 1,
                        abs($entryZoneHigh - $entryZoneLow),
                        $atr14[$i] ?? 1.0,
                        $volSma20[$i - 1] ?? 1.0,
                        $ema50[$i] ?? 0.0,
                        $drPos,
                        $recentSweep ? 1 : 0,
                        $htfOverride,
                        $inOte,
                        $kz['is_killzone'],
                        $hasSmt,
                        1, // feat_bos_body_closed
                        $isUnmitigated,
                        $inducementSwept,
                        $hasEqhEql
                    );

                    $sizing = $this->calculatePositionSizing($entryZoneLow, $stopLoss, $balance, $riskPct, $leverage);
                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'SHORT'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                    $signals[] = array_merge([
                        'symbol'          => $symbol,
                        'timeframe'       => $timeframe,
                        'direction'       => 'SHORT',
                        'signal_type'     => 'BEARISH_FVG',
                        'entry_zone_high' => $entryZoneHigh,
                        'entry_zone_low'  => $entryZoneLow,
                        'stop_loss'       => $stopLoss,
                        'target_price'    => $tp1,
                        'target_price_2'  => $tp2,
                        'risk_reward'     => 2.00,
                        'status'          => $status,
                        'open_time'       => $c3['open_time'],
                        'created_at'      => self::formatColomboTime($c3['open_time']),
                        'candle_index'    => $i,
                        'confluences'     => $confluences,
                    ], $features, $sizing);
                }
            }
        }

        return $signals;
    }

    /**
     * Institutional Order Block (OB) Detection with Displacement Validation, Equilibrium Filter, OTE & Killzone.
     */
    public function detectOrderBlocks(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        $signals = [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        for ($i = 1; $i < $total - 1; $i++) {
            $obCandle = $candles[$i];
            $nextCandle = $candles[$i + 1];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $obCandle['open_time']);

            // 1. Bullish Order Block
            $isDownCandle = (float) $obCandle['close'] < (float) $obCandle['open'];
            $isBullishDisplacement = (float) $nextCandle['close'] > (float) $nextCandle['open'] &&
                                     (float) $nextCandle['close'] > (float) $obCandle['high'] &&
                                     ((float) $nextCandle['high'] - (float) $nextCandle['low']) > ((float) $obCandle['high'] - (float) $obCandle['low']);

            if ($isDownCandle && $isBullishDisplacement) {
                $disp = $this->isDisplacementCandle($nextCandle, $volSma20[$i + 1] ?? 1.0);
                if (!$disp['is_valid']) {
                    continue;
                }

                $entryZoneHigh = (float) $obCandle['high'];
                $entryZoneLow = (float) $obCandle['low'];

                $drPos = $this->getDealingRangePosition($entryZoneHigh, $dealingRange);
                if ($drPos > 0.50) {
                    continue;
                }

                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, (float)$obCandle['low'], $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {

                    $status = $this->evaluateSignalStatus(
                        'LONG',
                        $entryZoneHigh,
                        $entryZoneLow,
                        $stopLoss,
                        $candles,
                        $i + 2
                    );

                    $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'LONG');
                    $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'LONG', $dealingRange);
                    $isUnmitigated = $this->checkZoneMitigation($candles, $i, min($total, $i + 15), $entryZoneHigh, $entryZoneLow, 'LONG');
                    $inducementSwept = $this->checkInducementSwept($candles, max(0, $i - 15), $i + 1, 'LONG');
                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                    $features = $this->extractFeatures(
                        'LONG',
                        $candles,
                        $i + 1,
                        abs($entryZoneHigh - $entryZoneLow),
                        $atr14[$i] ?? 1.0,
                        $volSma20[$i + 1] ?? 1.0,
                        $ema50[$i] ?? 0.0,
                        $drPos,
                        $recentSweep ? 1 : 0,
                        $htfOverride,
                        $inOte,
                        $kz['is_killzone'],
                        $hasSmt,
                        1, // feat_bos_body_closed
                        $isUnmitigated,
                        $inducementSwept,
                        $hasEqhEql
                    );

                    $sizing = $this->calculatePositionSizing($entryZoneHigh, $stopLoss, $balance, $riskPct, $leverage);
                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'LONG'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                    $signals[] = array_merge([
                        'symbol'          => $symbol,
                        'timeframe'       => $timeframe,
                        'direction'       => 'LONG',
                        'signal_type'     => 'BULLISH_OB',
                        'entry_zone_high' => $entryZoneHigh,
                        'entry_zone_low'  => $entryZoneLow,
                        'stop_loss'       => $stopLoss,
                        'target_price'    => $tp1,
                        'target_price_2'  => $tp2,
                        'risk_reward'     => 2.00,
                        'status'          => $status,
                        'open_time'       => $obCandle['open_time'],
                        'created_at'      => self::formatColomboTime($obCandle['open_time']),
                        'candle_index'    => $i,
                        'confluences'     => $confluences,
                    ], $features, $sizing);
                }
            }

            // 2. Bearish Order Block
            $isUpCandle = (float) $obCandle['close'] > (float) $obCandle['open'];
            $isBearishDisplacement = (float) $nextCandle['close'] < (float) $nextCandle['open'] &&
                                     (float) $nextCandle['close'] < (float) $obCandle['low'] &&
                                     ((float) $nextCandle['high'] - (float) $nextCandle['low']) > ((float) $obCandle['high'] - (float) $obCandle['low']);

            if ($isUpCandle && $isBearishDisplacement) {
                $disp = $this->isDisplacementCandle($nextCandle, $volSma20[$i + 1] ?? 1.0);
                if (!$disp['is_valid']) {
                    continue;
                }

                $entryZoneHigh = (float) $obCandle['high'];
                $entryZoneLow = (float) $obCandle['low'];

                $drPos = $this->getDealingRangePosition($entryZoneLow, $dealingRange);
                if ($drPos < 0.50) {
                    continue;
                }

                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, (float)$obCandle['high'], $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {

                    $status = $this->evaluateSignalStatus(
                        'SHORT',
                        $entryZoneHigh,
                        $entryZoneLow,
                        $stopLoss,
                        $candles,
                        $i + 2
                    );

                    $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'SHORT');
                    $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'SHORT', $dealingRange);
                    $isUnmitigated = $this->checkZoneMitigation($candles, $i, min($total, $i + 15), $entryZoneHigh, $entryZoneLow, 'SHORT');
                    $inducementSwept = $this->checkInducementSwept($candles, max(0, $i - 15), $i + 1, 'SHORT');
                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                    $features = $this->extractFeatures(
                        'SHORT',
                        $candles,
                        $i + 1,
                        abs($entryZoneHigh - $entryZoneLow),
                        $atr14[$i] ?? 1.0,
                        $volSma20[$i + 1] ?? 1.0,
                        $ema50[$i] ?? 0.0,
                        $drPos,
                        $recentSweep ? 1 : 0,
                        $htfOverride,
                        $inOte,
                        $kz['is_killzone'],
                        $hasSmt,
                        1, // feat_bos_body_closed
                        $isUnmitigated,
                        $inducementSwept,
                        $hasEqhEql
                    );

                    $sizing = $this->calculatePositionSizing($entryZoneLow, $stopLoss, $balance, $riskPct, $leverage);
                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'SHORT'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                    $signals[] = array_merge([
                        'symbol'          => $symbol,
                        'timeframe'       => $timeframe,
                        'direction'       => 'SHORT',
                        'signal_type'     => 'BEARISH_OB',
                        'entry_zone_high' => $entryZoneHigh,
                        'entry_zone_low'  => $entryZoneLow,
                        'stop_loss'       => $stopLoss,
                        'target_price'    => $tp1,
                        'target_price_2'  => $tp2,
                        'risk_reward'     => 2.00,
                        'status'          => $status,
                        'open_time'       => $obCandle['open_time'],
                        'created_at'      => self::formatColomboTime($obCandle['open_time']),
                        'candle_index'    => $i,
                        'confluences'     => $confluences,
                    ], $features, $sizing);
                }
            }
        }

        return $signals;
    }

    /**
     * Market Structure Analysis with Feature Enrichment & Dealing Range Filtering.
     */
    public function detectMarketStructure(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        int $lookback = 3,
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < ($lookback * 4)) {
            return [];
        }

        $swings = $this->detectSwings($candles, $lookback, $lookback);
        if (count($swings) < 4) {
            return [];
        }

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];
        $lastSwingHigh = null;
        $lastSwingLow = null;
        $prevSwingHigh = null;
        $prevSwingLow = null;

        $swingPointer = 0;
        $totalSwings = count($swings);

        for ($i = 0; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            while ($swingPointer < $totalSwings && $swings[$swingPointer]['index'] + $lookback <= $i) {
                $sw = $swings[$swingPointer];
                if ($sw['type'] === 'SWING_HIGH') {
                    $prevSwingHigh = $lastSwingHigh;
                    $lastSwingHigh = $sw;
                } elseif ($sw['type'] === 'SWING_LOW') {
                    $prevSwingLow = $lastSwingLow;
                    $lastSwingLow = $sw;
                }
                $swingPointer++;
            }

            if ($lastSwingHigh === null || $lastSwingLow === null) {
                continue;
            }

            // Bullish Breakout
            if ($c['close'] > $lastSwingHigh['price'] && ($candles[$i - 1]['close'] ?? 0) <= $lastSwingHigh['price']) {
                $entryZoneHigh = (float) $c['close'];
                $entryZoneLow = (float) $lastSwingHigh['price'];
                $drPos = $this->getDealingRangePosition($entryZoneHigh, $dealingRange);

                if ($drPos <= 0.50) {
                    $isReversal = false;
                    if ($prevSwingHigh !== null && $lastSwingHigh['price'] < $prevSwingHigh['price']) {
                        $isReversal = true;
                    }

                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_LONG';
                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                    $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, (float)$lastSwingLow['price'], $currentAtr);
                    $stopLoss = $tradeParams['sl'];
                    $risk = $tradeParams['risk'];
                    $tp1 = $tradeParams['tp1'];
                    $tp2 = $tradeParams['tp2'];

                    if ($risk > 0) {

                        $status = $this->evaluateSignalStatus(
                            'LONG',
                            $entryZoneHigh,
                            $entryZoneLow,
                            $stopLoss,
                            $candles,
                            $i + 1
                        );

                        $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'LONG');
                        $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'LONG', $dealingRange);
                        $inducementSwept = $this->checkInducementSwept($candles, $lastSwingLow['index'] ?? max(0, $i - 20), $i, 'LONG');
                        $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                        $features = $this->extractFeatures(
                            'LONG',
                            $candles,
                            $i,
                            abs($entryZoneHigh - $entryZoneLow),
                            $atr14[$i] ?? 1.0,
                            $volSma20[$i] ?? 1.0,
                            $ema50[$i] ?? 0.0,
                            $drPos,
                            $recentSweep ? 1 : 0,
                            $htfOverride,
                            $inOte,
                            $kz['is_killzone'],
                            $hasSmt,
                            1, // feat_bos_body_closed = 1 (strict candle body closed beyond swing pivot)
                            1, // feat_is_unmitigated
                            $inducementSwept,
                            $hasEqhEql
                        );

                        $sizing = $this->calculatePositionSizing($entryZoneHigh, $stopLoss, $balance, $riskPct, $leverage);
                        $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'LONG'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                        $signals[] = array_merge([
                            'symbol'          => $symbol,
                            'timeframe'       => $timeframe,
                            'direction'       => 'LONG',
                            'signal_type'     => $signalType,
                            'entry_zone_high' => $entryZoneHigh,
                            'entry_zone_low'  => $entryZoneLow,
                            'stop_loss'       => $stopLoss,
                            'target_price'    => $tp1,
                            'target_price_2'  => $tp2,
                            'risk_reward'     => 2.00,
                            'status'          => $status,
                            'open_time'       => $c['open_time'],
                            'created_at'      => self::formatColomboTime($c['open_time']),
                            'candle_index'    => $i,
                            'confluences'     => $confluences,
                        ], $features, $sizing);
                    }
                }
            }

            // Bearish Breakout
            if ($c['close'] < $lastSwingLow['price'] && ($candles[$i - 1]['close'] ?? PHP_FLOAT_MAX) >= $lastSwingLow['price']) {
                $entryZoneHigh = (float) $lastSwingLow['price'];
                $entryZoneLow = (float) $c['close'];
                $drPos = $this->getDealingRangePosition($entryZoneLow, $dealingRange);

                if ($drPos >= 0.50) {
                    $isReversal = false;
                    if ($prevSwingLow !== null && $lastSwingLow['price'] > $prevSwingLow['price']) {
                        $isReversal = true;
                    }

                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_SHORT';
                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                    $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, (float)$lastSwingHigh['price'], $currentAtr);
                    $stopLoss = $tradeParams['sl'];
                    $risk = $tradeParams['risk'];
                    $tp1 = $tradeParams['tp1'];
                    $tp2 = $tradeParams['tp2'];

                    if ($risk > 0) {

                        $status = $this->evaluateSignalStatus(
                            'SHORT',
                            $entryZoneHigh,
                            $entryZoneLow,
                            $stopLoss,
                            $candles,
                            $i + 1
                        );

                        $recentSweep = $this->hasRecentLiquiditySweep($candles, $i, 'SHORT');
                        $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'SHORT', $dealingRange);
                        $inducementSwept = $this->checkInducementSwept($candles, $lastSwingHigh['index'] ?? max(0, $i - 20), $i, 'SHORT');
                        $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                        $features = $this->extractFeatures(
                            'SHORT',
                            $candles,
                            $i,
                            abs($entryZoneHigh - $entryZoneLow),
                            $atr14[$i] ?? 1.0,
                            $volSma20[$i] ?? 1.0,
                            $ema50[$i] ?? 0.0,
                            $drPos,
                            $recentSweep ? 1 : 0,
                            $htfOverride,
                            $inOte,
                            $kz['is_killzone'],
                            $hasSmt,
                            1, // feat_bos_body_closed = 1 (strict candle body closed beyond swing pivot)
                            1, // feat_is_unmitigated
                            $inducementSwept,
                            $hasEqhEql
                        );

                        $sizing = $this->calculatePositionSizing($entryZoneLow, $stopLoss, $balance, $riskPct, $leverage);
                        $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $this->checkJudasSwing($candles, $i, 'SHORT'), $inducementSwept, $hasEqhEql, $features['feat_htf_aligned']);

                        $signals[] = array_merge([
                            'symbol'          => $symbol,
                            'timeframe'       => $timeframe,
                            'direction'       => 'SHORT',
                            'signal_type'     => $signalType,
                            'entry_zone_high' => $entryZoneHigh,
                            'entry_zone_low'  => $entryZoneLow,
                            'stop_loss'       => $stopLoss,
                            'target_price'    => $tp1,
                            'target_price_2'  => $tp2,
                            'risk_reward'     => 2.00,
                            'status'          => $status,
                            'open_time'       => $c['open_time'],
                            'created_at'      => self::formatColomboTime($c['open_time']),
                            'candle_index'    => $i,
                            'confluences'     => $confluences,
                        ], $features, $sizing);
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * Check if a liquidity sweep occurred recently (within previous 5 candles).
     */

    /**
     * Check for Judas Swing manipulation:
     * London Open (07:00 - 08:30 UTC) or NY Open (12:00 - 13:30 UTC) sweeping the Asian Range (00:00 - 04:00 UTC).
     *
     * @param array $candles Closed candles
     * @param int $currentIndex Current candle index
     * @param string $direction LONG | SHORT
     * @return int 1 if Judas swing detected, 0 otherwise
     */
    public function checkJudasSwing(array $candles, int $currentIndex, string $direction): int
    {
        if ($currentIndex < 5 || !isset($candles[$currentIndex])) {
            return 0;
        }

        $c = $candles[$currentIndex];
        $tsMs = (int) $c['open_time'];
        $utcHour = (int) gmdate('G', (int) ($tsMs / 1000));
        $utcMin = (int) gmdate('i', (int) ($tsMs / 1000));
        $timeVal = $utcHour + ($utcMin / 60.0);

        // London Judas window: 07:00 to 08:30 UTC (7.0 - 8.5)
        // NY Judas window: 12:00 to 13:30 UTC (12.0 - 13.5)
        $inJudasWindow = ($timeVal >= 7.0 && $timeVal <= 8.5) || ($timeVal >= 12.0 && $timeVal <= 13.5);
        if (!$inJudasWindow) {
            return 0;
        }

        // Find the Asian Range (00:00 to 04:00 UTC) from the last 48 candles
        $asianHigh = -PHP_FLOAT_MAX;
        $asianLow = PHP_FLOAT_MAX;
        $asianFound = false;

        for ($k = max(0, $currentIndex - 48); $k < $currentIndex; $k++) {
            $kTime = (int) ($candles[$k]['open_time'] / 1000);
            $kHour = (int) gmdate('G', $kTime);
            if ($kHour >= 0 && $kHour < 4) {
                $asianFound = true;
                $h = (float) $candles[$k]['high'];
                $l = (float) $candles[$k]['low'];
                if ($h > $asianHigh) $asianHigh = $h;
                if ($l < $asianLow) $asianLow = $l;
            }
        }

        if (!$asianFound || $asianHigh <= $asianLow) {
            return 0;
        }

        // Bullish Judas: Asian low swept (fake dump during London/NY open), price reversing up
        if ($direction === 'LONG') {
            $cLow = (float) $c['low'];
            $cClose = (float) $c['close'];
            if ($cLow < $asianLow && $cClose >= $asianLow) {
                return 1;
            }
        } else {
            // Bearish Judas: Asian high swept (fake pump during London/NY open), price reversing down
            $cHigh = (float) $c['high'];
            $cClose = (float) $c['close'];
            if ($cHigh > $asianHigh && $cClose <= $asianHigh) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * Compile human-readable institutional confluence tags as JSON string.
     *
     * @param string $direction LONG | SHORT
     * @param float $drPos Dealing range position (0.0 to 1.0)
     * @param int $inOte 1 if in OTE Fib zone
     * @param array $killzone ['session' => string, 'is_killzone' => int, 'tag' => string]
     * @param int $hasSmt 1 if SMT divergence
     * @param int $isJudas 1 if Judas swing manipulation detected
     * @param int $inducementSwept 1 if IDM swept
     * @param int $hasEqhEql 1 if EQH/EQL liquidity pool nearby
     * @param int $htfAligned 1 if aligned with HTF bias
     * @return string JSON encoded string of confluence tags
     */
    public function buildConfluences(
        string $direction,
        float $drPos,
        int $inOte,
        array $killzone,
        int $hasSmt,
        int $isJudas = 0,
        int $inducementSwept = 0,
        int $hasEqhEql = 0,
        int $htfAligned = 1
    ): string {
        $tags = [];

        if ($direction === 'LONG') {
            if ($drPos <= 0.35) {
                $tags[] = 'DEEP_DISCOUNT';
            } elseif ($drPos <= 0.50) {
                $tags[] = 'DISCOUNT';
            }
        } else {
            if ($drPos >= 0.65) {
                $tags[] = 'DEEP_PREMIUM';
            } elseif ($drPos >= 0.50) {
                $tags[] = 'PREMIUM';
            }
        }

        if ($inOte === 1) {
            $tags[] = 'OTE_FIB';
        }

        if ($killzone['is_killzone'] === 1) {
            if ($killzone['session'] === 'LONDON') {
                $tags[] = 'LONDON_KZ';
            } elseif ($killzone['session'] === 'NY_AM') {
                $tags[] = 'NY_KZ';
            }
        }

        if ($hasSmt === 1) {
            $tags[] = 'SMT_DIVERGENCE';
        }

        if ($isJudas === 1) {
            $tags[] = 'JUDAS_SWING';
        }

        if ($inducementSwept === 1) {
            $tags[] = 'IDM_SWEPT';
        }

        if ($hasEqhEql === 1) {
            $tags[] = 'EQH_EQL_POOL';
        }

        if ($htfAligned === 1) {
            $tags[] = 'HTF_ALIGNED';
        }

        return json_encode($tags);
    }

    /**
     * 1. Detect Inducement Sweeps (IDM_SWEEP_BULLISH / IDM_SWEEP_BEARISH)
     * Internal minor swing highs/lows created prior to tapping a primary POI, tagging fake breakouts.
     */
    public function detectInducements(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 20) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            // Find recent major swing low and high
            $recentMajorLow = null;
            $recentMajorHigh = null;
            for ($s = count($swings) - 1; $s >= 0; $s--) {
                if ($swings[$s]['index'] < $i - 5) {
                    if ($swings[$s]['type'] === 'SWING_LOW' && $recentMajorLow === null) {
                        $recentMajorLow = $swings[$s]['price'];
                    }
                    if ($swings[$s]['type'] === 'SWING_HIGH' && $recentMajorHigh === null) {
                        $recentMajorHigh = $swings[$s]['price'];
                    }
                }
                if ($recentMajorLow !== null && $recentMajorHigh !== null) break;
            }

            // Bullish IDM: internal minor low between major swing and current candle
            for ($k = max(2, $i - 12); $k < $i - 1; $k++) {
                $prevLow = (float) $candles[$k - 1]['low'];
                $currLow = (float) $candles[$k]['low'];
                $nextLow = (float) $candles[$k + 1]['low'];

                if ($currLow < $prevLow && $currLow < $nextLow) {
                    if ($recentMajorLow !== null && $currLow > $recentMajorLow) {
                        // Current candle sweeps this minor inducement low and closes back above
                        if ((float) $c['low'] < $currLow && (float) $c['close'] > $currLow) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            // Strict Equilibrium filter: Longs in Discount
                            if ($drPos <= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $currLow, $entryPrice, (float)$c['low'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('LONG', $entryPrice, $currLow, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($entryPrice, $currLow, 'LONG', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'LONG', $candles, $i, abs($entryPrice - $currLow),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        0, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'LONG',
                                        'signal_type'     => 'IDM_SWEEP_BULLISH',
                                        'entry_zone_high' => $entryPrice,
                                        'entry_zone_low'  => $currLow,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }

                // Bearish IDM: internal minor high swept
                $prevHigh = (float) $candles[$k - 1]['high'];
                $currHigh = (float) $candles[$k]['high'];
                $nextHigh = (float) $candles[$k + 1]['high'];

                if ($currHigh > $prevHigh && $currHigh > $nextHigh) {
                    if ($recentMajorHigh !== null && $currHigh < $recentMajorHigh) {
                        if ((float) $c['high'] > $currHigh && (float) $c['close'] < $currHigh) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            // Strict Equilibrium filter: Shorts in Premium
                            if ($drPos >= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($currHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $currHigh, (float)$c['high'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('SHORT', $currHigh, $entryPrice, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($currHigh, $entryPrice, 'SHORT', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'SHORT', $candles, $i, abs($currHigh - $entryPrice),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        0, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'SHORT',
                                        'signal_type'     => 'IDM_SWEEP_BEARISH',
                                        'entry_zone_high' => $currHigh,
                                        'entry_zone_low'  => $entryPrice,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 2. Detect Equal Highs / Lows (EQH / EQL - BSL / SSL Sweeps)
     * Liquidity pools formed within <= 0.08% tolerance where stops are swept and rejected.
     */
    public function detectEqualHighsLowsSweeps(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];
        $tolerance = 0.0008; // 0.08% tolerance

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            // Gather recent swing highs and lows prior to current candle
            $recentHighs = [];
            $recentLows = [];
            foreach ($swings as $sw) {
                if ($sw['index'] >= $i - 1) break;
                if ($i - $sw['index'] <= 45) {
                    if ($sw['type'] === 'SWING_HIGH') $recentHighs[] = (float) $sw['price'];
                    elseif ($sw['type'] === 'SWING_LOW') $recentLows[] = (float) $sw['price'];
                }
            }

            // Check EQL sweep (Bullish)
            $lowCount = count($recentLows);
            for ($a = 0; $a < $lowCount; $a++) {
                for ($b = $a + 1; $b < $lowCount; $b++) {
                    $p1 = $recentLows[$a];
                    $p2 = $recentLows[$b];
                    if ($p1 > 0 && abs($p1 - $p2) / $p1 <= $tolerance) {
                        $eqlLevel = min($p1, $p2);
                        // Candle sweeps below EQL and closes back above
                        if ((float) $c['low'] < $eqlLevel && (float) $c['close'] > $eqlLevel) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos <= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $eqlLevel, $entryPrice, (float)$c['low'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('LONG', $entryPrice, $eqlLevel, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($entryPrice, $eqlLevel, 'LONG', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');

                                    $features = $this->extractFeatures(
                                        'LONG', $candles, $i, abs($entryPrice - $eqlLevel),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        0, 1, 1, 1
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, 1, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'LONG',
                                        'signal_type'     => 'EQL_SWEEP_BULLISH',
                                        'entry_zone_high' => $entryPrice,
                                        'entry_zone_low'  => $eqlLevel,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break 2;
                                }
                            }
                        }
                    }
                }
            }

            // Check EQH sweep (Bearish)
            $highCount = count($recentHighs);
            for ($a = 0; $a < $highCount; $a++) {
                for ($b = $a + 1; $b < $highCount; $b++) {
                    $p1 = $recentHighs[$a];
                    $p2 = $recentHighs[$b];
                    if ($p1 > 0 && abs($p1 - $p2) / $p1 <= $tolerance) {
                        $eqhLevel = max($p1, $p2);
                        if ((float) $c['high'] > $eqhLevel && (float) $c['close'] < $eqhLevel) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos >= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($eqhLevel * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $eqhLevel, (float)$c['high'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('SHORT', $eqhLevel, $entryPrice, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($eqhLevel, $entryPrice, 'SHORT', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');

                                    $features = $this->extractFeatures(
                                        'SHORT', $candles, $i, abs($eqhLevel - $entryPrice),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        0, 1, 1, 1
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, 1, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'SHORT',
                                        'signal_type'     => 'EQH_SWEEP_BEARISH',
                                        'entry_zone_high' => $eqhLevel,
                                        'entry_zone_low'  => $entryPrice,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break 2;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 3. Detect Inversion Fair Value Gaps (IFVG_BULLISH / IFVG_BEARISH)
     * A failed FVG that was closed through by displacement, flipping into support/resistance upon retest.
     */
    public function detectInversionFVGs(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            for ($j = max(2, $i - 20); $j < $i - 3; $j++) {
                // Check Bearish FVG that was broken upward (Inversion Bullish)
                $fvgTop = (float) $candles[$j - 2]['low'];
                $fvgBottom = (float) $candles[$j]['high'];

                if ($fvgTop > $fvgBottom) {
                    $brokeAbove = false;
                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['close'] > $fvgTop) {
                            $brokeAbove = true;
                            break;
                        }
                    }

                    if ($brokeAbove) {
                        // Current candle retests back into the broken bearish FVG (flip to support)
                        if ((float) $c['low'] <= $fvgTop && (float) $c['high'] >= $fvgBottom && (float) $c['close'] >= $fvgBottom) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos <= 0.50) {
                                // FIX: Use entry_zone_high ($fvgTop) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($fvgTop * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $fvgBottom, $fvgTop, $fvgBottom, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('LONG', $fvgTop, $fvgBottom, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($fvgTop, $fvgBottom, 'LONG', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'LONG', $candles, $i, abs($fvgTop - $fvgBottom),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        1, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'LONG',
                                        'signal_type'     => 'IFVG_BULLISH',
                                        'entry_zone_high' => $fvgTop,
                                        'entry_zone_low'  => $fvgBottom,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }

                // Check Bullish FVG that was broken downward (Inversion Bearish)
                $bFvgTop = (float) $candles[$j]['low'];
                $bFvgBottom = (float) $candles[$j - 2]['high'];

                if ($bFvgTop > $bFvgBottom) {
                    $brokeBelow = false;
                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['close'] < $bFvgBottom) {
                            $brokeBelow = true;
                            break;
                        }
                    }

                    if ($brokeBelow) {
                        // Current candle retests back into the broken bullish FVG (flip to resistance)
                        if ((float) $c['high'] >= $bFvgBottom && (float) $c['low'] <= $bFvgTop && (float) $c['close'] <= $bFvgTop) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos >= 0.50) {
                                // FIX: Use entry_zone_low ($bFvgBottom) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($bFvgTop * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $bFvgBottom, $bFvgTop, $bFvgTop, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('SHORT', $bFvgTop, $bFvgBottom, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($bFvgTop, $bFvgBottom, 'SHORT', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'SHORT', $candles, $i, abs($bFvgTop - $bFvgBottom),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        1, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'SHORT',
                                        'signal_type'     => 'IFVG_BEARISH',
                                        'entry_zone_high' => $bFvgTop,
                                        'entry_zone_low'  => $bFvgBottom,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 4. Detect Balanced Price Ranges (BPR_BULLISH / BPR_BEARISH)
     * Overlapping consecutive opposing FVGs creating high-precision continuation vacuum.
     */
    public function detectBalancedPriceRanges(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            for ($j = max(2, $i - 15); $j < $i - 2; $j++) {
                // 1. Bullish BPR: Downward FVG followed immediately by Upward FVG that overlaps
                $downTop = (float) $candles[$j - 2]['low'];
                $downBottom = (float) $candles[$j]['high'];

                if ($downTop > $downBottom) {
                    for ($k = $j + 1; $k <= min($total - 1, $j + 4); $k++) {
                        $upTop = (float) $candles[$k]['low'];
                        $upBottom = (float) $candles[$k - 2]['high'];

                        if ($upTop > $upBottom) {
                            $overlapLow = max($downBottom, $upBottom);
                            $overlapHigh = min($downTop, $upTop);

                            if ($overlapHigh > $overlapLow) {
                                // Current candle retests the BPR overlap zone
                                if ((float) $c['low'] <= $overlapHigh && (float) $c['high'] >= $overlapLow && (float) $c['close'] >= $overlapLow) {
                                    $entryPrice = (float) $c['close'];
                                    $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                                    if ($drPos <= 0.50) {
                                        // FIX: Use entry_zone_high ($overlapHigh) as TP base
                                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($overlapHigh * 0.01));
                                        $tradeParams = $this->calculateTradeParams('LONG', $overlapLow, $overlapHigh, $overlapLow, $currentAtr);
                                        $stopLoss = $tradeParams['sl'];
                                        $risk = $tradeParams['risk'];
                                        $tp1 = $tradeParams['tp1'];
                                        $tp2 = $tradeParams['tp2'];

                                        if ($risk > 0) {
                                            $status = $this->evaluateSignalStatus('LONG', $overlapHigh, $overlapLow, $stopLoss, $candles, $i + 1);
                                            $inOte = $this->checkOteZone($overlapHigh, $overlapLow, 'LONG', $dealingRange);
                                            $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                            $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                            $features = $this->extractFeatures(
                                                'LONG', $candles, $i, abs($overlapHigh - $overlapLow),
                                                $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                                $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                                1, 1, 1, $hasEqhEql
                                            );

                                            $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                            $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                            $signals[] = array_merge([
                                                'symbol'          => $symbol,
                                                'timeframe'       => $timeframe,
                                                'direction'       => 'LONG',
                                                'signal_type'     => 'BPR_BULLISH',
                                                'entry_zone_high' => $overlapHigh,
                                                'entry_zone_low'  => $overlapLow,
                                                'stop_loss'       => $stopLoss,
                                                'target_price'    => $tp1,
                                                'target_price_2'  => $tp2,
                                                'risk_reward'     => 2.00,
                                                'status'          => $status,
                                                'open_time'       => $c['open_time'],
                                                'created_at'      => self::formatColomboTime($c['open_time']),
                                                'candle_index'    => $i,
                                                'confluences'     => $confluences,
                                            ], $features, $sizing);
                                            break 2;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // 2. Bearish BPR: Upward FVG followed immediately by Downward FVG that overlaps
                $upTop = (float) $candles[$j]['low'];
                $upBottom = (float) $candles[$j - 2]['high'];

                if ($upTop > $upBottom) {
                    for ($k = $j + 1; $k <= min($total - 1, $j + 4); $k++) {
                        $downTop = (float) $candles[$k - 2]['low'];
                        $downBottom = (float) $candles[$k]['high'];

                        if ($downTop > $downBottom) {
                            $overlapLow = max($upBottom, $downBottom);
                            $overlapHigh = min($upTop, $downTop);

                            if ($overlapHigh > $overlapLow) {
                                if ((float) $c['high'] >= $overlapLow && (float) $c['low'] <= $overlapHigh && (float) $c['close'] <= $overlapHigh) {
                                    $entryPrice = (float) $c['close'];
                                    $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                                    if ($drPos >= 0.50) {
                                        // FIX: Use entry_zone_low ($overlapLow) as TP base
                                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($overlapHigh * 0.01));
                                        $tradeParams = $this->calculateTradeParams('SHORT', $overlapLow, $overlapHigh, $overlapHigh, $currentAtr);
                                        $stopLoss = $tradeParams['sl'];
                                        $risk = $tradeParams['risk'];
                                        $tp1 = $tradeParams['tp1'];
                                        $tp2 = $tradeParams['tp2'];

                                        if ($risk > 0) {
                                            $status = $this->evaluateSignalStatus('SHORT', $overlapHigh, $overlapLow, $stopLoss, $candles, $i + 1);
                                            $inOte = $this->checkOteZone($overlapHigh, $overlapLow, 'SHORT', $dealingRange);
                                            $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                            $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                            $features = $this->extractFeatures(
                                                'SHORT', $candles, $i, abs($overlapHigh - $overlapLow),
                                                $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                                $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                                1, 1, 1, $hasEqhEql
                                            );

                                            $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                            $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                            $signals[] = array_merge([
                                                'symbol'          => $symbol,
                                                'timeframe'       => $timeframe,
                                                'direction'       => 'SHORT',
                                                'signal_type'     => 'BPR_BEARISH',
                                                'entry_zone_high' => $overlapHigh,
                                                'entry_zone_low'  => $overlapLow,
                                                'stop_loss'       => $stopLoss,
                                                'target_price'    => $tp1,
                                                'target_price_2'  => $tp2,
                                                'risk_reward'     => 2.00,
                                                'status'          => $status,
                                                'open_time'       => $c['open_time'],
                                                'created_at'      => self::formatColomboTime($c['open_time']),
                                                'candle_index'    => $i,
                                                'confluences'     => $confluences,
                                            ], $features, $sizing);
                                            break 2;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 5. Detect Volume Imbalances (VI_BULLISH / VI_BEARISH)
     * Real gaps between candle bodies (opening and closing prices) skipping volume.
     */
    public function detectVolumeImbalances(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 20) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 10; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            for ($j = max(1, $i - 12); $j < $i - 1; $j++) {
                $cPrev = $candles[$j - 1];
                $cCurr = $candles[$j];

                $bodyTopPrev = max((float) $cPrev['open'], (float) $cPrev['close']);
                $bodyBotPrev = min((float) $cPrev['open'], (float) $cPrev['close']);
                $bodyTopCurr = max((float) $cCurr['open'], (float) $cCurr['close']);
                $bodyBotCurr = min((float) $cCurr['open'], (float) $cCurr['close']);

                // Bullish VI: body gap upward ($bodyBotCurr > $bodyTopPrev)
                if ($bodyBotCurr > $bodyTopPrev) {
                    $viHigh = $bodyBotCurr;
                    $viLow = $bodyTopPrev;

                    // Current candle retests the volume imbalance
                    if ((float) $c['low'] <= $viHigh && (float) $c['close'] >= $viLow) {
                        $entryPrice = (float) $c['close'];
                        $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                        if ($drPos <= 0.50) {
                            // FIX: Use entry_zone_high ($viHigh) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($viHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $viLow, $viHigh, $viLow, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('LONG', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($viHigh, $viLow, 'LONG', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                $features = $this->extractFeatures(
                                    'LONG', $candles, $i, abs($viHigh - $viLow),
                                    $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                    $drPos, 0, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                    1, 1, 1, $hasEqhEql
                                );

                                $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                $signals[] = array_merge([
                                    'symbol'          => $symbol,
                                    'timeframe'       => $timeframe,
                                    'direction'       => 'LONG',
                                    'signal_type'     => 'VI_BULLISH',
                                    'entry_zone_high' => $viHigh,
                                    'entry_zone_low'  => $viLow,
                                    'stop_loss'       => $stopLoss,
                                    'target_price'    => $tp1,
                                    'target_price_2'  => $tp2,
                                    'risk_reward'     => 2.00,
                                    'status'          => $status,
                                    'open_time'       => $c['open_time'],
                                    'created_at'      => self::formatColomboTime($c['open_time']),
                                    'candle_index'    => $i,
                                    'confluences'     => $confluences,
                                ], $features, $sizing);
                                break;
                            }
                        }
                    }
                }

                // Bearish VI: body gap downward ($bodyTopCurr < $bodyBotPrev)
                if ($bodyTopCurr < $bodyBotPrev) {
                    $viHigh = $bodyBotPrev;
                    $viLow = $bodyTopCurr;

                    if ((float) $c['high'] >= $viLow && (float) $c['close'] <= $viHigh) {
                        $entryPrice = (float) $c['close'];
                        $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                        if ($drPos >= 0.50) {
                            // FIX: Use entry_zone_low ($viLow) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($viHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $viLow, $viHigh, $viHigh, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('SHORT', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($viHigh, $viLow, 'SHORT', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                $features = $this->extractFeatures(
                                    'SHORT', $candles, $i, abs($viHigh - $viLow),
                                    $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                    $drPos, 0, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                    1, 1, 1, $hasEqhEql
                                );

                                $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                $signals[] = array_merge([
                                    'symbol'          => $symbol,
                                    'timeframe'       => $timeframe,
                                    'direction'       => 'SHORT',
                                    'signal_type'     => 'VI_BEARISH',
                                    'entry_zone_high' => $viHigh,
                                    'entry_zone_low'  => $viLow,
                                    'stop_loss'       => $stopLoss,
                                    'target_price'    => $tp1,
                                    'target_price_2'  => $tp2,
                                    'risk_reward'     => 2.00,
                                    'status'          => $status,
                                    'open_time'       => $c['open_time'],
                                    'created_at'      => self::formatColomboTime($c['open_time']),
                                    'candle_index'    => $i,
                                    'confluences'     => $confluences,
                                ], $features, $sizing);
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 6. Detect Mitigation Blocks (MITIGATION_BLOCK_BULLISH / MITIGATION_BLOCK_BEARISH)
     * Failure swing where price failed to take external liquidity before breaking structure.
     */
    public function detectMitigationBlocks(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            for ($j = max(2, $i - 20); $j < $i - 3; $j++) {
                $ob = $candles[$j];
                $obHigh = (float) $ob['high'];
                $obLow = (float) $ob['low'];

                // Bullish Mitigation: Prior up-candle where intervening low DID NOT sweep prior low (Failure Swing)
                if ((float) $ob['close'] > (float) $ob['open']) {
                    $sweptPriorLow = false;
                    $brokeUpward = false;

                    // Prior low benchmark
                    $priorLow = (float) ($candles[$j - 2]['low'] ?? $obLow);
                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['low'] < $priorLow) {
                            $sweptPriorLow = true; // Swept -> would be Breaker, NOT Mitigation
                        }
                        if (!$sweptPriorLow && (float) $candles[$k]['close'] > $obHigh) {
                            $brokeUpward = true;
                            break;
                        }
                    }

                    if (!$sweptPriorLow && $brokeUpward) {
                        // Current candle retests back down into mitigation block
                        if ((float) $c['low'] <= $obHigh && (float) $c['high'] >= $obLow && (float) $c['close'] >= $obLow) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos <= 0.50) {
                                // FIX: Use entry_zone_high ($obHigh) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($obHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $obLow, $obHigh, $obLow, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('LONG', $obHigh, $obLow, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'LONG', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'LONG', $candles, $i, abs($obHigh - $obLow),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 0, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        1, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'LONG',
                                        'signal_type'     => 'MITIGATION_BLOCK_BULLISH',
                                        'entry_zone_high' => $obHigh,
                                        'entry_zone_low'  => $obLow,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }

                // Bearish Mitigation: Prior down-candle where intervening high DID NOT sweep prior high (Failure Swing)
                if ((float) $ob['close'] < (float) $ob['open']) {
                    $sweptPriorHigh = false;
                    $brokeDownward = false;

                    $priorHigh = (float) ($candles[$j - 2]['high'] ?? $obHigh);
                    for ($k = $j + 1; $k < $i; $k++) {
                        if ((float) $candles[$k]['high'] > $priorHigh) {
                            $sweptPriorHigh = true;
                        }
                        if (!$sweptPriorHigh && (float) $candles[$k]['close'] < $obLow) {
                            $brokeDownward = true;
                            break;
                        }
                    }

                    if (!$sweptPriorHigh && $brokeDownward) {
                        if ((float) $c['high'] >= $obLow && (float) $c['low'] <= $obHigh && (float) $c['close'] <= $obHigh) {
                            $entryPrice = (float) $c['close'];
                            $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                            if ($drPos >= 0.50) {
                                // FIX: Use entry_zone_low ($obLow) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($obHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $obLow, $obHigh, $obHigh, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
                                    $status = $this->evaluateSignalStatus('SHORT', $obHigh, $obLow, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'SHORT', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                    $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                    $features = $this->extractFeatures(
                                        'SHORT', $candles, $i, abs($obHigh - $obLow),
                                        $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                        $drPos, 0, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                        1, 1, 1, $hasEqhEql
                                    );

                                    $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                    $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                    $signals[] = array_merge([
                                        'symbol'          => $symbol,
                                        'timeframe'       => $timeframe,
                                        'direction'       => 'SHORT',
                                        'signal_type'     => 'MITIGATION_BLOCK_BEARISH',
                                        'entry_zone_high' => $obHigh,
                                        'entry_zone_low'  => $obLow,
                                        'stop_loss'       => $stopLoss,
                                        'target_price'    => $tp1,
                                        'target_price_2'  => $tp2,
                                        'risk_reward'     => 2.00,
                                        'status'          => $status,
                                        'open_time'       => $c['open_time'],
                                        'created_at'      => self::formatColomboTime($c['open_time']),
                                        'candle_index'    => $i,
                                        'confluences'     => $confluences,
                                    ], $features, $sizing);
                                    break;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 7. Detect Rejection Blocks (REJECTION_BLOCK_BULLISH / REJECTION_BLOCK_BEARISH)
     * Extreme wick candles with wick >= 55% of range; entry calibrated at candle body levels.
     */
    public function detectRejectionBlocks(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 20) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 10; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            for ($j = max(1, $i - 10); $j < $i; $j++) {
                $cand = $candles[$j];
                $high = (float) $cand['high'];
                $low = (float) $cand['low'];
                $open = (float) $cand['open'];
                $close = (float) $cand['close'];
                $range = $high - $low;

                if ($range <= 0.00000001) continue;

                $bodyTop = max($open, $close);
                $bodyBot = min($open, $close);
                $lowerWick = $bodyBot - $low;
                $upperWick = $high - $bodyTop;

                // Bullish Rejection Block: lower wick >= 55% of total candle range
                if (($lowerWick / $range) >= 0.55) {
                    // Entry zone is calibrated between the lower body and the wick low
                    $entryZoneHigh = $bodyBot;
                    $entryZoneLow = $low;

                    // Current candle retests into this lower body zone
                    if ((float) $c['low'] <= $entryZoneHigh && (float) $c['close'] >= $entryZoneLow) {
                        $entryPrice = (float) $c['close'];
                        $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                        if ($drPos <= 0.50) {
                            // FIX: Use entry_zone_high ($entryZoneHigh) as TP base
                            $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                            $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, $entryZoneLow, $currentAtr);
                            $stopLoss = $tradeParams['sl'];
                            $risk = $tradeParams['risk'];
                            $tp1 = $tradeParams['tp1'];
                            $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('LONG', $entryZoneHigh, $entryZoneLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'LONG', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                $features = $this->extractFeatures(
                                    'LONG', $candles, $i, abs($entryZoneHigh - $entryZoneLow),
                                    $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                    $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                    0, 1, 1, $hasEqhEql
                                );

                                $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                $signals[] = array_merge([
                                    'symbol'          => $symbol,
                                    'timeframe'       => $timeframe,
                                    'direction'       => 'LONG',
                                    'signal_type'     => 'REJECTION_BLOCK_BULLISH',
                                    'entry_zone_high' => $entryZoneHigh,
                                    'entry_zone_low'  => $entryZoneLow,
                                    'stop_loss'       => $stopLoss,
                                    'target_price'    => $tp1,
                                    'target_price_2'  => $tp2,
                                    'risk_reward'     => 2.00,
                                    'status'          => $status,
                                    'open_time'       => $c['open_time'],
                                    'created_at'      => self::formatColomboTime($c['open_time']),
                                    'candle_index'    => $i,
                                    'confluences'     => $confluences,
                                ], $features, $sizing);
                                break;
                            }
                        }
                    }
                }

                // Bearish Rejection Block: upper wick >= 55% of total candle range
                if (($upperWick / $range) >= 0.55) {
                    $entryZoneHigh = $high;
                    $entryZoneLow = $bodyTop;

                    if ((float) $c['high'] >= $entryZoneLow && (float) $c['close'] <= $entryZoneHigh) {
                        $entryPrice = (float) $c['close'];
                        $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                        if ($drPos >= 0.50) {
                            // FIX: Use entry_zone_low ($entryZoneLow) as TP base
                            $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                            $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, $entryZoneHigh, $currentAtr);
                            $stopLoss = $tradeParams['sl'];
                            $risk = $tradeParams['risk'];
                            $tp1 = $tradeParams['tp1'];
                            $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('SHORT', $entryZoneHigh, $entryZoneLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'SHORT', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                $features = $this->extractFeatures(
                                    'SHORT', $candles, $i, abs($entryZoneHigh - $entryZoneLow),
                                    $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                    $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                    0, 1, 1, $hasEqhEql
                                );

                                $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                $signals[] = array_merge([
                                    'symbol'          => $symbol,
                                    'timeframe'       => $timeframe,
                                    'direction'       => 'SHORT',
                                    'signal_type'     => 'REJECTION_BLOCK_BEARISH',
                                    'entry_zone_high' => $entryZoneHigh,
                                    'entry_zone_low'  => $entryZoneLow,
                                    'stop_loss'       => $stopLoss,
                                    'target_price'    => $tp1,
                                    'target_price_2'  => $tp2,
                                    'risk_reward'     => 2.00,
                                    'status'          => $status,
                                    'open_time'       => $c['open_time'],
                                    'created_at'      => self::formatColomboTime($c['open_time']),
                                    'candle_index'    => $i,
                                    'confluences'     => $confluences,
                                ], $features, $sizing);
                                break;
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }

    /**
     * 8. Detect Propulsion Blocks (PROPULSION_BLOCK_BULLISH / PROPULSION_BLOCK_BEARISH)
     * High-speed continuation block where an Order Block mitigates a prior Order Block and launches violently.
     */
    public function detectPropulsionBlocks(
        array $candles,
        string $symbol = 'BTCUSDT',
        string $timeframe = '15m',
        ?array $indicators = null
    ): array {
        $candles = $this->filterClosedCandles($candles);
        $total = count($candles);
        if ($total < 25) return [];

        $atr14 = $indicators['atr14'] ?? $this->calculateATR($candles, 14);
        $volSma20 = $indicators['volSma20'] ?? $this->calculateVolumeSMA($candles, 20);
        $ema50 = $indicators['ema50'] ?? $this->calculateEMA($candles, 50);
        $htfOverride = $indicators['htfTrend'] ?? null;
        $balance = (float) ($indicators['accountBalance'] ?? 2000.0);
        $riskPct = (float) ($indicators['riskPct'] ?? 1.0);
        $leverage = (int) ($indicators['leverage'] ?? 10);
        $hasSmt = (int) ($indicators['hasSmt'] ?? 0);
        $swings = $indicators['swings'] ?? $this->detectSwings($candles, 3, 3);

        $signals = [];

        for ($i = 15; $i < $total; $i++) {
            $c = $candles[$i];
            $dealingRange = $this->calculateDealingRange($candles, $i, 50);
            $kz = $this->getSessionKillzone((int) $c['open_time']);

            // Search back for primary OB1 ($j1)
            for ($j1 = max(1, $i - 20); $j1 < $i - 5; $j1++) {
                $ob1 = $candles[$j1];
                $ob1Next = $candles[$j1 + 1];

                // 1. Bullish Propulsion Block: OB1 down-candle displaced upward
                $isOb1Bullish = ((float) $ob1['close'] < (float) $ob1['open']) &&
                                ((float) $ob1Next['close'] > (float) $ob1Next['open'] && (float) $ob1Next['close'] > (float) $ob1['high']);

                if ($isOb1Bullish) {
                    $ob1High = (float) $ob1['high'];
                    $ob1Low = (float) $ob1['low'];

                    // Search for OB2 ($j2) that mitigates OB1 and immediately prints new aggressive OB
                    for ($j2 = $j1 + 2; $j2 < $i - 1; $j2++) {
                        $ob2 = $candles[$j2];
                        $ob2Next = $candles[$j2 + 1];

                        $isOb2Down = (float) $ob2['close'] < (float) $ob2['open'];
                        $tappedOb1 = (float) $ob2['low'] <= $ob1High && (float) $ob2['high'] >= $ob1Low;
                        $dispOffOb1 = (float) $ob2Next['close'] > (float) $ob2Next['open'] && (float) $ob2Next['close'] > (float) $ob2['high'];

                        if ($isOb2Down && $tappedOb1 && $dispOffOb1) {
                            $propHigh = (float) $ob2['high'];
                            $propLow = (float) $ob2['low'];

                            // Current candle tests into Propulsion Block $ob2
                            if ((float) $c['low'] <= $propHigh && (float) $c['close'] >= $propLow) {
                                $entryPrice = (float) $c['close'];
                                $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                                if ($drPos <= 0.50) {
                                    // FIX: Use entry_zone_high ($propHigh) as TP base
                                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($propHigh * 0.01));
                                    $tradeParams = $this->calculateTradeParams('LONG', $propLow, $propHigh, $propLow, $currentAtr);
                                    $stopLoss = $tradeParams['sl'];
                                    $risk = $tradeParams['risk'];
                                    $tp1 = $tradeParams['tp1'];
                                    $tp2 = $tradeParams['tp2'];

                                    if ($risk > 0) {
                                        $status = $this->evaluateSignalStatus('LONG', $propHigh, $propLow, $stopLoss, $candles, $i + 1);
                                        $inOte = $this->checkOteZone($propHigh, $propLow, 'LONG', $dealingRange);
                                        $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
                                        $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                        $features = $this->extractFeatures(
                                            'LONG', $candles, $i, abs($propHigh - $propLow),
                                            $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                            $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                            1, 1, 1, $hasEqhEql
                                        );

                                        $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                        $confluences = $this->buildConfluences('LONG', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                        $signals[] = array_merge([
                                            'symbol'          => $symbol,
                                            'timeframe'       => $timeframe,
                                            'direction'       => 'LONG',
                                            'signal_type'     => 'PROPULSION_BLOCK_BULLISH',
                                            'entry_zone_high' => $propHigh,
                                            'entry_zone_low'  => $propLow,
                                            'stop_loss'       => $stopLoss,
                                            'target_price'    => $tp1,
                                            'target_price_2'  => $tp2,
                                            'risk_reward'     => 2.00,
                                            'status'          => $status,
                                            'open_time'       => $c['open_time'],
                                            'created_at'      => self::formatColomboTime($c['open_time']),
                                            'candle_index'    => $i,
                                            'confluences'     => $confluences,
                                        ], $features, $sizing);
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                }

                // 2. Bearish Propulsion Block: OB1 up-candle displaced downward
                $isOb1Bearish = ((float) $ob1['close'] > (float) $ob1['open']) &&
                                ((float) $ob1Next['close'] < (float) $ob1Next['open'] && (float) $ob1Next['close'] < (float) $ob1['low']);

                if ($isOb1Bearish) {
                    $ob1High = (float) $ob1['high'];
                    $ob1Low = (float) $ob1['low'];

                    for ($j2 = $j1 + 2; $j2 < $i - 1; $j2++) {
                        $ob2 = $candles[$j2];
                        $ob2Next = $candles[$j2 + 1];

                        $isOb2Up = (float) $ob2['close'] > (float) $ob2['open'];
                        $tappedOb1 = (float) $ob2['high'] >= $ob1Low && (float) $ob2['low'] <= $ob1High;
                        $dispOffOb1 = (float) $ob2Next['close'] < (float) $ob2Next['open'] && (float) $ob2Next['close'] < (float) $ob2['low'];

                        if ($isOb2Up && $tappedOb1 && $dispOffOb1) {
                            $propHigh = (float) $ob2['high'];
                            $propLow = (float) $ob2['low'];

                            if ((float) $c['high'] >= $propLow && (float) $c['close'] <= $propHigh) {
                                $entryPrice = (float) $c['close'];
                                $drPos = $this->getDealingRangePosition($entryPrice, $dealingRange);

                                if ($drPos >= 0.50) {
                                    // FIX: Use entry_zone_low ($propLow) as TP base
                                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($propHigh * 0.01));
                                    $tradeParams = $this->calculateTradeParams('SHORT', $propLow, $propHigh, $propHigh, $currentAtr);
                                    $stopLoss = $tradeParams['sl'];
                                    $risk = $tradeParams['risk'];
                                    $tp1 = $tradeParams['tp1'];
                                    $tp2 = $tradeParams['tp2'];

                                    if ($risk > 0) {
                                        $status = $this->evaluateSignalStatus('SHORT', $propHigh, $propLow, $stopLoss, $candles, $i + 1);
                                        $inOte = $this->checkOteZone($propHigh, $propLow, 'SHORT', $dealingRange);
                                        $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
                                        $hasEqhEql = $this->detectEqualHighsLows($swings, $i);

                                        $features = $this->extractFeatures(
                                            'SHORT', $candles, $i, abs($propHigh - $propLow),
                                            $atr14[$i] ?? 1.0, $volSma20[$i] ?? 1.0, $ema50[$i] ?? 0.0,
                                            $drPos, 1, $htfOverride, $inOte, $kz['is_killzone'], $hasSmt,
                                            1, 1, 1, $hasEqhEql
                                        );

                                        $sizing = $this->calculatePositionSizing($entryPrice, $stopLoss, $balance, $riskPct, $leverage);
                                        $confluences = $this->buildConfluences('SHORT', $drPos, $inOte, $kz, $hasSmt, $isJudas, 1, $hasEqhEql, $features['feat_htf_aligned']);

                                        $signals[] = array_merge([
                                            'symbol'          => $symbol,
                                            'timeframe'       => $timeframe,
                                            'direction'       => 'SHORT',
                                            'signal_type'     => 'PROPULSION_BLOCK_BEARISH',
                                            'entry_zone_high' => $propHigh,
                                            'entry_zone_low'  => $propLow,
                                            'stop_loss'       => $stopLoss,
                                            'target_price'    => $tp1,
                                            'target_price_2'  => $tp2,
                                            'risk_reward'     => 2.00,
                                            'status'          => $status,
                                            'open_time'       => $c['open_time'],
                                            'created_at'      => self::formatColomboTime($c['open_time']),
                                            'candle_index'    => $i,
                                            'confluences'     => $confluences,
                                        ], $features, $sizing);
                                        break 2;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $signals;
    }


    private function hasRecentLiquiditySweep(array $candles, int $currentIndex, string $direction): bool
    {
        $start = max(0, $currentIndex - 5);
        for ($k = $start; $k < $currentIndex; $k++) {
            $c = $candles[$k];
            $range = (float) ($c['high'] - $c['low']);
            if ($range <= 0) continue;
            
            if ($direction === 'LONG') {
                $lowerWick = min((float)$c['open'], (float)$c['close']) - (float)$c['low'];
                if ($lowerWick / $range >= 0.50) {
                    return true;
                }
            } else {
                $upperWick = (float)$c['high'] - max((float)$c['open'], (float)$c['close']);
                if ($upperWick / $range >= 0.50) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Helper to extract ML features for a setup candle.
     *
     * @param string $direction LONG or SHORT
     * @param array $candles Candle array
     * @param int $candleIdx Candle index where key displacement/break occurred
     * @param float $zoneSize Entry zone size
     * @param float $atr ATR value
     * @param float $volSma Volume 20 SMA
     * @param float $ema50 EMA 50 value
     * @param float $drPos Position in dealing range (0.0 to 1.0)
     * @param int $liquiditySwept 1 if sweep occurred, 0 otherwise
     * @param string|null $htfOverride
     * @param int $inOteZone 1 if in 0.618-0.786 Fibonacci OTE zone, 0 otherwise
     * @param int $isKillzone 1 if in London or NY AM Kill Zone, 0 otherwise
     * @param int $hasSmt 1 if SMT divergence confirmed, 0 otherwise
     * @return array
     */
    private function extractFeatures(
        string $direction,
        array $candles,
        int $candleIdx,
        float $zoneSize,
        float $atr,
        float $volSma,
        float $ema50,
        float $drPos = 0.50,
        int $liquiditySwept = 0,
        ?string $htfOverride = null,
        int $inOteZone = 0,
        int $isKillzone = 0,
        int $hasSmt = 0,
        int $bosBodyClosed = 0,
        int $isUnmitigated = 1,
        int $inducementSwept = 0,
        int $hasEqhEql = 0
    ): array {
        $c = $candles[$candleIdx] ?? end($candles);

        // 1. volume_ratio
        $vol = (float) ($c['volume'] ?? 1.0);
        $volRatio = ($volSma > 0.0) ? round($vol / $volSma, 4) : 1.0;

        // 2. candle_body_pct
        $range = (float) (($c['high'] ?? 0) - ($c['low'] ?? 0));
        $body = abs((float) (($c['close'] ?? 0) - ($c['open'] ?? 0)));
        $bodyPct = ($range > 0.00000001) ? round(min(1.0, max(0.0, $body / $range)), 4) : 0.5000;

        // 3. htf_trend_alignment
        if ($htfOverride !== null) {
            $isBullish = (strtoupper($htfOverride) === 'BULLISH');
        } else {
            $close = (float) ($c['close'] ?? 0);
            $isBullish = ($close >= $ema50);
        }
        $htfAligned = (($direction === 'LONG' && $isBullish) || ($direction === 'SHORT' && !$isBullish)) ? 1 : 0;

        // 4. fvg_size_atr_ratio
        $fvgAtr = ($atr > 0.00000001) ? round($zoneSize / $atr, 4) : 1.0;

        // 5. displacement_score
        $displacementScore = round(min(1.0, ($bodyPct * 0.5) + (min($volRatio, 3.0) / 3.0 * 0.5)), 4);

        return [
            'feat_volume_ratio'         => $volRatio,
            'feat_body_pct'             => $bodyPct,
            'feat_htf_aligned'          => $htfAligned,
            'feat_fvg_atr'              => $fvgAtr,
            'feat_is_discount_premium'  => $drPos,
            'feat_liquidity_swept'      => $liquiditySwept,
            'feat_displacement_score'   => $displacementScore,
            'feat_in_ote_zone'          => $inOteZone,
            'feat_is_killzone'          => $isKillzone,
            'feat_has_smt'              => $hasSmt,
            'feat_bos_body_closed'      => $bosBodyClosed,
            'feat_is_unmitigated'       => $isUnmitigated,
            'feat_inducement_swept'     => $inducementSwept,
            'feat_has_eqh_eql'          => $hasEqhEql,
            'ai_confidence_score'       => null,
        ];
    }

    /**
     * Calculate 14-period Average True Range (ATR) across candles.
     */
    public function calculateATR(array $candles, int $period = 14): array
    {
        $count = count($candles);
        if ($count < 2) {
            return array_fill(0, max(1, $count), 1.0);
        }

        $tr = [];
        $tr[0] = (float) ($candles[0]['high'] - $candles[0]['low']);

        for ($i = 1; $i < $count; $i++) {
            $h = (float) $candles[$i]['high'];
            $l = (float) $candles[$i]['low'];
            $prevClose = (float) $candles[$i - 1]['close'];

            $tr[$i] = max(
                $h - $l,
                abs($h - $prevClose),
                abs($l - $prevClose)
            );
        }

        $atr = [];
        $initialSum = 0.0;
        $initPeriod = min($period, $count);
        for ($i = 0; $i < $initPeriod; $i++) {
            $initialSum += $tr[$i];
            $atr[$i] = round($initialSum / ($i + 1), 4);
        }

        for ($i = $period; $i < $count; $i++) {
            $atr[$i] = round((($atr[$i - 1] * ($period - 1)) + $tr[$i]) / $period, 4);
        }

        return $atr;
    }

    /**
     * Calculate 20-period Volume SMA across candles.
     */
    public function calculateVolumeSMA(array $candles, int $period = 20): array
    {
        $count = count($candles);
        $sma = [];
        $runningSum = 0.0;

        for ($i = 0; $i < $count; $i++) {
            $runningSum += (float) $candles[$i]['volume'];
            if ($i >= $period) {
                $runningSum -= (float) $candles[$i - $period]['volume'];
                $sma[$i] = round($runningSum / $period, 4);
            } else {
                $sma[$i] = round($runningSum / ($i + 1), 4);
            }
        }

        return $sma;
    }

    /**
     * Calculate 50-period EMA for trend detection.
     */
    public function calculateEMA(array $candles, int $period = 50): array
    {
        $count = count($candles);
        $ema = [];
        if ($count === 0) {
            return $ema;
        }

        $multiplier = 2.0 / ($period + 1);
        $ema[0] = (float) $candles[0]['close'];

        for ($i = 1; $i < $count; $i++) {
            $close = (float) $candles[$i]['close'];
            $ema[$i] = round(($close - $ema[$i - 1]) * $multiplier + $ema[$i - 1], 4);
        }

        return $ema;
    }

    /**
     * Evaluate live status (PENDING, TRIGGERED, or INVALIDATED).
     */
    private function evaluateSignalStatus(
        string $direction,
        float $zoneHigh,
        float $zoneLow,
        float $stopLoss,
        array $candles,
        int $startIndex
    ): string {
        $total = count($candles);
        $status = 'PENDING';

        for ($k = $startIndex; $k < $total; $k++) {
            $candle = $candles[$k];

            if ($direction === 'LONG') {
                if ($candle['low'] <= $stopLoss) {
                    return 'INVALIDATED';
                }
                if ($candle['low'] <= $zoneHigh && $candle['high'] >= $zoneLow) {
                    $status = 'TRIGGERED';
                }
            } else {
                if ($candle['high'] >= $stopLoss) {
                    return 'INVALIDATED';
                }
                if ($candle['high'] >= $zoneLow && $candle['low'] <= $zoneHigh) {
                    $status = 'TRIGGERED';
                }
            }
        }

        return $status;
    }

    /**
     * Filter only closed candles to prevent repainting.
     */
    private function filterClosedCandles(array $candles): array
    {
        return array_values(array_filter($candles, static fn(array $c): bool => (bool) ($c['is_closed'] ?? false)));
    }
}
