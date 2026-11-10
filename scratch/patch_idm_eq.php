<?php
$srcFile = 'C:/wamp64/www/Trading_bot/engine/smc_detector.php';
$raw = file_get_contents($srcFile);
$src = str_replace("\r\n", "\n", $raw);
$orig = $src;

// IDM Bullish (LONG)
$oldIdmLong = "                            if (\$drPos <= 0.50) {\n                                \$stopLoss = round((float) \$c['low'] * (1 - \$this->bufferPct), 4);\n                                \$risk = \$entryPrice - \$stopLoss;\n\n                                if (\$risk > 0) {\n                                    \$tp1 = round(\$entryPrice + (\$risk * 2.0), 4);\n                                    \$tp2 = round(\$entryPrice + (\$risk * 3.0), 4);";
$newIdmLong = "                            if (\$drPos <= 0.50) {\n                                \$currentAtr = \$atr14[\$i] ?? (\$atr14[count(\$atr14) - 1] ?? (\$entryPrice * 0.01));\n                                \$tradeParams = \$this->calculateTradeParams('LONG', \$currLow, \$entryPrice, (float)\$c['low'], \$currentAtr);\n                                \$stopLoss = \$tradeParams['sl'];\n                                \$risk = \$tradeParams['risk'];\n                                \$tp1 = \$tradeParams['tp1'];\n                                \$tp2 = \$tradeParams['tp2'];\n\n                                if (\$risk > 0) {";

if (strpos($src, $oldIdmLong) !== false) {
    $src = str_replace($oldIdmLong, $newIdmLong, $src);
    echo "✅ Patched IDM Bullish LONG\n";
} else {
    echo "⚠️ IDM Bullish LONG pattern not found\n";
}

// IDM Bearish (SHORT)
$oldIdmShort = "                            if (\$drPos >= 0.50) {\n                                \$stopLoss = round((float) \$c['high'] * (1 + \$this->bufferPct), 4);\n                                \$risk = \$stopLoss - \$entryPrice;\n\n                                if (\$risk > 0) {\n                                    \$tp1 = round(\$entryPrice - (\$risk * 2.0), 4);\n                                    \$tp2 = round(\$entryPrice - (\$risk * 3.0), 4);";
$newIdmShort = "                            if (\$drPos >= 0.50) {\n                                \$currentAtr = \$atr14[\$i] ?? (\$atr14[count(\$atr14) - 1] ?? (\$currHigh * 0.01));\n                                \$tradeParams = \$this->calculateTradeParams('SHORT', \$entryPrice, \$currHigh, (float)\$c['high'], \$currentAtr);\n                                \$stopLoss = \$tradeParams['sl'];\n                                \$risk = \$tradeParams['risk'];\n                                \$tp1 = \$tradeParams['tp1'];\n                                \$tp2 = \$tradeParams['tp2'];\n\n                                if (\$risk > 0) {";

if (strpos($src, $oldIdmShort) !== false) {
    $src = str_replace($oldIdmShort, $newIdmShort, $src);
    echo "✅ Patched IDM Bearish SHORT\n";
} else {
    echo "⚠️ IDM Bearish SHORT pattern not found\n";
}

