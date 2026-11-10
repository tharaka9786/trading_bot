<?php
/**
 * Binance SMC Trading Bot - USDT-M Futures Database Migration
 * Safely updates smc_signals table schema without data loss.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logMigration(string $msg, string $type = 'info'): void
{
    global $isCli;
    if ($isCli) {
        $colors = [
            'success' => "\033[32m[SUCCESS]\033[0m",
            'error'   => "\033[31m[ERROR]\033[0m",
            'warning' => "\033[33m[WARNING]\033[0m",
            'info'    => "\033[36m[INFO]\033[0m",
        ];
        echo ($colors[$type] ?? '[LOG]') . " " . $msg . PHP_EOL;
    } else {
        $styles = [
            'success' => 'color: #10b981; font-weight: bold;',
            'error'   => 'color: #ef4444; font-weight: bold;',
            'warning' => 'color: #f59e0b; font-weight: bold;',
            'info'    => 'color: #38bdf8; font-weight: bold;',
        ];
        echo "<div style='font-family: monospace; font-size: 13px; margin-bottom: 6px;'>";
        echo "<span style='{$styles[$type]}'>[" . strtoupper($type) . "]</span> " . htmlspecialchars($msg);
        echo "</div>";
    }
}

try {
    logMigration("Starting USDT-M Futures Database Migration...", 'info');

    $pdo = getDbConnection(true);

    // 1. Fetch existing columns in smc_signals
    $colsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $columns = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    // 2. Add 'direction' column if missing
    if (!in_array('direction', $columns, true)) {
        logMigration("Adding `direction` column (ENUM('LONG', 'SHORT'))...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `direction` ENUM('LONG', 'SHORT') NOT NULL AFTER `timeframe`");
        logMigration("Added `direction` column.", 'success');
    } else {
        logMigration("`direction` column already exists.", 'info');
    }

    // 3. Update 'signal_type' ENUM definition
    logMigration("Updating `signal_type` ENUM for Futures (BOS_LONG, BOS_SHORT, CHOCH_REVERSAL)...", 'info');
    $pdo->exec("ALTER TABLE `smc_signals` MODIFY COLUMN `signal_type` ENUM(
        'BULLISH_FVG',
        'BEARISH_FVG',
        'BULLISH_OB',
        'BEARISH_OB',
        'BOS_LONG',
        'BOS_SHORT',
        'CHOCH_REVERSAL'
    ) NOT NULL");
    logMigration("`signal_type` ENUM definition updated successfully.", 'success');

    // 4. Add 'target_price_2' column if missing
    if (!in_array('target_price_2', $columns, true)) {
        logMigration("Adding `target_price_2` column for 1:3 RR...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `target_price_2` DECIMAL(18, 8) NULL AFTER `target_price`");
        logMigration("Added `target_price_2` column.", 'success');
    } else {
        logMigration("`target_price_2` column already exists.", 'info');
    }

    // 5. Add 'risk_reward' column if missing
    if (!in_array('risk_reward', $columns, true)) {
        logMigration("Adding `risk_reward` column (default 2.00)...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `risk_reward` DECIMAL(4, 2) NOT NULL DEFAULT 2.00 AFTER `target_price_2`");
        logMigration("Added `risk_reward` column.", 'success');
    } else {
        logMigration("`risk_reward` column already exists.", 'info');
    }

    // 6. Check and add `idx_direction` index if missing
    $indexesStmt = $pdo->query("SHOW INDEX FROM `smc_signals`");
    $indexes = $indexesStmt->fetchAll(PDO::FETCH_ASSOC);
    $indexNames = array_column($indexes, 'Key_name');

    if (!in_array('idx_direction', $indexNames, true)) {
        logMigration("Adding index `idx_direction`...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD INDEX `idx_direction` (`direction`)");
        logMigration("Added `idx_direction` index.", 'success');
    }

    logMigration("USDT-M Futures Database Migration completed successfully!", 'success');

} catch (Throwable $e) {
    logMigration("Migration error: " . $e->getMessage(), 'error');
}

