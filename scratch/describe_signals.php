<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$cols = $pdo->query("DESCRIBE smc_signals")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $col) {
    echo "{$col['Field']} ({$col['Type']})\n";
}

