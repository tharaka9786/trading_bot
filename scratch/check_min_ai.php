<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$val = $pdo->query("SELECT setting_value FROM bot_settings WHERE setting_key = 'min_ai_confidence'")->fetchColumn();
echo "min_ai_confidence setting in DB: " . var_export($val, true) . "\n";

