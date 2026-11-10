<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../engine/signal_processor.php';

$pdo = getDbConnection(true);
$proc = new SignalProcessor($pdo);

echo "Running isolated scan test...\n";
$t0 = microtime(true);
$res = $proc->runScan(false);
$elapsed = round(microtime(true) - $t0, 2);

echo "Scan finished in {$elapsed}s!\n";
echo "Combos: {$res['combinations_scanned']}\n";
echo "New signals: {$res['new_signals_detected']}\n";
echo "Updated signals: {$res['signals_updated']}\n";
if (!empty($res['errors'])) {
    echo "Errors: " . implode("; ", $res['errors']) . "\n";
}

