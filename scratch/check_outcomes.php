<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$st = $pdo->query('SELECT status, outcome, COUNT(*) as cnt FROM smc_signals GROUP BY status, outcome')->fetchAll(PDO::FETCH_ASSOC);
foreach ($st as $r) {
    echo sprintf("Status: %-15s | Outcome: %-15s | Count: %d\n", $r['status'] ?? 'NULL', $r['outcome'] ?? 'NULL', $r['cnt']);
}

