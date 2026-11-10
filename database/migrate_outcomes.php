<?php
/**
 * Binance SMC Trading Bot - Outcome Tracking Migration
 * Adds outcome evaluation and performance analytics columns to smc_signals.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logOutcomeMigrate(string $msg, string $type = 'info'): void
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
    logOutcomeMigrate("Starting Outcome Tracking Schema Migration...", 'info');
    $pdo = getDbConnection(true);

    $colsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $columns = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    // 1. Add `outcome` column
    if (!in_array('outcome', $columns, true)) {
        logOutcomeMigrate("Adding `outcome` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `outcome` ENUM('NONE', 'ACTIVE', 'TP1_HIT', 'TP2_HIT', 'SL_HIT', 'EXPIRED') NOT NULL DEFAULT 'NONE' AFTER `status`");
        logOutcomeMigrate("Added `outcome` column.", 'success');
    } else {
        logOutcomeMigrate("`outcome` column already exists.", 'info');
    }

    // 2. Add `exit_price` column
    if (!in_array('exit_price', $columns, true)) {
        logOutcomeMigrate("Adding `exit_price` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `exit_price` DECIMAL(18, 8) NULL AFTER `outcome`");
        logOutcomeMigrate("Added `exit_price` column.", 'success');
    } else {
        logOutcomeMigrate("`exit_price` column already exists.", 'info');
    }

    // 3. Add `pnl_r` column
    if (!in_array('pnl_r', $columns, true)) {
        logOutcomeMigrate("Adding `pnl_r` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `pnl_r` DECIMAL(5, 2) NOT NULL DEFAULT 0.00 AFTER `exit_price`");
        logOutcomeMigrate("Added `pnl_r` column.", 'success');
    } else {
        logOutcomeMigrate("`pnl_r` column already exists.", 'info');
    }

    // 4. Add `triggered_at` column
    if (!in_array('triggered_at', $columns, true)) {
        logOutcomeMigrate("Adding `triggered_at` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `triggered_at` TIMESTAMP NULL DEFAULT NULL AFTER `pnl_r`");
        logOutcomeMigrate("Added `triggered_at` column.", 'success');
    } else {
        logOutcomeMigrate("`triggered_at` column already exists.", 'info');
    }

    // 5. Add `closed_at` column
    if (!in_array('closed_at', $columns, true)) {
        logOutcomeMigrate("Adding `closed_at` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `closed_at` TIMESTAMP NULL DEFAULT NULL AFTER `triggered_at`");
        logOutcomeMigrate("Added `closed_at` column.", 'success');
    } else {
        logOutcomeMigrate("`closed_at` column already exists.", 'info');
    }

    // 6. Check and add `idx_outcome` index
    $indexesStmt = $pdo->query("SHOW INDEX FROM `smc_signals`");
    $indexes = $indexesStmt->fetchAll(PDO::FETCH_ASSOC);
    $indexNames = array_column($indexes, 'Key_name');

    if (!in_array('idx_outcome', $indexNames, true)) {
        logOutcomeMigrate("Adding index `idx_outcome`...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD INDEX `idx_outcome` (`outcome`)");
        logOutcomeMigrate("Added `idx_outcome` index.", 'success');
    }

    logOutcomeMigrate("Outcome tracking schema migration completed successfully!", 'success');

} catch (Throwable $e) {
    logOutcomeMigrate("Migration error: " . $e->getMessage(), 'error');
}

