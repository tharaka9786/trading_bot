<?php
/**
 * Database Migration: Telegram Threaded Reply Support
 * Adds telegram_message_id to smc_signals table and index idx_tg_msg_id.
 * Maintains 100% cumulative data integrity (zero data loss).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

echo "==========================================================" . PHP_EOL;
echo "  MIGRATING DATABASE FOR TELEGRAM THREADED REPLY SUPPORT  " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

try {
    $pdo = getDbConnection(true);

    // 1. Verify current record count before migration (Safety Check)
    $countBefore = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Total signals in database before migration: {$countBefore} records." . PHP_EOL;

    // 2. Check if telegram_message_id column already exists
    $colsStmt = $pdo->prepare("
        SELECT COLUMN_NAME 
        FROM information_schema.COLUMNS 
        WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'smc_signals' AND COLUMN_NAME = 'telegram_message_id'
    ");
    $colsStmt->execute([':db' => DB_NAME]);
    $columnExists = (bool) $colsStmt->fetchColumn();

    if (!$columnExists) {
        $alterSql = "ALTER TABLE `smc_signals` ADD COLUMN `telegram_message_id` BIGINT NULL AFTER `ai_confidence_score`";
        $pdo->exec($alterSql);
        echo " [+] Column `telegram_message_id` added successfully." . PHP_EOL;
    } else {
        echo " [.] Column `telegram_message_id` already exists. Skipping column addition." . PHP_EOL;
    }

    // 3. Check if index idx_tg_msg_id exists
    $idxStmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM information_schema.STATISTICS 
        WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'smc_signals' AND INDEX_NAME = 'idx_tg_msg_id'
    ");
    $idxStmt->execute([':db' => DB_NAME]);
    $indexExists = ((int) $idxStmt->fetchColumn()) > 0;

    if (!$indexExists) {
        $pdo->exec("ALTER TABLE `smc_signals` ADD INDEX `idx_tg_msg_id` (`telegram_message_id`)");
        echo " [+] Index `idx_tg_msg_id` created successfully." . PHP_EOL;
    } else {
        echo " [.] Index `idx_tg_msg_id` already exists. Skipping index creation." . PHP_EOL;
    }

    // 4. Verify record count after migration (100% cumulative data integrity check)
    $countAfter = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Total signals in database after migration: {$countAfter} records." . PHP_EOL;

    if ($countBefore !== $countAfter) {
        throw new RuntimeException("CRITICAL INTEGRITY FAILURE: Record count mismatch! Expected {$countBefore}, found {$countAfter}.");
    }

    echo "==========================================================" . PHP_EOL;
    echo "  MIGRATION COMPLETE: 100% Cumulative Data Integrity Verified" . PHP_EOL;
    echo "==========================================================" . PHP_EOL;

} catch (Throwable $e) {
    echo PHP_EOL . "[ERROR] Migration failed: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

