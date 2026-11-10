<?php
/**
 * Binance SMC Trading Bot - Asynchronous Non-Blocking Scanner Trigger Endpoint
 * Spawns the background scanner cron process in a detached worker on Windows/Linux,
 * returning immediately (<20ms) with JSON status to prevent HTTP timeouts.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

try {
    $phpPath = 'C:\\wamp64\\bin\\php\\php8.2.30\\php.exe';
    if (!file_exists($phpPath)) {
        $phpPath = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'php';
    }

    $scriptPath = realpath(__DIR__ . '/../cron/scan_cron.php') ?: 'C:\\wamp64\\www\\Trading_bot\\cron\\scan_cron.php';

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows background detached process execution via start /B
        $cmd = "start /B \"\" \"{$phpPath}\" \"{$scriptPath}\" > NUL 2>&1";
        pclose(popen($cmd, "r"));
    } else {
        // POSIX background execution
        $cmd = "\"{$phpPath}\" \"{$scriptPath}\" > /dev/null 2>&1 &";
        exec($cmd);
    }

    echo json_encode([
        'success'   => true,
        'message'   => 'Scanner initiated in background. Telemetry will update automatically.',
        'timestamp' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_SLASHES);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Failed to initiate background scan: ' . $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

