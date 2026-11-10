<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();

$stmt = $pdo->query("SELECT id, symbol, direction, signal_type, timeframe, ai_confidence_score, created_at, confluences FROM smc_signals WHERE created_at >= '2026-11-08 15:45:00' ORDER BY id DESC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Total signals created since 15:45: " . count($rows) . "\n";
foreach ($rows as $r) {
    echo "#{$r['id']} | {$r['symbol']} | {$r['direction']} | {$r['signal_type']} | {$r['timeframe']} | AI: {$r['ai_confidence_score']}% | {$r['created_at']}\n";
    echo "  Confluences: {$r['confluences']}\n";
}

$total = $pdo->query("SELECT COUNT(*) FROM smc_signals")->fetchColumn();
echo "\nTotal smc_signals count in DB: {$total}\n";

