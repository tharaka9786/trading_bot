<?php
/**
 * PATCH SCRIPT 2: Fix remaining TP/SL bugs in smc_detector.php
 * Volume Imbalances, Mitigation Blocks, Rejection Blocks, Propulsion Blocks
 */

$srcFile = 'C:/wamp64/www/Trading_bot/engine/smc_detector.php';
$raw = file_get_contents($srcFile);
if ($raw === false) die("ERROR: Cannot read $srcFile\n");
echo "Read " . strlen($raw) . " bytes\n";

$src = str_replace("\r\n", "\n", $raw);
$origSrc = $src;

// =========================================================================
// FIX 1: VI_BULLISH LONG (Volume Imbalance)
// entry_zone_high = $viHigh, but TP from $entryPrice (close inside zone)
// =========================================================================
$old = <<<'PHP'
                        $stopLoss = round($viLow * (1 - $this->bufferPct), 4);
                            $risk = $entryPrice - $stopLoss;

                            if ($risk > 0) {
                                $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                $status = $this->evaluateSignalStatus('LONG', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
PHP;

$new = <<<'PHP'
                        // FIX: Use entry_zone_high ($viHigh) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($viHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $viLow, $viHigh, $viLow, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('LONG', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  VI_BULLISH LONG: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed VI_BULLISH LONG\n";
}

// =========================================================================
// FIX 2: VI_BEARISH SHORT (Volume Imbalance)
// entry_zone_low = $viLow, but TP from $entryPrice
// =========================================================================
$old = <<<'PHP'
                            $stopLoss = round($viHigh * (1 + $this->bufferPct), 4);
                            $risk = $stopLoss - $entryPrice;

                            if ($risk > 0) {
                                $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                $status = $this->evaluateSignalStatus('SHORT', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
PHP;

$new = <<<'PHP'
                            // FIX: Use entry_zone_low ($viLow) as TP base
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($viHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $viLow, $viHigh, $viHigh, $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                            if ($risk > 0) {
                                $status = $this->evaluateSignalStatus('SHORT', $viHigh, $viLow, $stopLoss, $candles, $i + 1);
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  VI_BEARISH SHORT: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed VI_BEARISH SHORT\n";
}

// =========================================================================
// FIX 3: MITIGATION_BLOCK_BULLISH LONG
// entry_zone_high = $obHigh, entry_zone_low = $obLow
// =========================================================================
$old = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $stopLoss = round($obLow * (1 - $this->bufferPct), 4);
                                $risk = $entryPrice - $stopLoss;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                    $status = $this->evaluateSignalStatus('LONG', $obHigh, $obLow, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'LONG', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  MITIGATION_BLOCK_BULLISH LONG: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed MITIGATION_BLOCK_BULLISH LONG\n";
}

// =========================================================================
// FIX 4: MITIGATION_BLOCK_BEARISH SHORT
// entry_zone_high = $obHigh, entry_zone_low = $obLow
// =========================================================================
$old = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $stopLoss = round($obHigh * (1 + $this->bufferPct), 4);
                                $risk = $stopLoss - $entryPrice;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                    $status = $this->evaluateSignalStatus('SHORT', $obHigh, $obLow, $stopLoss, $candles, $i + 1);
                                    $inOte = $this->checkOteZone($obHigh, $obLow, 'SHORT', $dealingRange);
                                    $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  MITIGATION_BLOCK_BEARISH SHORT: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed MITIGATION_BLOCK_BEARISH SHORT\n";
}

// =========================================================================
// FIX 5: REJECTION_BLOCK_BULLISH LONG
// entry_zone_high = $entryZoneHigh (wick high), entry_zone_low = $entryZoneLow
// =========================================================================
$old = <<<'PHP'
                        if ($drPos <= 0.50) {
                            $stopLoss = round($low * (1 - $this->bufferPct), 4);
                            $risk = $entryPrice - $stopLoss;

                            if ($risk > 0) {
                                $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                $status = $this->evaluateSignalStatus('LONG', $entryZoneHigh, $entryZoneLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'LONG', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  REJECTION_BLOCK_BULLISH LONG: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed REJECTION_BLOCK_BULLISH LONG\n";
}

// =========================================================================
// FIX 6: REJECTION_BLOCK_BEARISH SHORT
// entry_zone_high = $entryZoneHigh (wick high), entry_zone_low = $entryZoneLow
// =========================================================================
$old = <<<'PHP'
                        if ($drPos >= 0.50) {
                            $stopLoss = round($high * (1 + $this->bufferPct), 4);
                            $risk = $stopLoss - $entryPrice;

                            if ($risk > 0) {
                                $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                $status = $this->evaluateSignalStatus('SHORT', $entryZoneHigh, $entryZoneLow, $stopLoss, $candles, $i + 1);
                                $inOte = $this->checkOteZone($entryZoneHigh, $entryZoneLow, 'SHORT', $dealingRange);
                                $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  REJECTION_BLOCK_BEARISH SHORT: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed REJECTION_BLOCK_BEARISH SHORT\n";
}

// =========================================================================
// FIX 7: PROPULSION_BLOCK_BULLISH LONG
// entry_zone_high = $propHigh, entry_zone_low = $propLow
// =========================================================================
$old = <<<'PHP'
                                if ($drPos <= 0.50) {
                                    $stopLoss = round($propLow * (1 - $this->bufferPct), 4);
                                    $risk = $entryPrice - $stopLoss;

                                    if ($risk > 0) {
                                        $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                        $tp2 = round($entryPrice + ($risk * 3.0), 4);
                                        $status = $this->evaluateSignalStatus('LONG', $propHigh, $propLow, $stopLoss, $candles, $i + 1);
                                        $inOte = $this->checkOteZone($propHigh, $propLow, 'LONG', $dealingRange);
                                        $isJudas = $this->checkJudasSwing($candles, $i, 'LONG');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  PROPULSION_BLOCK_BULLISH LONG: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed PROPULSION_BLOCK_BULLISH LONG\n";
}

// =========================================================================
// FIX 8: PROPULSION_BLOCK_BEARISH SHORT
// entry_zone_high = $propHigh, entry_zone_low = $propLow
// =========================================================================
$old = <<<'PHP'
                                if ($drPos >= 0.50) {
                                    $stopLoss = round($propHigh * (1 + $this->bufferPct), 4);
                                    $risk = $stopLoss - $entryPrice;

                                    if ($risk > 0) {
                                        $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                        $tp2 = round($entryPrice - ($risk * 3.0), 4);
                                        $status = $this->evaluateSignalStatus('SHORT', $propHigh, $propLow, $stopLoss, $candles, $i + 1);
                                        $inOte = $this->checkOteZone($propHigh, $propLow, 'SHORT', $dealingRange);
                                        $isJudas = $this->checkJudasSwing($candles, $i, 'SHORT');
PHP;

$new = <<<'PHP'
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
PHP;

$count = substr_count($src, $old);
if ($count !== 1) {
    echo "⚠️  PROPULSION_BLOCK_BEARISH SHORT: found $count times. Skipping.\n";
} else {
    $src = str_replace($old, $new, $src);
    echo "✅ Fixed PROPULSION_BLOCK_BEARISH SHORT\n";
}

// =========================================================================
// Final check for remaining old TP patterns
// =========================================================================
$remainingL = substr_count($src, '$tp1 = round($entryPrice + ($risk * 2.0), 4);');
$remainingS = substr_count($src, '$tp1 = round($entryPrice - ($risk * 2.0), 4);');
echo "\nRemaining old LONG TP patterns: $remainingL\n";
echo "Remaining old SHORT TP patterns: $remainingS\n";

if ($src === $origSrc) {
    die("ERROR: No changes were made. Patterns may not have matched exactly.\n");
}

echo "\n--- Writing patched file ---\n";
$srcCrlf = str_replace("\n", "\r\n", $src);
file_put_contents($srcFile, $srcCrlf);
echo "✅ Patched file written: " . strlen($srcCrlf) . " bytes\n";
echo "\nRun: php -l engine/smc_detector.php\n";

