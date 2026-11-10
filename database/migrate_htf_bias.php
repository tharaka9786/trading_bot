<?php
/**
 * Database Migration: Multi-Timeframe Bias Engine (HTF Alignment Matrix)
 * Adds htf_daily_bias, htf_4h_bias, and feat_htf_score columns to smc_signals table.
 * Preserves 100% of existing historical data and records.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

echo "==========================================================" . PHP_EOL;
echo "     MIGRATING DATABASE FOR MULTI-TIMEFRAME HTF MATRIX    " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

try {
    $pdo = getDbConnection(true);

    // Verify current record count before migration
    $countBefore = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Current signals count in database: {$countBefore} records." . PHP_EOL;

    // Check existing columns
    $colsStmt = $pdo->prepare("
        SELECT COLUMN_NAME 
        FROM information_schema.COLUMNS 
        WHERE TABLE_SCHEMA = :db AND TABLE_NAME = 'smc_signals'
    ");
    $colsStmt->execute([':db' => DB_NAME]);
    $existingCols = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

    $columnsToAdd = [
        'htf_daily_bias' => "ENUM('BULLISH', 'BEARISH', 'NEUTRAL') NOT NULL DEFAULT 'NEUTRAL' COMMENT '1D Macro Bias'",
        'htf_4h_bias'    => "ENUM('BULLISH', 'BEARISH', 'NEUTRAL') NOT NULL DEFAULT 'NEUTRAL' COMMENT '4H Intermediate POI Bias'",
        'feat_htf_score' => "DECIMAL(5, 2) NOT NULL DEFAULT 50.00 COMMENT 'Composite HTF Alignment Score (0.00 - 100.00)'",
    ];

    $added = 0;
    foreach ($columnsToAdd as $colName => $colDef) {
        if (!in_array($colName, $existingCols, true)) {
            $alterSql = "ALTER TABLE `smc_signals` ADD COLUMN `{$colName}` {$colDef}";
            $pdo->exec($alterSql);
            echo " [+] Added column: `{$colName}`" . PHP_EOL;
            $added++;
        } else {
            echo " [.] Column already exists: `{$colName}`" . PHP_EOL;
        }
    }

    // Safely backfill existing historical records based on feat_htf_aligned
    echo "[*] Safely backfilling historical records..." . PHP_EOL;
    $backfillSql = "
        UPDATE `smc_signals`
        SET 
            `feat_htf_score` = CASE 
                WHEN `feat_htf_aligned` = 1 THEN 80.00 
                ELSE 30.00 
            END,
            `htf_daily_bias` = CASE 
                WHEN `feat_htf_aligned` = 1 AND `direction` = 'LONG' THEN 'BULLISH'
                WHEN `feat_htf_aligned` = 1 AND `direction` = 'SHORT' THEN 'BEARISH'
                WHEN `feat_htf_aligned` = 0 AND `direction` = 'LONG' THEN 'BEARISH'
                WHEN `feat_htf_aligned` = 0 AND `direction` = 'SHORT' THEN 'BULLISH'
                ELSE 'NEUTRAL'
            END,
            `htf_4h_bias` = CASE 
                WHEN `feat_htf_aligned` = 1 AND `direction` = 'LONG' THEN 'BULLISH'
                WHEN `feat_htf_aligned` = 1 AND `direction` = 'SHORT' THEN 'BEARISH'
                ELSE 'NEUTRAL'
            END
        WHERE `feat_htf_score` = 50.00 OR `feat_htf_score` IS NULL
    ";
    $affected = $pdo->exec($backfillSql);
    echo " [+] Backfilled {$affected} records with intelligent HTF alignment defaults." . PHP_EOL;

    // Verify record count after migration
    $countAfter = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    echo "[*] Signals count after migration: {$countAfter} records." . PHP_EOL;

    if ($countBefore !== $countAfter) {
        throw new RuntimeException("Data integrity anomaly detected! Before: {$countBefore}, After: {$countAfter}");
    }

    echo PHP_EOL;
    echo "[SUCCESS] Multi-Timeframe Bias schema migration completed with 100% data integrity preserved!" . PHP_EOL;

} catch (Throwable $e) {
    echo "[ERROR] Migration failed: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

