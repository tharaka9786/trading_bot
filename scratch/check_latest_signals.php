<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$stmt = $pdo->query("SELECT id, symbol, direction, signal_type, timeframe, ai_confidence_score, created_at, confluences FROM smc_signals ORDER BY id DESC LIMIT 10");
while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "#{$r['id']} | {$r['symbol']} | {$r['direction']} | {$r['signal_type']} | {$r['timeframe']} | AI: {$r['ai_confidence_score']}% | {$r['created_at']}\n";
    echo "  Confluences: {$r['confluences']}\n";
}

