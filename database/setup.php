<?php
/**
 * Binance SMC Trading Bot - Database Setup Script
 * Executes schema.sql and verifies database and tables setup.
 * Supports both CLI and Web Browser execution.
 */

$isCli = (php_sapi_name() === 'cli');

function outputMessage(string $message, string $type = 'info'): void
{
    global $isCli;
    if ($isCli) {
        $colors = [
            'success' => "\033[32m[SUCCESS]\033[0m",
            'error'   => "\033[31m[ERROR]\033[0m",
            'warning' => "\033[33m[WARNING]\033[0m",
            'info'    => "\033[36m[INFO]\033[0m",
        ];
        $prefix = $colors[$type] ?? '[LOG]';
        echo $prefix . ' ' . $message . PHP_EOL;
    } else {
        $styles = [
            'success' => 'color: #10b981; font-weight: bold;',
            'error'   => 'color: #ef4444; font-weight: bold;',
            'warning' => 'color: #f59e0b; font-weight: bold;',
            'info'    => 'color: #3b82f6; font-weight: bold;',
        ];
        $style = $styles[$type] ?? 'color: #333;';
        echo "<div style='margin-bottom: 8px; font-family: monospace; font-size: 14px;'>";
        echo "<span style='{$style}'>[" . strtoupper($type) . "]</span> " . htmlspecialchars($message);
        echo "</div>";
    }
}

if (!$isCli) {
    echo "<!DOCTYPE html><html><head><title>Database Setup - Binance SMC Bot</title>";
    echo "<style>body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #0f172a; color: #f8fafc; padding: 32px; }</style>";
    echo "</head><body><div style='max-width: 760px; margin: 0 auto; background: #1e293b; padding: 24px; border-radius: 8px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.3);'>";
    echo "<h2 style='margin-top:0; color:#38bdf8;'>Binance SMC Bot - Database Setup</h2>";
}

try {
    outputMessage("Initiating database installation...", 'info');

    // Load db configuration
    require_once __DIR__ . '/../config/db.php';

    outputMessage("Connecting to MySQL at " . DB_HOST . ":" . DB_PORT . " as user '" . DB_USER . "'...", 'info');

    // Connect to server without database first
    $serverPdo = getDbConnection(false);
    outputMessage("Connected to MySQL server successfully.", 'success');

    // Locate schema.sql
    $schemaPath = __DIR__ . '/schema.sql';
    if (!file_exists($schemaPath)) {
        throw new RuntimeException("Schema file not found at: {$schemaPath}");
    }

    $schemaSql = file_get_contents($schemaPath);
    if (empty($schemaSql)) {
        throw new RuntimeException("Schema file is empty: {$schemaPath}");
    }

    outputMessage("Executing schema.sql...", 'info');

    // Execute schema definitions
    $serverPdo->exec($schemaSql);
    outputMessage("Database schema executed successfully.", 'success');

    // Also run migrations to ensure existing installations are updated
    require_once __DIR__ . '/migrate_futures.php';
    require_once __DIR__ . '/migrate_outcomes.php';
    require_once __DIR__ . '/migrate_ml_features.php';
    require_once __DIR__ . '/migrate_advanced_smc.php';
    require_once __DIR__ . '/migrate_tier2_knowledge.php';
    require_once __DIR__ . '/migrate_htf_bias.php';
    require_once __DIR__ . '/migrate_telegram_reply.php';
    require_once __DIR__ . '/migrate_news_filter.php';

    // Verify database connection to binance_smc_bot
    $botPdo = getDbConnection(true);

    // Verify tables
    $tablesStmt = $botPdo->query("SHOW TABLES");
    $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

    outputMessage("Detected tables in `" . DB_NAME . "`: " . implode(', ', $tables), 'info');

    $requiredTables = ['smc_signals', 'bot_settings', 'economic_calendar'];
    $missingTables = array_diff($requiredTables, $tables);

    if (!empty($missingTables)) {
        throw new RuntimeException("Missing expected table(s): " . implode(', ', $missingTables));
    }
    outputMessage("All required tables ('smc_signals', 'bot_settings') verified.", 'success');

    // Display loaded default settings
    $settingsStmt = $botPdo->query("SELECT setting_key, setting_value FROM bot_settings");
    $settings = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

    outputMessage("Default bot settings loaded:", 'info');
    foreach ($settings as $key => $val) {
        $displayVal = ($val === '') ? '(empty)' : $val;
        outputMessage("  - {$key}: {$displayVal}", 'info');
    }

    outputMessage("Database setup completed successfully! The bot is ready for Step 3.", 'success');

} catch (Throwable $e) {
    outputMessage("Setup failed: " . $e->getMessage(), 'error');
}

if (!$isCli) {
    echo "<p style='margin-top:20px;'><a href='../index.php' style='color:#38bdf8; text-decoration:none;'>&larr; Go to Dashboard</a></p>";
    echo "</div></body></html>";
}

