<?php
$file = 'c:/wamp64/www/Trading_bot/cron/scan_cron.php';
$content = file_get_contents($file);

$content = str_replace('engine/outcome_evaluator.php', 'engine/trade_evaluator.php', $content);
$content = str_replace('new OutcomeEvaluator($pdo)', 'new TradeEvaluator($pdo)', $content);

file_put_contents($file, $content);
echo "scan_cron.php updated successfully.\n";

