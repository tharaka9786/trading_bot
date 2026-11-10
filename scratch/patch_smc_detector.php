<?php
/**
 * PATCH SCRIPT: Fix TP/SL Mathematical Bug in smc_detector.php
 * 
 * Root cause: Several detection functions compute TP from $entryPrice (candle close)
 * instead of from the entry zone boundary (entry_zone_high for LONG, entry_zone_low for SHORT).
 * This causes targets to land INSIDE the entry zone.
 * 
 * Fix:
 * 1. Add calculateTradeParams() private helper to SMCDetector class
 * 2. For patterns where entry_zone boundary != entryPrice, use zone boundary as TP base
 * 3. Add ATR-based SL buffer and minimum 0.8% risk floor
 * 4. Fix trade_evaluator.php to guard against legacy malformed signals
 */

$srcFile = 'C:/wamp64/www/Trading_bot/engine/smc_detector.php';
$bakFile = 'C:/wamp64/www/Trading_bot/engine/smc_detector.php.bak_tp_fix_' . date('Ymd_His');

// Read source
$raw = file_get_contents($srcFile);
if ($raw === false) {
    die("ERROR: Cannot read $srcFile\n");
}
echo "Read " . strlen($raw) . " bytes from smc_detector.php\n";

// Normalize line endings to LF for reliable str_replace
$src = str_replace("\r\n", "\n", $raw);
$origSrc = $src;

// =========================================================================
// STEP 1: Insert calculateTradeParams() helper method into the class
// Insert after calculatePositionSizing() method (after line ~350)
// =========================================================================

// We'll insert after the closing brace of calculatePositionSizing
$helperMethod = <<<'PHP'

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

PHP;

// Insert after calculatePositionSizing closing brace (find the return array + closing bracket pattern)
$insertAfter = "        return [\n            'risk_usd'       => \$riskUsd,\n            'pos_size_qty'   => \$posSizeQty,\n            'pos_margin_usd' => \$posMarginUsd,\n        ];\n    }";

if (strpos($src, $insertAfter) === false) {
    die("ERROR: Could not find calculatePositionSizing return block. Source may have changed.\n");
}

$src = str_replace($insertAfter, $insertAfter . "\n" . $helperMethod, $src);
echo "✅ Inserted calculateTradeParams() helper method\n";

// =========================================================================
// STEP 2: Fix BREAKER_BULLISH (LONG) - Lines ~614-620
// entry_zone_high = $obHigh, entry_zone_low = $obLow
// But TP uses $entryPrice (close inside zone) → BUG
// =========================================================================

$oldBreakLong = <<<'PHP'
                            // Hard rule: Long only in Discount
                            if ($drPos <= 0.50) {
                                $stopLoss = round($obLow * (1 - $this->bufferPct), 4);
                                $risk = $entryPrice - $stopLoss;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice + ($risk * 3.0), 4);
PHP;

$newBreakLong = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldBreakLong);
if ($count !== 1) {
    echo "⚠️  BREAKER_BULLISH LONG pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldBreakLong, $newBreakLong, $src);
    echo "✅ Fixed BREAKER_BULLISH LONG TP calculation\n";
}

// =========================================================================
// STEP 3: Fix BREAKER_BEARISH (SHORT) - Lines ~706-712
// entry_zone_high = $obHigh, entry_zone_low = $obLow
// =========================================================================

$oldBreakShort = <<<'PHP'
                            // Hard rule: Short only in Premium
                            if ($drPos >= 0.50) {
                                $stopLoss = round($obHigh * (1 + $this->bufferPct), 4);
                                $risk = $stopLoss - $entryPrice;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice - ($risk * 3.0), 4);
PHP;

$newBreakShort = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldBreakShort);
if ($count !== 1) {
    echo "⚠️  BREAKER_BEARISH SHORT pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldBreakShort, $newBreakShort, $src);
    echo "✅ Fixed BREAKER_BEARISH SHORT TP calculation\n";
}

// =========================================================================
// STEP 4: Fix IFVG_BULLISH (Inversion FVG LONG) - Lines ~2142-2148
// entry_zone_high = $fvgTop, entry_zone_low = $fvgBottom
// But TP uses $entryPrice (close which could be inside [fvgBottom, fvgTop])
// =========================================================================

$oldIfvgLong = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $stopLoss = round($fvgBottom * (1 - $this->bufferPct), 4);
                                $risk = $entryPrice - $stopLoss;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                    $status = $this->evaluateSignalStatus('LONG', $fvgTop, $fvgBottom, $stopLoss, $candles, $i + 1);
PHP;

$newIfvgLong = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldIfvgLong);
if ($count !== 1) {
    echo "⚠️  IFVG_BULLISH LONG pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldIfvgLong, $newIfvgLong, $src);
    echo "✅ Fixed IFVG_BULLISH LONG TP calculation\n";
}

