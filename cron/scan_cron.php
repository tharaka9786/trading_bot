<?php
/**
 * Binance SMC Trading Bot - Background Scanner & Heartbeat Task
 * Executes multi-pair market structure analysis, updates state,
 * records telemetry into bot_settings, and logs execution to logs/scanner.log.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../engine/signal_processor.php';
require_once __DIR__ . '/../engine/trade_evaluator.php';
require_once __DIR__ . '/../engine/news_filter.php';

$isCli = (php_sapi_name() === 'cli');
$startTime = microtime(true);
$runTimestamp = date('Y-m-d H:i:s');

// Ensure logs directory exists
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
$logFile = $logDir . '/scanner.log';

// Auto-rotate log if exceeds 2MB
if (file_exists($logFile) && filesize($logFile) > 2 * 1024 * 1024) {
    $rotatedFile = $logFile . '.old';
    if (file_exists($rotatedFile)) {
        @unlink($rotatedFile);
    }
    @rename($logFile, $rotatedFile);
}

function writeLog(string $message): void
{
    global $logFile, $isCli;
    $entry = "[" . date('Y-m-d H:i:s') . "] " . $message . PHP_EOL;
    @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);

    if ($isCli) {
        echo $entry;
    }
}

writeLog("--- Market scan initiated ---");

$scanSuccess = false;
$statusSummary = "INITIALIZED";
$errorDetails = [];

try {
    $pdo = getDbConnection(true);
    $newsFilter = new NewsFilter($pdo);

    // Sync weekly economic calendar (uses 4-hour cache automatically)
    $newsFilter->syncWeeklyCalendar(false);

    $prevLockoutActive = (int) $newsFilter->getSetting('is_news_lockout_active', '0');
    $prevEventName     = $newsFilter->getSetting('active_news_event_name', '');

    $lockout = $newsFilter->checkNewsLockout();

    // Check transition: Entering lockout
    if ($lockout['lockout'] && $prevLockoutActive === 0) {
        writeLog("[NEWS LOCKOUT ENTERED] High-impact event triggered lockout: " . ($lockout['event']['title'] ?? 'USD Event'));
    }
    // Check transition: Exiting lockout
    elseif (!$lockout['lockout'] && $prevLockoutActive === 1) {
        writeLog("[NEWS LOCKOUT LIFTED] High-impact event lockout has ended. Resuming scanning.");
    }

    $evaluator = new TradeEvaluator($pdo);

    if ($lockout['lockout']) {
        // News lockout active: Suspend new signal scanning to prevent news slippage & retail traps
        $eventTitle = $lockout['event']['title'] ?? 'USD Event';
        $minsRemaining = $lockout['mins_remaining'] ?? 0;
        $bufBefore = $lockout['buffer_before'] ?? 30;

        writeLog("[NEWS LOCKOUT ACTIVE] Market entry suspended due to upcoming/active high-impact event: {$eventTitle} (Window: ±{$bufBefore}m, {$minsRemaining}m remaining).");

        // Active trades continue monitoring SL/TP protection
        $evalReport = $evaluator->evaluateActiveTrades(false);
        writeLog("[OUTCOME] Evaluated {$evalReport['evaluated']} trades ({$evalReport['resolved']} resolved: +{$evalReport['tp1_hits']} TP1, +{$evalReport['tp2_hits']} TP2, -{$evalReport['sl_hits']} SL, Net: " . sprintf('%+.1f', $evalReport['net_pnl_r']) . "R in {$evalReport['duration_sec']}s)");

        if (!empty($evalReport['retrain_triggered'])) {
            writeLog("[AUTONOMOUS LEARNER] Retraining threshold reached. Triggering model self-evolution.");
        }
        if (!empty($evalReport['drawdown_defense']['state_changed'])) {
            if ($evalReport['drawdown_defense']['drawdown_active'] === 1) {
                writeLog("[DRAWDOWN DEFENSE] 3 consecutive SL hits detected. Adjusting risk to 0.5% and min confidence to 75% for next 10 trades.");
            } else {
                writeLog("[DRAWDOWN DEFENSE DEACTIVATED] TP confirmed. Restored baseline risk (1.0%) and min confidence (60.0%).");
            }
        }

        $scanSuccess = true;
        $statusSummary = "PAUSED: High-Impact News Window ({$eventTitle}) - {$minsRemaining}m remaining";
        writeLog("[PAUSED] {$statusSummary}");

    } else {
        // Normal scanning: Execute scan with Desktop Notifications (Telegram disabled)
        $processor = new SignalProcessor($pdo);
        $report = $processor->runScan(false);

        $duration = $report['execution_time_sec'] ?? round(microtime(true) - $startTime, 2);
        $newCount = $report['new_signals_detected'] ?? 0;
        $updatedCount = $report['signals_updated'] ?? 0;
        $alertsCount = $report['alerts_dispatched'] ?? 0;
        $combos = $report['combinations_scanned'] ?? 0;

        // Evaluate outcomes of active/triggered trades
        $evalReport = $evaluator->evaluateActiveTrades(false);
        writeLog("[OUTCOME] Evaluated {$evalReport['evaluated']} trades ({$evalReport['resolved']} resolved: +{$evalReport['tp1_hits']} TP1, +{$evalReport['tp2_hits']} TP2, -{$evalReport['sl_hits']} SL, Net: " . sprintf('%+.1f', $evalReport['net_pnl_r']) . "R in {$evalReport['duration_sec']}s)");

        if (!empty($evalReport['retrain_triggered'])) {
            writeLog("[AUTONOMOUS LEARNER] Retraining threshold reached. Triggering model self-evolution.");
        }
        if (!empty($evalReport['drawdown_defense']['state_changed'])) {
            if ($evalReport['drawdown_defense']['drawdown_active'] === 1) {
                writeLog("[DRAWDOWN DEFENSE] 3 consecutive SL hits detected. Adjusting risk to 0.5% and min confidence to 75% for next 10 trades.");
            } else {
                writeLog("[DRAWDOWN DEFENSE DEACTIVATED] TP confirmed. Restored baseline risk (1.0%) and min confidence (60.0%).");
            }
        }

        $scanSuccess = true;
        $statusSummary = "SUCCESS ({$combos} combos, +{$newCount} new, {$updatedCount} updated, {$evalReport['resolved']} resolved, {$alertsCount} alerts in {$duration}s)";
        writeLog("[SUCCESS] {$statusSummary}");

        if (!empty($report['errors'])) {
            foreach ($report['errors'] as $err) {
                writeLog("[WARNING] " . $err);
            }
        }
    }

} catch (Throwable $e) {
    $scanSuccess = false;
    $statusSummary = "ERROR: " . $e->getMessage();
    writeLog("[CRITICAL] Scan execution failed: " . $e->getMessage());
}

// Record Heartbeat Telemetry to bot_settings
try {
    if (!isset($pdo) || !$pdo instanceof PDO) {
        $pdo = getDbConnection(true);
    }

    $telemetryStmt = $pdo->prepare("
        INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
        VALUES (:key, :val)
        ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
    ");

    $telemetryStmt->execute([':key' => 'last_scan_time', ':val' => $runTimestamp]);
    $telemetryStmt->execute([':key' => 'last_scan_status', ':val' => $statusSummary]);

    writeLog("[HEARTBEAT] Telemetry updated: last_scan_time={$runTimestamp}");
} catch (Throwable $e) {
    writeLog("[WARNING] Failed to record heartbeat telemetry: " . $e->getMessage());
}

writeLog("--- Scan finished (Total: " . round(microtime(true) - $startTime, 2) . "s) ---" . PHP_EOL);

if (!$isCli) {
    header('Content-Type: application/json');
    echo json_encode([
        'success'   => $scanSuccess,
        'timestamp' => $runTimestamp,
        'status'    => $statusSummary,
    ]);
}
