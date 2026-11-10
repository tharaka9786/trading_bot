<?php
require_once __DIR__ . '/../config/db.php';
$pdo = getDbConnection();
$all = $pdo->query("SELECT setting_key, setting_value FROM bot_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
print_r($all);

