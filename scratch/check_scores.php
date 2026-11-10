<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();

$total = $pdo->query("SELECT COUNT(*) FROM smc_signals")->fetchColumn();
$over60 = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE ai_confidence_score >= 60.0")->fetchColumn();
$under60 = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE ai_confidence_score < 60.0")->fetchColumn();
$nullScore = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE ai_confidence_score IS NULL")->fetchColumn();
$activeOver60 = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE ai_confidence_score >= 60.0 AND status IN ('PENDING', 'TRIGGERED')")->fetchColumn();
$activeTotal = $pdo->query("SELECT COUNT(*) FROM smc_signals WHERE status IN ('PENDING', 'TRIGGERED')")->fetchColumn();

echo "Total signals in DB: {$total}\n";
echo "Score >= 60%: {$over60}\n";
echo "Score < 60%: {$under60}\n";
echo "Score NULL: {$nullScore}\n";
echo "Active (PENDING/TRIGGERED) Total: {$activeTotal}\n";
echo "Active (PENDING/TRIGGERED) >= 60%: {$activeOver60}\n";

