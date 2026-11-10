<?php
/**
 * Database Migration: Autonomous Continuous Learning & Self-Optimization Module
 * Adds settings for autonomous retraining, model generation tracking, and drawdown defense.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

echo "==========================================================" . PHP_EOL;
echo "  MIGRATING DATABASE FOR AUTONOMOUS CONTINUOUS LEARNING   " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

try {
    $pdo = getDbConnection(true);

    $defaultSettings = [
        'auto_retrain_enabled'       => '1',
        'retrain_batch_size'         => '30',
        'trades_since_last_retrain'  => '0',
        'last_retrain_time'          => date('Y-m-d H:i:s'),
        'model_generation'           => 'v4.0',
        'consecutive_sl_count'       => '0',
        'drawdown_defense_active'    => '0',
        'drawdown_trades_remaining'  => '0',
    ];

    $checkStmt = $pdo->prepare("SELECT setting_value FROM bot_settings WHERE setting_key = :k");
    $insertStmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (:k, :v)");

    $added = 0;
    $existing = 0;

    foreach ($defaultSettings as $key => $defaultVal) {
        $checkStmt->execute([':k' => $key]);
        $val = $checkStmt->fetchColumn();

        if ($val === false) {
            $insertStmt->execute([':k' => $key, ':v' => $defaultVal]);
            echo " [+] Added setting: {$key} = '{$defaultVal}'" . PHP_EOL;
            $added++;
        } else {
            echo " [.] Setting exists: {$key} = '{$val}'" . PHP_EOL;
            $existing++;
        }
    }

    echo PHP_EOL;
    echo "[SUCCESS] Migration complete! Added: {$added}, Existing: {$existing}." . PHP_EOL;

} catch (Throwable $e) {
    echo "[ERROR] Migration failed: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