// =========================================================================
// STEP 5: Fix IFVG_BEARISH (Inversion FVG SHORT) - Lines ~2207-2213
// entry_zone_high = $bFvgTop, entry_zone_low = $bFvgBottom
// =========================================================================

$oldIfvgShort = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $stopLoss = round($bFvgTop * (1 + $this->bufferPct), 4);
                                $risk = $stopLoss - $entryPrice;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                    $status = $this->evaluateSignalStatus('SHORT', $bFvgTop, $bFvgBottom, $stopLoss, $candles, $i + 1);
PHP;

$newIfvgShort = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldIfvgShort);
if ($count !== 1) {
    echo "⚠️  IFVG_BEARISH SHORT pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldIfvgShort, $newIfvgShort, $src);
    echo "✅ Fixed IFVG_BEARISH SHORT TP calculation\n";
}

// =========================================================================
// STEP 6: Fix BPR_BULLISH LONG - Lines ~2309-2315
// entry_zone_high = $overlapHigh, entry_zone_low = $overlapLow
// =========================================================================

$oldBprLong = <<<'PHP'
                                    if ($drPos <= 0.50) {
                                        $stopLoss = round($overlapLow * (1 - $this->bufferPct), 4);
                                        $risk = $entryPrice - $stopLoss;

                                        if ($risk > 0) {
                                            $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                            $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                            $status = $this->evaluateSignalStatus('LONG', $overlapHigh, $overlapLow, $stopLoss, $candles, $i + 1);
PHP;

$newBprLong = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldBprLong);
if ($count !== 1) {
    echo "⚠️  BPR_BULLISH LONG pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldBprLong, $newBprLong, $src);
    echo "✅ Fixed BPR_BULLISH LONG TP calculation\n";
}

// =========================================================================
// STEP 7: Fix BPR_BEARISH SHORT - Lines ~2375-2381
// entry_zone_high = $overlapHigh, entry_zone_low = $overlapLow
// =========================================================================

$oldBprShort = <<<'PHP'
                                    if ($drPos >= 0.50) {
                                        $stopLoss = round($overlapHigh * (1 + $this->bufferPct), 4);
                                        $risk = $stopLoss - $entryPrice;

                                        if ($risk > 0) {
                                            $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                            $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                            $status = $this->evaluateSignalStatus('SHORT', $overlapHigh, $overlapLow, $stopLoss, $candles, $i + 1);
PHP;

$newBprShort = <<<'PHP'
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
PHP;

$count = substr_count($src, $oldBprShort);
if ($count !== 1) {
    echo "⚠️  BPR_BEARISH SHORT pattern found $count times (expected 1). Skipping.\n";
} else {
    $src = str_replace($oldBprShort, $newBprShort, $src);
    echo "✅ Fixed BPR_BEARISH SHORT TP calculation\n";
}

// =========================================================================
// STEP 8: Fix remaining patterns in Volume Imbalances, Mitigation, Rejection, Propulsion blocks
// Search for remaining $entryPrice-based TP patterns that emit entry_zone_high != $entryPrice
// =========================================================================

// Scan for any remaining occurrences of old pattern where tp1 uses $entryPrice as base
// but entry_zone_high is different (this would be a bigger audit)
// For now, let's check if there are remaining patterns we missed

$remainingOldLong = '$tp1 = round($entryPrice + ($risk * 2.0), 4);';
$remainingOldShort = '$tp1 = round($entryPrice - ($risk * 2.0), 4);';
$countL = substr_count($src, $remainingOldLong);
$countS = substr_count($src, $remainingOldShort);
echo "\nRemaining old LONG TP pattern occurrences: $countL\n";
echo "Remaining old SHORT TP pattern occurrences: $countS\n";

if ($countL > 0 || $countS > 0) {
    // Find line numbers for these
    $lines = explode("\n", $src);
    foreach ($lines as $lineNo => $line) {
        if (strpos($line, '$tp1 = round($entryPrice + ($risk * 2.0), 4)') !== false ||
            strpos($line, '$tp1 = round($entryPrice - ($risk * 2.0), 4)') !== false) {
            echo "  → Line " . ($lineNo + 1) . ": " . trim($line) . "\n";
        }
    }
}

// =========================================================================
// Check if anything changed
// =========================================================================

if ($src === $origSrc) {
    die("\nERROR: No changes were made. All patterns may have already been fixed or patterns didn't match.\n");
}

echo "\n--- Writing backup and patched file ---\n";

// Convert back to CRLF for Windows consistency
$srcCrlf = str_replace("\n", "\r\n", $src);

// Write backup
file_put_contents($bakFile, $raw);
echo "✅ Backup written: $bakFile\n";

// Write patched file
file_put_contents($srcFile, $srcCrlf);
echo "✅ Patched file written: $srcFile (" . strlen($srcCrlf) . " bytes)\n";

echo "\nDone! Run: php -l engine/smc_detector.php\n";

