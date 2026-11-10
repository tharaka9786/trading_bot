<?php
/**
 * Patch remaining patterns in smc_detector.php to systematically use calculateTradeParams()
 * 1. detectLiquiditySweeps (SSL & BSL)
 * 2. detectFVGs (Bullish & Bearish)
 * 3. detectOrderBlocks (Bullish & Bearish)
 * 4. detectMarketStructure (BOS/CHOCH Long & Short)
 * 5. detectInducements (Bullish & Bearish)
 * 6. detectEqualHighsLowsSweeps (EQL & EQH)
 */

$srcFile = 'C:/wamp64/www/Trading_bot/engine/smc_detector.php';
$raw = file_get_contents($srcFile);
if ($raw === false) die("Cannot read file\n");

$src = str_replace("\r\n", "\n", $raw);
$origSrc = $src;

// 1. detectFVGs Bullish FVG (LONG)
$oldFvgLong = <<<'PHP'
                $invalidationLow = min((float) $c1['low'], (float) $c2['low']);
                $stopLoss = round($invalidationLow * (1 - $this->bufferPct), 4);
                $risk = $entryZoneHigh - $stopLoss;

                if ($risk > 0) {
                    $tp1 = round($entryZoneHigh + ($risk * 2.0), 4);
                    $tp2 = round($entryZoneHigh + ($risk * 3.0), 4);
PHP;
$newFvgLong = <<<'PHP'
                $invalidationLow = min((float) $c1['low'], (float) $c2['low']);
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, $invalidationLow, $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {
PHP;
if (substr_count($src, $oldFvgLong) === 1) {
    $src = str_replace($oldFvgLong, $newFvgLong, $src);
    echo "✅ Patched detectFVGs (Bullish FVG LONG)\n";
} else {
    echo "⚠️ detectFVGs LONG pattern not found\n";
}

// 2. detectFVGs Bearish FVG (SHORT)
$oldFvgShort = <<<'PHP'
                $invalidationHigh = max((float) $c1['high'], (float) $c2['high']);
                $stopLoss = round($invalidationHigh * (1 + $this->bufferPct), 4);
                $risk = $stopLoss - $entryZoneLow;

                if ($risk > 0) {
                    $tp1 = round($entryZoneLow - ($risk * 2.0), 4);
                    $tp2 = round($entryZoneLow - ($risk * 3.0), 4);
PHP;
$newFvgShort = <<<'PHP'
                $invalidationHigh = max((float) $c1['high'], (float) $c2['high']);
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, $invalidationHigh, $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {
PHP;
if (substr_count($src, $oldFvgShort) === 1) {
    $src = str_replace($oldFvgShort, $newFvgShort, $src);
    echo "✅ Patched detectFVGs (Bearish FVG SHORT)\n";
} else {
    echo "⚠️ detectFVGs SHORT pattern not found\n";
}

// 3. detectOrderBlocks Bullish OB (LONG)
$oldObLong = <<<'PHP'
                $stopLoss = round($obCandle['low'] * (1 - $this->bufferPct), 4);
                $risk = $entryZoneHigh - $stopLoss;

                if ($risk > 0) {
                    $tp1 = round($entryZoneHigh + ($risk * 2.0), 4);
                    $tp2 = round($entryZoneHigh + ($risk * 3.0), 4);
PHP;
$newObLong = <<<'PHP'
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, (float)$obCandle['low'], $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {
PHP;
if (substr_count($src, $oldObLong) === 1) {
    $src = str_replace($oldObLong, $newObLong, $src);
    echo "✅ Patched detectOrderBlocks (Bullish OB LONG)\n";
} else {
    echo "⚠️ detectOrderBlocks LONG pattern not found\n";
}

// 4. detectOrderBlocks Bearish OB (SHORT)
$oldObShort = <<<'PHP'
                $stopLoss = round($obCandle['high'] * (1 + $this->bufferPct), 4);
                $risk = $stopLoss - $entryZoneLow;

                if ($risk > 0) {
                    $tp1 = round($entryZoneLow - ($risk * 2.0), 4);
                    $tp2 = round($entryZoneLow - ($risk * 3.0), 4);
PHP;
$newObShort = <<<'PHP'
                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, (float)$obCandle['high'], $currentAtr);
                $stopLoss = $tradeParams['sl'];
                $risk = $tradeParams['risk'];
                $tp1 = $tradeParams['tp1'];
                $tp2 = $tradeParams['tp2'];

                if ($risk > 0) {
PHP;
if (substr_count($src, $oldObShort) === 1) {
    $src = str_replace($oldObShort, $newObShort, $src);
    echo "✅ Patched detectOrderBlocks (Bearish OB SHORT)\n";
} else {
    echo "⚠️ detectOrderBlocks SHORT pattern not found\n";
}

// 5. detectMarketStructure Bullish Breakout (BOS / CHOCH LONG)
$oldMsLong = <<<'PHP'
                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_LONG';
                    $stopLoss = round($lastSwingLow['price'] * (1 - $this->bufferPct), 4);
                    $risk = $entryZoneHigh - $stopLoss;

                    if ($risk > 0) {
                        $tp1 = round($entryZoneHigh + ($risk * 2.0), 4);
                        $tp2 = round($entryZoneHigh + ($risk * 3.0), 4);
PHP;
$newMsLong = <<<'PHP'
                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_LONG';
                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                    $tradeParams = $this->calculateTradeParams('LONG', $entryZoneLow, $entryZoneHigh, (float)$lastSwingLow['price'], $currentAtr);
                    $stopLoss = $tradeParams['sl'];
                    $risk = $tradeParams['risk'];
                    $tp1 = $tradeParams['tp1'];
                    $tp2 = $tradeParams['tp2'];

                    if ($risk > 0) {
PHP;
if (substr_count($src, $oldMsLong) === 1) {
    $src = str_replace($oldMsLong, $newMsLong, $src);
    echo "✅ Patched detectMarketStructure (BOS/CHOCH LONG)\n";
} else {
    echo "⚠️ detectMarketStructure LONG pattern not found\n";
}

// 6. detectMarketStructure Bearish Breakout (BOS / CHOCH SHORT)
$oldMsShort = <<<'PHP'
                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_SHORT';
                    $stopLoss = round($lastSwingHigh['price'] * (1 + $this->bufferPct), 4);
                    $risk = $stopLoss - $entryZoneLow;

                    if ($risk > 0) {
                        $tp1 = round($entryZoneLow - ($risk * 2.0), 4);
                        $tp2 = round($entryZoneLow - ($risk * 3.0), 4);
PHP;
$newMsShort = <<<'PHP'
                    $signalType = $isReversal ? 'CHOCH_REVERSAL' : 'BOS_SHORT';
                    $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryZoneHigh * 0.01));
                    $tradeParams = $this->calculateTradeParams('SHORT', $entryZoneLow, $entryZoneHigh, (float)$lastSwingHigh['price'], $currentAtr);
                    $stopLoss = $tradeParams['sl'];
                    $risk = $tradeParams['risk'];
                    $tp1 = $tradeParams['tp1'];
                    $tp2 = $tradeParams['tp2'];

                    if ($risk > 0) {
PHP;
if (substr_count($src, $oldMsShort) === 1) {
    $src = str_replace($oldMsShort, $newMsShort, $src);
    echo "✅ Patched detectMarketStructure (BOS/CHOCH SHORT)\n";
} else {
    echo "⚠️ detectMarketStructure SHORT pattern not found\n";
}

// 7. detectLiquiditySweeps SSL Sweep (Turtle Soup LONG)
$oldSweepLong = <<<'PHP'
                    if ($drPos <= 0.50) {
                        $stopLoss = round($cLow * (1 - $this->bufferPct), 4);
                        $risk = $entryPrice - $stopLoss;

                        if ($risk > 0) {
                            $tp1 = round($entryPrice + ($risk * 2.0), 4);
                            $tp2 = round($entryPrice + ($risk * 3.0), 4);
PHP;
$newSweepLong = <<<'PHP'
                    if ($drPos <= 0.50) {
                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                        $tradeParams = $this->calculateTradeParams('LONG', $swLowPrice, $entryPrice, $cLow, $currentAtr);
                        $stopLoss = $tradeParams['sl'];
                        $risk = $tradeParams['risk'];
                        $tp1 = $tradeParams['tp1'];
                        $tp2 = $tradeParams['tp2'];

                        if ($risk > 0) {
PHP;
if (substr_count($src, $oldSweepLong) === 1) {
    $src = str_replace($oldSweepLong, $newSweepLong, $src);
    echo "✅ Patched detectLiquiditySweeps (SSL Sweep LONG)\n";
} else {
    echo "⚠️ detectLiquiditySweeps LONG pattern not found\n";
}

// 8. detectLiquiditySweeps BSL Sweep (Turtle Soup SHORT)
$oldSweepShort = <<<'PHP'
                    if ($drPos >= 0.50) {
                        $stopLoss = round($cHigh * (1 + $this->bufferPct), 4);
                        $risk = $stopLoss - $entryPrice;

                        if ($risk > 0) {
                            $tp1 = round($entryPrice - ($risk * 2.0), 4);
                            $tp2 = round($entryPrice - ($risk * 3.0), 4);
PHP;
$newSweepShort = <<<'PHP'
                    if ($drPos >= 0.50) {
                        $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($swHighPrice * 0.01));
                        $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $swHighPrice, $cHigh, $currentAtr);
                        $stopLoss = $tradeParams['sl'];
                        $risk = $tradeParams['risk'];
                        $tp1 = $tradeParams['tp1'];
                        $tp2 = $tradeParams['tp2'];

                        if ($risk > 0) {
PHP;
if (substr_count($src, $oldSweepShort) === 1) {
    $src = str_replace($oldSweepShort, $newSweepShort, $src);
    echo "✅ Patched detectLiquiditySweeps (BSL Sweep SHORT)\n";
} else {
    echo "⚠️ detectLiquiditySweeps SHORT pattern not found\n";
}

// 9. detectInducements Bullish IDM (LONG)
$oldIdmLong = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $stopLoss = round((float) $c['low'] * (1 - $this->bufferPct), 4);
                                $risk = $entryPrice - $stopLoss;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice + ($risk * 3.0), 4);
PHP;
$newIdmLong = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $currLow, $entryPrice, (float)$c['low'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
PHP;
if (substr_count($src, $oldIdmLong) === 1) {
    $src = str_replace($oldIdmLong, $newIdmLong, $src);
    echo "✅ Patched detectInducements (Bullish IDM LONG)\n";
} else {
    echo "⚠️ detectInducements LONG pattern not found\n";
}

// 10. detectInducements Bearish IDM (SHORT)
$oldIdmShort = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $stopLoss = round((float) $c['high'] * (1 + $this->bufferPct), 4);
                                $risk = $stopLoss - $entryPrice;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice - ($risk * 3.0), 4);
PHP;
$newIdmShort = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($currHigh * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $currHigh, (float)$c['high'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
PHP;
if (substr_count($src, $oldIdmShort) === 1) {
    $src = str_replace($oldIdmShort, $newIdmShort, $src);
    echo "✅ Patched detectInducements (Bearish IDM SHORT)\n";
} else {
    echo "⚠️ detectInducements SHORT pattern not found\n";
}

// 11. detectEqualHighsLowsSweeps EQL (LONG)
$oldEqlLong = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $stopLoss = round((float) $c['low'] * (1 - $this->bufferPct), 4);
                                $risk = $entryPrice - $stopLoss;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice + ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice + ($risk * 3.0), 4);
PHP;
$newEqlLong = <<<'PHP'
                            if ($drPos <= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($entryPrice * 0.01));
                                $tradeParams = $this->calculateTradeParams('LONG', $eqlLevel, $entryPrice, (float)$c['low'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
PHP;
if (substr_count($src, $oldEqlLong) === 1) {
    $src = str_replace($oldEqlLong, $newEqlLong, $src);
    echo "✅ Patched detectEqualHighsLowsSweeps (EQL LONG)\n";
} else {
    echo "⚠️ detectEqualHighsLowsSweeps EQL pattern not found\n";
}

// 12. detectEqualHighsLowsSweeps EQH (SHORT)
$oldEqhShort = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $stopLoss = round((float) $c['high'] * (1 + $this->bufferPct), 4);
                                $risk = $stopLoss - $entryPrice;

                                if ($risk > 0) {
                                    $tp1 = round($entryPrice - ($risk * 2.0), 4);
                                    $tp2 = round($entryPrice - ($risk * 3.0), 4);
PHP;
$newEqhShort = <<<'PHP'
                            if ($drPos >= 0.50) {
                                $currentAtr = $atr14[$i] ?? ($atr14[count($atr14) - 1] ?? ($eqhLevel * 0.01));
                                $tradeParams = $this->calculateTradeParams('SHORT', $entryPrice, $eqhLevel, (float)$c['high'], $currentAtr);
                                $stopLoss = $tradeParams['sl'];
                                $risk = $tradeParams['risk'];
                                $tp1 = $tradeParams['tp1'];
                                $tp2 = $tradeParams['tp2'];

                                if ($risk > 0) {
PHP;
if (substr_count($src, $oldEqhShort) === 1) {
    $src = str_replace($oldEqhShort, $newEqhShort, $src);
    echo "✅ Patched detectEqualHighsLowsSweeps (EQH SHORT)\n";
} else {
    echo "⚠️ detectEqualHighsLowsSweeps EQH pattern not found\n";
}

if ($src === $origSrc) {
    die("No changes made.\n");
}

$srcCrlf = str_replace("\n", "\r\n", $src);
file_put_contents($srcFile, $srcCrlf);
echo "✅ Written updated smc_detector.php (" . strlen($srcCrlf) . " bytes)\n";