// EQL Sweep (LONG)
$oldEql = "                            if (\$drPos <= 0.50) {\n                                \$stopLoss = round((float) \$c['low'] * (1 - \$this->bufferPct), 4);\n                                \$risk = \$entryPrice - \$stopLoss;\n\n                                if (\$risk > 0) {\n                                    \$tp1 = round(\$entryPrice + (\$risk * 2.0), 4);\n                                    \$tp2 = round(\$entryPrice + (\$risk * 3.0), 4);";
// Since oldIdmLong is identical to oldEql, let's replace by context
$oldEqlContext = "\$eqlLevel = min(\$p1, \$p2);\n                        // Candle sweeps below EQL and closes back above\n                        if ((float) \$c['low'] < \$eqlLevel && (float) \$c['close'] > \$eqlLevel) {\n                            \$entryPrice = (float) \$c['close'];\n                            \$drPos = \$this->getDealingRangePosition(\$entryPrice, \$dealingRange);\n\n                            if (\$drPos <= 0.50) {\n                                \$stopLoss = round((float) \$c['low'] * (1 - \$this->bufferPct), 4);\n                                \$risk = \$entryPrice - \$stopLoss;\n\n                                if (\$risk > 0) {\n                                    \$tp1 = round(\$entryPrice + (\$risk * 2.0), 4);\n                                    \$tp2 = round(\$entryPrice + (\$risk * 3.0), 4);";
$newEqlContext = "\$eqlLevel = min(\$p1, \$p2);\n                        // Candle sweeps below EQL and closes back above\n                        if ((float) \$c['low'] < \$eqlLevel && (float) \$c['close'] > \$eqlLevel) {\n                            \$entryPrice = (float) \$c['close'];\n                            \$drPos = \$this->getDealingRangePosition(\$entryPrice, \$dealingRange);\n\n                            if (\$drPos <= 0.50) {\n                                \$currentAtr = \$atr14[\$i] ?? (\$atr14[count(\$atr14) - 1] ?? (\$entryPrice * 0.01));\n                                \$tradeParams = \$this->calculateTradeParams('LONG', \$eqlLevel, \$entryPrice, (float)\$c['low'], \$currentAtr);\n                                \$stopLoss = \$tradeParams['sl'];\n                                \$risk = \$tradeParams['risk'];\n                                \$tp1 = \$tradeParams['tp1'];\n                                \$tp2 = \$tradeParams['tp2'];\n\n                                if (\$risk > 0) {";

if (strpos($src, $oldEqlContext) !== false) {
    $src = str_replace($oldEqlContext, $newEqlContext, $src);
    echo "✅ Patched EQL Sweep LONG\n";
} else {
    echo "⚠️ EQL Sweep LONG pattern not found\n";
}

// EQH Sweep (SHORT)
$oldEqhContext = "\$eqhLevel = max(\$p1, \$p2);\n                        if ((float) \$c['high'] > \$eqhLevel && (float) \$c['close'] < \$eqhLevel) {\n                            \$entryPrice = (float) \$c['close'];\n                            \$drPos = \$this->getDealingRangePosition(\$entryPrice, \$dealingRange);\n\n                            if (\$drPos >= 0.50) {\n                                \$stopLoss = round((float) \$c['high'] * (1 + \$this->bufferPct), 4);\n                                \$risk = \$stopLoss - \$entryPrice;\n\n                                if (\$risk > 0) {\n                                    \$tp1 = round(\$entryPrice - (\$risk * 2.0), 4);\n                                    \$tp2 = round(\$entryPrice - (\$risk * 3.0), 4);";
$newEqhContext = "\$eqhLevel = max(\$p1, \$p2);\n                        if ((float) \$c['high'] > \$eqhLevel && (float) \$c['close'] < \$eqhLevel) {\n                            \$entryPrice = (float) \$c['close'];\n                            \$drPos = \$this->getDealingRangePosition(\$entryPrice, \$dealingRange);\n\n                            if (\$drPos >= 0.50) {\n                                \$currentAtr = \$atr14[\$i] ?? (\$atr14[count(\$atr14) - 1] ?? (\$eqhLevel * 0.01));\n                                \$tradeParams = \$this->calculateTradeParams('SHORT', \$entryPrice, \$eqhLevel, (float)\$c['high'], \$currentAtr);\n                                \$stopLoss = \$tradeParams['sl'];\n                                \$risk = \$tradeParams['risk'];\n                                \$tp1 = \$tradeParams['tp1'];\n                                \$tp2 = \$tradeParams['tp2'];\n\n                                if (\$risk > 0) {";

if (strpos($src, $oldEqhContext) !== false) {
    $src = str_replace($oldEqhContext, $newEqhContext, $src);
    echo "✅ Patched EQH Sweep SHORT\n";
} else {
    echo "⚠️ EQH Sweep SHORT pattern not found\n";
}

if ($src !== $orig) {
    $srcCrlf = str_replace("\n", "\r\n", $src);
    file_put_contents($srcFile, $srcCrlf);
    echo "✅ Successfully written smc_detector.php (" . strlen($srcCrlf) . " bytes)\n";
}

