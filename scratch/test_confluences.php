<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$r = $pdo->query("SELECT id, symbol, signal_type, confluences, ai_confidence_score FROM smc_signals WHERE confluences IS NOT NULL AND confluences != '' ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
foreach ($r as $row) {
    echo "ID: {$row['id']} | {$row['symbol']} | {$row['signal_type']} | AI: {$row['ai_confidence_score']}\n";
    echo "  Confluences: {$row['confluences']}\n\n";
}

