<?php
/**
 * PATCH: trade_evaluator.php - Add guards for malformed TP signals
 */

$srcFile = 'C:/wamp64/www/Trading_bot/engine/trade_evaluator.php';
$bakFile = 'C:/wamp64/www/Trading_bot/engine/trade_evaluator.php.bak_tp_fix_' . date('Ymd_His');

$raw = file_get_contents($srcFile);
if ($raw === false) die("ERROR: Cannot read $srcFile\n");
echo "Read " . strlen($raw) . " bytes\n";

$src = str_replace("\r\n", "\n", $raw);
$origSrc = $src;

// FIX 1: Guard TRIGGERED LONG TP evaluation
$oldLongTp = "                if (\$dir === 'LONG') {\n                    // Check TP2 (Target 2 Hit = +3.0R)\n                    if (\$tp2 !== null && \$tp2 > 0 && \$currentPrice >= \$tp2) {";
$newLongTp = "                if (\$dir === 'LONG') {\n                    // Guard: Skip TP evaluation for legacy malformed signals where TP is inside entry zone\n                    if (\$tp1 <= \$entryHigh) {\n                        \$updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => \$nowStr, ':id' => \$id]);\n                        \$summary['invalidated']++;\n                        \$summary['events'][] = ['type' => 'INVALIDATED', 'id' => \$id, 'symbol' => \$symbol, 'details' => \"Malformed LONG: tp1={\$tp1} <= entryHigh={\$entryHigh}\"];\n                        continue;\n                    }\n                    // Check TP2 (Target 2 Hit = +3.0R)\n                    if (\$tp2 !== null && \$tp2 > 0 && \$currentPrice >= \$tp2) {";

$count = substr_count($src, $oldLongTp);
echo "LONG TP guard pattern matches: $count\n";
if ($count === 1) {
    $src = str_replace($oldLongTp, $newLongTp, $src);
    echo "✅ Added malformed LONG guard in TRIGGERED state\n";
}

// FIX 2: Guard TRIGGERED SHORT TP evaluation
$oldShortTp = "                } else {\n                    // SHORT trade evaluation\n                    if (\$tp2 !== null && \$tp2 > 0 && \$currentPrice <= \$tp2) {";
$newShortTp = "                } else {\n                    // SHORT trade evaluation\n                    // Guard: Skip TP evaluation for legacy malformed signals where TP is inside entry zone\n                    if (\$tp1 >= \$entryLow) {\n                        \$updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => \$nowStr, ':id' => \$id]);\n                        \$summary['invalidated']++;\n                        \$summary['events'][] = ['type' => 'INVALIDATED', 'id' => \$id, 'symbol' => \$symbol, 'details' => \"Malformed SHORT: tp1={\$tp1} >= entryLow={\$entryLow}\"];\n                        continue;\n                    }\n                    if (\$tp2 !== null && \$tp2 > 0 && \$currentPrice <= \$tp2) {";

$count = substr_count($src, $oldShortTp);
echo "SHORT TP guard pattern matches: $count\n";
if ($count === 1) {
    $src = str_replace($oldShortTp, $newShortTp, $src);
    echo "✅ Added malformed SHORT guard in TRIGGERED state\n";
}

// FIX 3: Guard PENDING state - add malformed check
$oldPending = "            if (\$status === 'PENDING') {\n                \$summary['pending']++;\n\n                if (\$dir === 'LONG') {\n                    // Check invalidation: price breached SL before entering zone\n                    if (\$currentPrice <= \$sl) {";
$newPending = "            if (\$status === 'PENDING') {\n                \$summary['pending']++;\n\n                // Pre-invalidate malformed signals (legacy TP inside zone bug)\n                if (\$dir === 'LONG' && \$tp1 <= \$entryHigh) {\n                    \$updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => \$nowStr, ':id' => \$id]);\n                    \$summary['invalidated']++;\n                    \$summary['events'][] = ['type' => 'INVALIDATED', 'id' => \$id, 'symbol' => \$symbol, 'details' => \"Malformed LONG PENDING: tp1={\$tp1} <= entryHigh={\$entryHigh}\"];\n                    continue;\n                }\n                if (\$dir === 'SHORT' && \$tp1 >= \$entryLow) {\n                    \$updateStmt->execute([':status' => 'INVALIDATED', ':outcome' => 'NONE', ':exit_price' => null, ':pnl_r' => 0.00, ':triggered_at' => null, ':closed_at' => \$nowStr, ':id' => \$id]);\n                    \$summary['invalidated']++;\n                    \$summary['events'][] = ['type' => 'INVALIDATED', 'id' => \$id, 'symbol' => \$symbol, 'details' => \"Malformed SHORT PENDING: tp1={\$tp1} >= entryLow={\$entryLow}\"];\n                    continue;\n                }\n\n                if (\$dir === 'LONG') {\n                    // Check invalidation: price breached SL before entering zone\n                    if (\$currentPrice <= \$sl) {";

$count = substr_count($src, $oldPending);
echo "PENDING guard pattern matches: $count\n";
if ($count === 1) {
    $src = str_replace($oldPending, $newPending, $src);
    echo "✅ Added malformed guard in PENDING state\n";
}

if ($src === $origSrc) {
    die("ERROR: No changes made - patterns didn't match.\n");
}

$srcCrlf = str_replace("\n", "\r\n", $src);
file_put_contents($bakFile, $raw);
echo "✅ Backup: $bakFile\n";
file_put_contents($srcFile, $srcCrlf);
echo "✅ Patched: " . strlen($srcCrlf) . " bytes\n";

