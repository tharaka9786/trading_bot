<?php
/**
 * Binance SMC Trading Bot - AI/ML Feature Engineering Migration
 * Adds feature extraction and AI confidence scoring columns to smc_signals.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logMlMigrate(string $msg, string $type = 'info'): void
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
    logMlMigrate("Starting AI/ML Feature Engineering Migration...", 'info');
    $pdo = getDbConnection(true);

    $colsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $columns = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    // 1. Add `feat_volume_ratio`
    if (!in_array('feat_volume_ratio', $columns, true)) {
        logMlMigrate("Adding `feat_volume_ratio` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `feat_volume_ratio` DECIMAL(8, 4) NULL AFTER `pnl_r`");
        logMlMigrate("Added `feat_volume_ratio` column.", 'success');
    } else {
        logMlMigrate("`feat_volume_ratio` column already exists.", 'info');
    }

    // 2. Add `feat_body_pct`
    if (!in_array('feat_body_pct', $columns, true)) {
        logMlMigrate("Adding `feat_body_pct` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `feat_body_pct` DECIMAL(5, 4) NULL AFTER `feat_volume_ratio`");
        logMlMigrate("Added `feat_body_pct` column.", 'success');
    } else {
        logMlMigrate("`feat_body_pct` column already exists.", 'info');
    }

    // 3. Add `feat_htf_aligned`
    if (!in_array('feat_htf_aligned', $columns, true)) {
        logMlMigrate("Adding `feat_htf_aligned` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `feat_htf_aligned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `feat_body_pct`");
        logMlMigrate("Added `feat_htf_aligned` column.", 'success');
    } else {
        logMlMigrate("`feat_htf_aligned` column already exists.", 'info');
    }

    // 4. Add `feat_fvg_atr`
    if (!in_array('feat_fvg_atr', $columns, true)) {
        logMlMigrate("Adding `feat_fvg_atr` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `feat_fvg_atr` DECIMAL(8, 4) NULL AFTER `feat_htf_aligned`");
        logMlMigrate("Added `feat_fvg_atr` column.", 'success');
    } else {
        logMlMigrate("`feat_fvg_atr` column already exists.", 'info');
    }

    // 5. Add `ai_confidence_score`
    if (!in_array('ai_confidence_score', $columns, true)) {
        logMlMigrate("Adding `ai_confidence_score` column...", 'info');
        $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `ai_confidence_score` DECIMAL(5, 2) NULL AFTER `feat_fvg_atr`");
        logMlMigrate("Added `ai_confidence_score` column.", 'success');
    } else {
        logMlMigrate("`ai_confidence_score` column already exists.", 'info');
    }

    // 6. Ensure default setting `min_ai_confidence` exists in bot_settings
    $stmt = $pdo->prepare("
        INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
        VALUES ('min_ai_confidence', '60.00')
        ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`
    ");
    $stmt->execute();
    logMlMigrate("Seeded `min_ai_confidence` in bot_settings.", 'success');

    logMlMigrate("AI/ML Feature Engineering migration completed successfully!", 'success');

} catch (Throwable $e) {
    logMlMigrate("Migration error: " . $e->getMessage(), 'error');
}

