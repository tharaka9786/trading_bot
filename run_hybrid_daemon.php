<?php
/**
 * Binance SMC Trading Bot - Unified Continuous Hybrid CLI Daemon
 * 
 * Cadence A: 60-second New Pattern Scanner (Multi-pair parallel klines, SMC detection)
 * Cadence B: 5-second Ultra-Fast Price & Trade Outcome Evaluator (Batch ticker, SL/TP execution)
 */

declare(strict_types=1);

// Prevent script timeout for CLI daemon
set_time_limit(0);
ini_set('memory_limit', '512M');

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/engine/signal_processor.php';
require_once __DIR__ . '/engine/trade_evaluator.php';
require_once __DIR__ . '/engine/news_filter.php';

$logDir = __DIR__ . '/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
$logFile = $logDir . '/scanner.log';

function daemonLog(string $msg): void
{
    global $logFile;
    $time = date('Y-m-d H:i:s');
    $line = "[{$time}] {$msg}" . PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    echo $line;
}

// Banner HUD display
echo "===============================================================================\n";
echo "   ⚡ BINANCE SMC INTELLIGENCE // HYBRID DUAL-CADENCE CLI DAEMON ⚡\n";
echo "===============================================================================\n";
echo "  [Cadence A] 60-Second New Pattern Scanner (17 Pairs x 15m/1h, Parallel cURL)\n";
echo "  [Cadence B] 5-Second Ultra-Fast Outcome Evaluator (Single Batch Ticker, Weight=1)\n";
echo "  [Timezone]  Colombo Standard Time (UTC+05:30)\n";
echo "  [Start]     " . date('Y-m-d H:i:s') . "\n";
echo "===============================================================================\n\n";

daemonLog("🚀 Hybrid dual-cadence daemon initialized. Starting continuous loops...");

$pdo = getDbConnection(true);
$newsFilter = new NewsFilter($pdo);
$evaluator = new TradeEvaluator($pdo);
$processor = new SignalProcessor($pdo);

$cadenceAInterval = 60; // 60 seconds
$cadenceBInterval = 5;  // 5 seconds

// Start Cadence A right away on boot, then every 60s
$lastRunA = 0;
$lastRunB = 0;
$iterationCount = 0;

while (true) {
    $now = time();

    // Reconnection check if PDO closed
    try {
        $pdo->query("SELECT 1");
    } catch (Throwable $e) {
        daemonLog("⚠️ Database ping failed: {$e->getMessage()}. Reconnecting...");
        try {
            $pdo = getDbConnection(true);
            $newsFilter = new NewsFilter($pdo);
            $evaluator = new TradeEvaluator($pdo);
            $processor = new SignalProcessor($pdo);
            daemonLog("✅ Database reconnected successfully.");
        } catch (Throwable $reconnectErr) {
            daemonLog("❌ Database reconnect failed: {$reconnectErr->getMessage()}. Retrying in 5s...");
            sleep(5);
            continue;
        }
    }

    // -------------------------------------------------------------------------
    // CADENCE B: 5-Second Ultra-Fast Price & Trade Outcome Evaluator
    // -------------------------------------------------------------------------
    if (($now - $lastRunB) >= $cadenceBInterval) {
        $lastRunB = time();
        $iterationCount++;

        try {
            $evalResult = $evaluator->evaluateAllActiveTrades();
            $durationMs = $evalResult['duration_ms'] ?? 0;
            $tickersCount = $evalResult['tickers_read'] ?? 0;
            $pendingCount = $evalResult['pending'] ?? 0;
            $inTradeCount = $evalResult['in_trade'] ?? 0;
            $trigCount = $evalResult['triggered'] ?? 0;
            $tp1Count = $evalResult['tp1_hits'] ?? 0;
            $tp2Count = $evalResult['tp2_hits'] ?? 0;
            $slCount = $evalResult['sl_hits'] ?? 0;

            // Output clean HUD status line
            $timeStr = date('H:i:s');
            $evSummary = "+{$trigCount} filled, +{$tp1Count} TP1, +{$tp2Count} TP2, -{$slCount} SL";
            echo "[{$timeStr}] [CADENCE B #{$iterationCount}] Evaluated: {$pendingCount} pending, {$inTradeCount} in trade | {$tickersCount} tickers in {$durationMs}ms ({$evSummary})\n";

            // If any events occurred, log them explicitly to console and log file
            if (!empty($evalResult['events'])) {
                foreach ($evalResult['events'] as $ev) {
                    $evType = $ev['type'] ?? 'EVENT';
                    $evSym = $ev['symbol'] ?? '';
                    $evDir = $ev['direction'] ?? '';
                    if ($evType === 'TRIGGERED') {
                        daemonLog("  ⚡ ORDER FILLED: {$evSym} {$evDir} touched entry zone @ {$ev['fill_price']}");
                    } elseif ($evType === 'TP1_HIT') {
                        daemonLog("  🎯 TP1 HIT: {$evSym} {$evDir} hit target 1 (+2.0R) @ {$ev['exit_price']}");
                    } elseif ($evType === 'TP2_HIT') {
                        daemonLog("  🎯 TP2 HIT: {$evSym} {$evDir} hit target 2 (+3.0R) @ {$ev['exit_price']}");
                    } elseif ($evType === 'SL_HIT') {
                        daemonLog("  🛑 SL HIT: {$evSym} {$evDir} touched stop loss (-1.0R) @ {$ev['exit_price']}");
                    } elseif ($evType === 'INVALIDATED') {
                        daemonLog("  ✕ INVALIDATED: {$evSym} {$ev['details']}");
                    }
                }
            }

        } catch (Throwable $e) {
            daemonLog("⚠️ [CADENCE B ERROR] " . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // CADENCE A: 60-Second New Pattern Scanner
    // -------------------------------------------------------------------------
    if (($now - $lastRunA) >= $cadenceAInterval) {
        $lastRunA = time();

        try {
            // Check high-impact news lockout
            $lockout = $newsFilter->checkNewsLockout();
            if ($lockout['lockout']) {
                $eventTitle = $lockout['event']['title'] ?? 'High-Impact USD Event';
                $minsRemaining = $lockout['mins_remaining'] ?? 0;
                daemonLog("[CADENCE A] 🚨 NEWS LOCKOUT ACTIVE: Scanner paused for {$eventTitle} ({$minsRemaining}m remaining).");
            } else {
                echo "\n-------------------------------------------------------------------------------\n";
                daemonLog("[CADENCE A] 🔍 Running 60-second multi-pair SMC market structure scan...");
                $scanStart = microtime(true);
                $scanReport = $processor->runScan(false);
                $scanDuration = round(microtime(true) - $scanStart, 2);

                $newCount = $scanReport['new_signals_detected'] ?? 0;
                $updatedCount = $scanReport['signals_updated'] ?? 0;
                $combos = $scanReport['combinations_scanned'] ?? 0;

                daemonLog("[CADENCE A] ✅ Scan complete in {$scanDuration}s | Combos: {$combos} | New Setups: +{$newCount} | Updated: {$updatedCount}");

                if (!empty($scanReport['errors'])) {
                    foreach ($scanReport['errors'] as $err) {
                        daemonLog("  ⚠️ [SCAN WARNING] {$err}");
                    }
                }
                echo "-------------------------------------------------------------------------------\n\n";
            }
        } catch (Throwable $e) {
            daemonLog("⚠️ [CADENCE A ERROR] " . $e->getMessage());
        }
    }

    // Sleep 1 second for precision loop timing without CPU hogging
    sleep(1);
}

