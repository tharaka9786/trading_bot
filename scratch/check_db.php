<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$c = $pdo->query('SELECT COUNT(*) FROM smc_signals')->fetchColumn();
echo "Current smc_signals count: {$c}\n";
