<?php
require 'C:/wamp64/www/Trading_bot/config/db.php';
$pdo = getDbConnection();
$count = $pdo->query('SELECT COUNT(*) FROM smc_signals')->fetchColumn();
echo "Records: $count\n";
// Show columns
$cols = $pdo->query("DESCRIBE smc_signals")->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $c) {
    echo $c['Field'] . ' (' . $c['Type'] . ")\n";
}

