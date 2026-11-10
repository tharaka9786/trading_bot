<?php
/**
 * Database Migration: High-Impact News & Macroeconomic Volatility Filter
 * Adds news filter settings to bot_settings and creates economic_calendar table.
 * Preserves 100% of existing signals and historical trade outcomes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

echo "==========================================================" . PHP_EOL;
echo "  MIGRATING DATABASE FOR MACROECONOMIC NEWS FILTER ENGINE " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

try {
    $pdo = getDbConnection(true);

    // 1. Verify current signal count (Data Safety Integrity Check)
    $signalsBefore = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Total signals in database before migration: {$signalsBefore} records." . PHP_EOL;

    // 2. Create economic_calendar table if not exists
    echo "[*] Creating `economic_calendar` table if not exists..." . PHP_EOL;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `economic_calendar` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL,
            `country` VARCHAR(10) NOT NULL DEFAULT 'USD',
            `impact` ENUM('High', 'Medium', 'Low', 'Holiday') NOT NULL,
            `event_time` TIMESTAMP NOT NULL,
            `forecast` VARCHAR(50) NULL,
            `previous` VARCHAR(50) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `idx_event_unique` (`title`, `country`, `event_time`),
            INDEX `idx_event_time` (`event_time`, `impact`, `country`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo " [+] `economic_calendar` table verified." . PHP_EOL;

    // 3. Insert default news filter settings into bot_settings
    echo "[*] Initializing news filter configuration in `bot_settings`..." . PHP_EOL;
    $defaultSettings = [
        'news_filter_enabled'     => '1',
        'news_buffer_before_mins' => '30',
        'news_buffer_after_mins'  => '30',
        'is_news_lockout_active'  => '0',
        'active_news_event_name'  => '',
        'last_news_sync_time'     => '',
    ];

    $insertSettingStmt = $pdo->prepare("
        INSERT IGNORE INTO `bot_settings` (`setting_key`, `setting_value`)
        VALUES (:key, :val)
    ");

    foreach ($defaultSettings as $key => $val) {
        $insertSettingStmt->execute([':key' => $key, ':val' => $val]);
        echo " [+] Setting checked/initialized: `{$key}` = '{$val}'" . PHP_EOL;
    }

    // 4. Verify signal count after migration (100% Cumulative Data Integrity Check)
    $signalsAfter = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Total signals in database after migration: {$signalsAfter} records." . PHP_EOL;

    if ($signalsBefore !== $signalsAfter) {
        throw new RuntimeException("CRITICAL INTEGRITY FAILURE: Signal count changed from {$signalsBefore} to {$signalsAfter}!");
    }

    echo "==========================================================" . PHP_EOL;
    echo "  MIGRATION COMPLETE: 100% Cumulative Data Integrity Verified" . PHP_EOL;
    echo "==========================================================" . PHP_EOL;

} catch (Throwable $e) {
    echo PHP_EOL . "[ERROR] Migration failed: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

