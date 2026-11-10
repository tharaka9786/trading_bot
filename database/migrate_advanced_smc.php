<?php
/**
 * Binance SMC Trading Bot - Database Migration: Advanced Institutional SMC & Position Sizing
 * Adds columns for Discount/Premium Dealing Range, Liquidity Sweeps, Displacement Score,
 * and Mathematical Position Sizing (Position Quantity, Margin, Dollar Risk).
 * Modifies signal_type to support BSL/SSL sweeps.
 * Seeds default risk management settings.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logAdvMigration(string $msg, string $type = 'info'): void
{
    global $isCli;
    if ($isCli) {
        $prefix = ($type === 'success') ? "\033[32m[SUCCESS]\033[0m" : (($type === 'error') ? "\033[31m[ERROR]\033[0m" : "\033[36m[INFO]\033[0m");
        echo "{$prefix} {$msg}" . PHP_EOL;
    } else {
        $color = ($type === 'success') ? '#10b981' : (($type === 'error') ? '#ef4444' : '#38bdf8');
        echo "<div style='font-family: monospace; color: {$color}; margin: 4px 0;'>[{$type}] {$msg}</div>";
    }
}

try {
    $pdo = getDbConnection(true);

    logAdvMigration("Checking table `smc_signals` for Advanced SMC columns...", 'info');

    // 1. Modify signal_type to VARCHAR(40) to accommodate Liquidity Sweeps and Turtle Soups
    $pdo->exec("ALTER TABLE `smc_signals` MODIFY COLUMN `signal_type` VARCHAR(40) NOT NULL");
    logAdvMigration("Column `signal_type` converted to VARCHAR(40) for extended SMC patterns.", 'success');

    // 2. Add Advanced SMC & Position Sizing Columns
    $columnsToAdd = [
        'feat_is_discount_premium' => "DECIMAL(5, 4) NULL COMMENT '0.0000=Deep Discount, 1.0000=Extreme Premium'",
        'feat_liquidity_swept'     => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if BSL/SSL swept prior to setup'",
        'feat_displacement_score'  => "DECIMAL(5, 4) NULL COMMENT 'Combined volume & body expansion score 0-1'",
        'pos_size_qty'             => "DECIMAL(18, 6) NULL COMMENT 'Recommended position size in contracts/coins'",
        'pos_margin_usd'           => "DECIMAL(14, 2) NULL COMMENT 'Required initial margin at configured leverage in USD'",
        'risk_usd'                 => "DECIMAL(10, 2) NULL COMMENT 'Pre-defined dollar risk per trade'",
    ];

    $existingColsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $existingCols = $existingColsStmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($columnsToAdd as $colName => $colDef) {
        if (!in_array($colName, $existingCols, true)) {
            $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `{$colName}` {$colDef}");
            logAdvMigration("Added column `{$colName}` to `smc_signals`.", 'success');
        } else {
            logAdvMigration("Column `{$colName}` already exists in `smc_signals`.", 'info');
        }
    }

    // 3. Seed Risk Management Settings in bot_settings
    $defaultSettings = [
        'account_balance'    => '2000.00',
        'risk_per_trade_pct' => '1.0',
        'default_leverage'   => '10',
    ];

    $setStmt = $pdo->prepare("
        INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
        VALUES (:key, :val)
        ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`)
    ");

    foreach ($defaultSettings as $key => $val) {
        $setStmt->execute([':key' => $key, ':val' => $val]);
        logAdvMigration("Verified default setting '{$key}' = '{$val}'.", 'info');
    }

    logAdvMigration("Advanced SMC & Position Sizing migration complete!", 'success');

} catch (Throwable $e) {
    logAdvMigration("Migration Exception: " . $e->getMessage(), 'error');
}

