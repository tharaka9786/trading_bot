<?php
/**
 * Binance SMC Trading Bot - Database Migration: Tier 2 Institutional Knowledge Engine
 * Adds columns for:
 * 1. Optimal Trade Entry (OTE 0.618 - 0.786 Fibonacci zone)
 * 2. ICT Session Kill Zones (London & NY AM)
 * 3. Cross-Market SMT Divergence (BTC vs ETH correlation crack)
 * 4. Live Binance Futures Funding Rates & Open Interest (OI)
 * 5. Breaker Blocks (BREAKER_BULLISH / BREAKER_BEARISH)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$isCli = (php_sapi_name() === 'cli');

function logTier2Migration(string $msg, string $type = 'info'): void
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

    logTier2Migration("Checking table `smc_signals` for Tier 2 Institutional columns...", 'info');

    // 1. Ensure signal_type is VARCHAR(40) to accommodate BREAKER_BULLISH / BREAKER_BEARISH
    $pdo->exec("ALTER TABLE `smc_signals` MODIFY COLUMN `signal_type` VARCHAR(40) NOT NULL");
    logTier2Migration("Verified column `signal_type` is VARCHAR(40).", 'success');

    // 2. Add Tier 2 Institutional Knowledge & Derivatives Telemetry Columns
    $columnsToAdd = [
        'feat_in_ote_zone' => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if setup is within 0.618 - 0.786 Fibonacci OTE zone'",
        'feat_is_killzone' => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if formed during London or NY AM ICT Kill Zone'",
        'feat_has_smt'     => "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 if SMT divergence confirmed between BTC and ETH'",
        'funding_rate'     => "DECIMAL(10, 6) NULL COMMENT 'Binance Futures funding rate at signal detection'",
        'open_interest'    => "DECIMAL(20, 2) NULL COMMENT 'Binance Futures open interest contracts at signal detection'",
    ];

    $existingColsStmt = $pdo->query("SHOW COLUMNS FROM `smc_signals`");
    $existingCols = $existingColsStmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($columnsToAdd as $colName => $colDef) {
        if (!in_array($colName, $existingCols, true)) {
            $pdo->exec("ALTER TABLE `smc_signals` ADD COLUMN `{$colName}` {$colDef}");
            logTier2Migration("Added column `{$colName}` to `smc_signals`.", 'success');
        } else {
            logTier2Migration("Column `{$colName}` already exists in `smc_signals`.", 'info');
        }
    }

    logTier2Migration("Tier 2 Institutional Knowledge migration completed successfully!", 'success');

} catch (Throwable $e) {
    logTier2Migration("Migration Exception: " . $e->getMessage(), 'error');
}

