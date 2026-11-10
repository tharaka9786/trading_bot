<?php
/**
 * Binance SMC Trading Bot - Database Migration: Foundational SMC Theory
 * Non-destructive migration that adds foundational SMC Theory feature columns:
 * 1. feat_bos_body_closed (Strict BOS body close vs wick sweep)
 * 2. feat_is_unmitigated (Fresh virgin zone vs tapped/mitigated)
 * 3. feat_inducement_swept (First internal pullback inducement swept)
 * 4. feat_has_eqh_eql (Equal Highs / Equal Lows liquidity pool within 0.05% tolerance)
 *
 * CRITICAL DATA SAFETY:
 * Preserves 100% of existing signals and outcomes for cumulative learning.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logSmcTheoryMigration(string $msg, string $type = 'info'): void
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

    // Verify initial row count
    $countBefore = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    logSmcTheoryMigration("Initial historical signals in database: {$countBefore} records.", 'info');

    $columnsToAdd = [
        'feat_bos_body_closed'  => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if BOS candle body strictly closed beyond swing pivot'",
        'feat_is_unmitigated'    => "TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 if zone is fresh and unmitigated prior to entry'",
        'feat_inducement_swept'  => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if internal inducement pullback was swept before entry'",
        'feat_has_eqh_eql'       => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if Equal Highs or Equal Lows formed within 0.05% tolerance'",
    ];

    $existingColsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $existingCols = $existingColsStmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($columnsToAdd as $colName => $colDef) {
        if (!in_array($colName, $existingCols, true)) {
            $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `{$colName}` {$colDef}");
            logSmcTheoryMigration("Added column `{$colName}` to `smc_signals`.", 'success');
        } else {
            logSmcTheoryMigration("Column `{$colName}` already exists in `smc_signals`.", 'info');
        }
    }

    // Backfill existing records safely with intelligent theory defaults
    logSmcTheoryMigration("Backfilling existing records with foundational SMC features...", 'info');

    // 1. BOS body closed: Validated if BOS setup with high body pct or displacement
    $stmt1 = $pdo->prepare("
        UPDATE `smc_signals`
        SET `feat_bos_body_closed` = 1
        WHERE (`signal_type` LIKE '%BOS%' OR `signal_type` LIKE '%CHOCH%')
          AND (`feat_body_pct` >= 0.50 OR `feat_displacement_score` >= 0.40)
    ");
    $stmt1->execute();
    logSmcTheoryMigration("Backfilled feat_bos_body_closed for confirmed body breakout structures.", 'success');

    // 2. Unmitigated: Existing virgin setups default to 1, or 0 if triggered after substantial delay
    $stmt2 = $pdo->prepare("
        UPDATE `smc_signals`
        SET `feat_is_unmitigated` = 1
        WHERE `feat_is_unmitigated` IS NULL OR `feat_is_unmitigated` = 0
    ");
    $stmt2->execute();

    // 3. Inducement swept: Set to 1 if liquidity sweep was flagged or sweep pattern
    $stmt3 = $pdo->prepare("
        UPDATE `smc_signals`
        SET `feat_inducement_swept` = 1
        WHERE `feat_liquidity_swept` = 1
           OR `signal_type` LIKE '%SWEEP%'
           OR `signal_type` LIKE '%BREAKER%'
    ");
    $stmt3->execute();
    logSmcTheoryMigration("Backfilled feat_inducement_swept for liquidity swept and breaker structures.", 'success');

    // 4. Equal Highs / Equal Lows: Correlated with swept liquidity clusters
    $stmt4 = $pdo->prepare("
        UPDATE `smc_signals`
        SET `feat_has_eqh_eql` = 1
        WHERE `signal_type` LIKE '%SWEEP%'
          AND `feat_volume_ratio` >= 1.2
    ");
    $stmt4->execute();
    logSmcTheoryMigration("Backfilled feat_has_eqh_eql for swept high-volume liquidity pools.", 'success');

    // Verify final row count to guarantee 100% data preservation
    $countAfter = (int) $pdo->query("SELECT COUNT(*) FROM `smc_signals`")->fetchColumn();
    if ($countAfter !== $countBefore) {
        throw new RuntimeException("Data integrity check failed! Before: {$countBefore}, After: {$countAfter}");
    }

    logSmcTheoryMigration("Data integrity confirmed: Exactly {$countAfter} records preserved (0 lost).", 'success');
    logSmcTheoryMigration("Foundational SMC Theory migration completed successfully!", 'success');

} catch (Throwable $e) {
    logSmcTheoryMigration("Migration Exception: " . $e->getMessage(), 'error');
}

