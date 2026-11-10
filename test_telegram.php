<?php
/**
 * Binance SMC Trading Bot - Telegram Settings & Live Verification Utility
 * Configure credentials in bot_settings and dispatch test alerts.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/engine/telegram_notifier.php';

$isCli = (php_sapi_name() === 'cli');
$actionMessage = null;
$actionSuccess = null;

// Handle AJAX and Form Submissions (Supports both AJAX SPA and standard POST)
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
    || isset($_REQUEST['ajax']) 
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

// AJAX Get Dispatched Logs Endpoint
if (!$isCli && isset($_GET['action']) && $_GET['action'] === 'get_dispatched_logs') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo = getDbConnection(true);
        $stmt = $pdo->query("
            SELECT id, symbol, timeframe, direction, signal_type, telegram_message_id, created_at, status, outcome, pnl_r
            FROM `smc_signals`
            WHERE `telegram_message_id` IS NOT NULL
            ORDER BY `id` DESC
            LIMIT 10
        ");
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'logs' => $logs]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage(), 'logs' => []]);
    }
    exit(0);
}

// AJAX Check Telegram Latency Endpoint
if (!$isCli && isset($_GET['action']) && $_GET['action'] === 'check_latency') {
    header('Content-Type: application/json; charset=utf-8');
    $t0 = microtime(true);
    $ch = curl_init('https://api.telegram.org');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_NOBODY         => true,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $latencyMs = round((microtime(true) - $t0) * 1000);
    echo json_encode([
        'success'    => empty($err),
        'latency_ms' => $latencyMs,
        'error'      => $err ?: null,
    ]);
    exit(0);
}

if (!$isCli && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        $token = trim($_POST['telegram_token'] ?? '');
        $chatId = trim($_POST['telegram_chat_id'] ?? '');

        try {
            $pdo = getDbConnection(true);
            $stmt = $pdo->prepare("
                INSERT INTO `bot_settings` (`setting_key`, `setting_value`)
                VALUES (:key, :val)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`)
            ");

            $stmt->execute([':key' => 'telegram_token', ':val' => $token]);
            $stmt->execute([':key' => 'telegram_chat_id', ':val' => $chatId]);

            $actionSuccess = true;
            $actionMessage = "Telegram credentials saved successfully to bot_settings table!";
        } catch (Throwable $e) {
            $actionSuccess = false;
            $actionMessage = "Failed to save settings: " . $e->getMessage();
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $actionSuccess,
                'message' => $actionMessage,
                'configured' => (!empty($token) && !empty($chatId))
            ]);
            exit(0);
        }

    } elseif ($action === 'test_ping') {
        try {
            $notifier = new TelegramNotifier();
            $res = $notifier->sendTestPing();
            $actionSuccess = $res['success'];
            $actionMessage = $res['message'];
        } catch (Throwable $e) {
            $actionSuccess = false;
            $actionMessage = "Ping Exception: " . $e->getMessage();
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => $actionSuccess,
                'message' => $actionMessage,
            ]);
            exit(0);
        }
    }
}

// Load Current Settings
$currentSettings = [];
try {
    $pdo = getDbConnection(true);
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM bot_settings WHERE setting_key IN ('telegram_token', 'telegram_chat_id')");
    $currentSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

$tokenVal = $currentSettings['telegram_token'] ?? '';
$chatIdVal = $currentSettings['telegram_chat_id'] ?? '';
$isConfigured = !empty($tokenVal) && !empty($chatIdVal);

// CLI Mode
if ($isCli) {
    echo PHP_EOL . "=== TELEGRAM NOTIFIER CONFIGURATION & TEST ===" . PHP_EOL;
    echo "Bot Token: " . (!empty($tokenVal) ? substr($tokenVal, 0, 8) . "..." : "(empty)") . PHP_EOL;
    echo "Chat ID:   " . (!empty($chatIdVal) ? $chatIdVal : "(empty)") . PHP_EOL;
    echo "Status:    " . ($isConfigured ? "Configured" : "Not Configured") . PHP_EOL . PHP_EOL;

    if ($isConfigured) {
        echo "Dispatching test alert to Telegram..." . PHP_EOL;
        $notifier = new TelegramNotifier();
        $res = $notifier->sendTestPing();
        if ($res['success']) {
            echo "\033[32m[SUCCESS]\033[0m " . $res['message'] . PHP_EOL;
        } else {
            echo "\033[31m[ERROR]\033[0m " . $res['message'] . PHP_EOL;
        }
    } else {
        echo "[INFO] To configure Telegram, access: http://localhost/Trading_bot/test_telegram.php" . PHP_EOL;
    }
    exit(0);
}

// Web Browser Mode Output
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telegram Notifier - Binance SMC Bot</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, monospace, sans-serif;
            background-color: #0b0e14;
            color: #e6edf3;
            padding: 30px 20px;
        }
        .container { max-width: 860px; margin: 0 auto; }
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 20px;
            border-bottom: 1px solid #242c3d;
            margin-bottom: 24px;
        }
        .header h1 { font-size: 22px; color: #f0b90b; }
        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .badge-success { background: rgba(14, 203, 129, 0.15); color: #0ecb81; border: 1px solid #0ecb81; }
        .badge-warning { background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid #f59e0b; }

        .card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 10px;
            padding: 24px;
            margin-bottom: 24px;
        }
        .card h2 {
            font-size: 16px;
            color: #8b949e;
            margin-bottom: 18px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 18px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            color: #8b949e;
            font-weight: 600;
        }
        .form-group input {
            width: 100%;
            padding: 12px 14px;
            background: #0b0e14;
            border: 1px solid #242c3d;
            border-radius: 6px;
            color: #f8fafc;
            font-family: monospace;
            font-size: 14px;
        }
        .form-group input:focus {
            outline: none;
            border-color: #38bdf8;
        }
        .form-group .help-text {
            font-size: 12px;
            color: #8b949e;
            margin-top: 6px;
        }

        .btn {
            background: #f0b90b;
            color: #0b0e14;
            padding: 11px 20px;
            border-radius: 6px;
            border: none;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            transition: opacity 0.2s;
            text-decoration: none;
            display: inline-block;
        }
        .btn:hover { opacity: 0.9; }
        .btn-telegram {
            background: #229ED9;
            color: #fff;
        }
        .btn-secondary {
            background: #242c3d;
            color: #e6edf3;
            margin-left: 8px;
        }

        .alert-box {
            padding: 14px 18px;
            border-radius: 6px;
            font-size: 14px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success { background: rgba(14, 203, 129, 0.15); border: 1px solid #0ecb81; color: #0ecb81; }
        .alert-error { background: rgba(246, 70, 93, 0.15); border: 1px solid #f6465d; color: #f6465d; }

        .guide-box {
            background: rgba(56, 189, 248, 0.08);
            border: 1px solid rgba(56, 189, 248, 0.2);
            border-radius: 8px;
            padding: 18px;
            font-size: 13px;
            color: #cbd5e1;
            line-height: 1.6;
        }
        .guide-box ol { margin-left: 20px; margin-top: 8px; }
        .guide-box code { background: #0b0e14; padding: 2px 6px; border-radius: 4px; color: #38bdf8; }

        .nav-links {
            margin-top: 20px;
            display: flex;
            gap: 12px;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>Telegram Signal Notifier</h1>
            <p style="font-size: 13px; color: #8b949e; margin-top: 4px;">Real-Time Institutional Futures Alert Dispatcher</p>
            <div style="display: flex; align-items: center; gap: 10px; margin-top: 8px; flex-wrap: wrap;">
                <span style="font-size: 13px; color: #cbd5e1; display: flex; align-items: center; gap: 6px; font-family: monospace; background: #151a23; padding: 4px 10px; border-radius: 6px; border: 1px solid #242c3d;">
                    🇱🇰 <span style="color:#8b949e;">Colombo Time:</span> <b id="colombo-clock"><?php echo date('Y-m-d H:i:s'); ?></b>
                </span>
                <span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;padding:4px 10px;border-radius:20px;font-size:11px;display:flex;align-items:center;gap:6px;">
                    <span class="pulse-dot active" id="heartbeatDot" style="width:7px;height:7px;"></span>
                    <span id="heartbeatTitle">LIVE TELEMETRY STREAMING</span>
                </span>
                <span id="tg-latency-badge" class="badge" style="background: rgba(56,189,248,0.15); border: 1px solid #38bdf8; color: #38bdf8; font-family: monospace; font-size: 11px;">
                    ⚡ Latency: Measuring...
                </span>
            </div>
        </div>
        <div>
            <span id="config-status-badge" class="badge <?php echo $isConfigured ? 'badge-success' : 'badge-warning'; ?>">
                <?php echo $isConfigured ? '✓ Alerts Configured' : '● Setup Incomplete'; ?>
            </span>
        </div>
    </div>

    <?php if ($actionMessage): ?>
        <div class="alert-box <?php echo $actionSuccess ? 'alert-success' : 'alert-error'; ?>">
            <?php echo htmlspecialchars($actionMessage); ?>
        </div>
    <?php endif; ?>

    <div id="ajaxAlertBox" style="display: none;" class="alert-box"></div>

    <!-- Configuration Card -->
    <div class="card">
        <h2>Telegram Bot Credentials</h2>
        <form id="telegramCredentialsForm" onsubmit="event.preventDefault(); saveCredentialsAjax();">
            <input type="hidden" name="action" value="save_settings">
            
            <div class="form-group">
                <label for="telegram_token">Telegram Bot Token (HTTP API)</label>
                <input type="text" id="telegram_token" name="telegram_token"
                       placeholder="e.g. 123456789:ABCdefGHIjklMNOpqrSTUvwxYZ"
                       value="<?php echo htmlspecialchars($tokenVal); ?>" required>
                <div class="help-text">Obtained by sending <code>/newbot</code> to <b>@BotFather</b> on Telegram.</div>
            </div>

            <div class="form-group">
                <label for="telegram_chat_id">Telegram Chat ID / Channel ID</label>
                <input type="text" id="telegram_chat_id" name="telegram_chat_id"
                       placeholder="e.g. 987654321 or -100123456789"
                       value="<?php echo htmlspecialchars($chatIdVal); ?>" required>
                <div class="help-text">Your user ID or channel ID. Message <b>@userinfobot</b> on Telegram to find your chat ID.</div>
            </div>

            <div style="display: flex; gap: 12px; align-items: center; margin-top: 22px;">
                <button type="submit" id="btn-save-creds" class="btn">&#x1F4BE; Save Credentials</button>
            </div>
        </form>
    </div>

    <!-- Live Test Ping Card -->
    <div class="card" id="testPingCard" style="<?php echo $isConfigured ? '' : 'display: none;'; ?>">
        <h2>Live Alert Dispatch Test</h2>
        <p style="font-size: 14px; color: #8b949e; margin-bottom: 16px;">
            Send a sample test notification right now to verify that your Telegram bot can communicate with your phone or channel without issues.
        </p>
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <button type="button" id="btn-send-ping" class="btn btn-telegram" onclick="sendTestPingAjax()">
                ✉️ Send Test Telegram Message
            </button>
            <span id="ping-spinner" style="display: none; font-size: 13px; color: #38bdf8;">
                <span class="pulse-dot active" style="width: 8px; height: 8px; display: inline-block;"></span> Dispatching alert to Telegram API...
            </span>
        </div>
    </div>

    <!-- Live Real-Time Dispatched Alerts Log Card -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
            <h2 style="margin: 0; color: #f8fafc; font-size: 15px;">📡 Live Dispatched Telegram Alerts (Auto-Sync: 3s)</h2>
            <span style="font-size: 12px; color: #8b949e;">Recent SMC Signals Linked via <code>telegram_message_id</code></span>
        </div>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 13px; font-family: monospace;">
                <thead>
                    <tr style="border-bottom: 1px solid #242c3d; color: #8b949e; text-align: left; background: rgba(0,0,0,0.2);">
                        <th style="padding: 10px 12px;">Signal Time</th>
                        <th style="padding: 10px 12px;">Pair</th>
                        <th style="padding: 10px 12px; text-align: center;">Dir</th>
                        <th style="padding: 10px 12px;">Pattern</th>
                        <th style="padding: 10px 12px; text-align: center;">TG Message ID</th>
                        <th style="padding: 10px 12px; text-align: center;">Status</th>
                        <th style="padding: 10px 12px; text-align: center;">Outcome</th>
                    </tr>
                </thead>
                <tbody id="dispatchedLogBody">
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 20px; color: #8b949e;">Connecting to live alert stream...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Step-by-Step Setup Guide -->
    <div class="card">
        <h2>Quick Setup Instructions</h2>
        <div class="guide-box">
            <strong>How to create and connect your Telegram Bot:</strong>
            <ol>
                <li>Open Telegram and search for <b>@BotFather</b>.</li>
                <li>Send <code>/newbot</code> and follow instructions to name your bot. Copy the generated API Token.</li>
                <li>Search for <b>@userinfobot</b> in Telegram, click Start, and note your numeric <b>Id</b> (Chat ID).</li>
                <li><b>Crucial step:</b> Open a direct chat with your new bot and click <b>Start</b> (or send it any message) so it has permission to message you.</li>
                <li>Paste your Token and Chat ID above, save, and click <b>Send Test Telegram Message</b>.</li>
            </ol>
        </div>
    </div>

    <div class="nav-links">
        <a href="index.php" class="btn btn-secondary">&larr; Return to Dashboard</a>
        <a href="test_smc.php" class="btn btn-secondary">&#x26A1; SMC Detector</a>
    </div>
</div>

<script src="assets/js/live_core.js"></script>
<script>
// SPA Engine for test_telegram.php
function showAjaxAlert(msg, isSuccess) {
    const box = document.getElementById('ajaxAlertBox');
    if (!box) return;
    box.className = 'alert-box ' + (isSuccess ? 'alert-success' : 'alert-error');
    box.textContent = msg;
    box.style.display = 'flex';
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// 1. Asynchronous Save Credentials
async function saveCredentialsAjax() {
    const form = document.getElementById('telegramCredentialsForm');
    const btn = document.getElementById('btn-save-creds');
    if (!form || !btn) return;

    btn.disabled = true;
    btn.textContent = 'Saving...';

    const formData = new FormData(form);
    formData.append('action', 'save_settings');
    formData.append('ajax', '1');

    try {
        const resp = await fetch('test_telegram.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await resp.json();
        showAjaxAlert(data.message, data.success);

        if (data.success && data.configured) {
            const badge = document.getElementById('config-status-badge');
            if (badge) {
                badge.className = 'badge badge-success';
                badge.textContent = '✓ Alerts Configured';
            }
            const pingCard = document.getElementById('testPingCard');
            if (pingCard) {
                pingCard.style.display = 'block';
            }
        }
    } catch (e) {
        showAjaxAlert('Network error saving settings: ' + e.message, false);
    } finally {
        btn.disabled = false;
        btn.innerHTML = '💾 Save Credentials';
    }
}

// 2. Asynchronous Send Test Ping
async function sendTestPingAjax() {
    const btn = document.getElementById('btn-send-ping');
    const spinner = document.getElementById('ping-spinner');
    if (btn) btn.disabled = true;
    if (spinner) spinner.style.display = 'inline-flex';

    const formData = new FormData();
    formData.append('action', 'test_ping');
    formData.append('ajax', '1');

    try {
        const resp = await fetch('test_telegram.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await resp.json();
        showAjaxAlert(data.message, data.success);

        // Immediately refresh dispatched logs
        fetchDispatchedLogs();
    } catch (e) {
        showAjaxAlert('Error dispatching test message: ' + e.message, false);
    } finally {
        if (btn) btn.disabled = false;
        if (spinner) spinner.style.display = 'none';
    }
}

// 3. Live Connection Latency Checker
async function checkTelegramLatency() {
    const badge = document.getElementById('tg-latency-badge');
    if (!badge) return;

    try {
        const resp = await fetch('test_telegram.php?action=check_latency&ajax=1&t=' + Date.now());
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        const data = await resp.json();

        if (data.success) {
            const ms = data.latency_ms;
            badge.style.color = (ms < 400 ? '#0ecb81' : (ms < 1000 ? '#f0b90b' : '#f6465d'));
            badge.style.borderColor = badge.style.color;
            badge.textContent = `⚡ Telegram API: ${ms}ms (${ms < 400 ? 'Optimal' : 'Normal'})`;
        } else {
            badge.style.color = '#f6465d';
            badge.textContent = '⚡ Telegram API: Unreachable';
        }
    } catch (e) {
        badge.textContent = '⚡ Telegram API: Checking...';
    }
}

// 4. Live Dispatched Alerts Log Poller (Every 3 seconds)
let isFetchingLogs = false;
async function fetchDispatchedLogs() {
    if (isFetchingLogs) return;
    isFetchingLogs = true;

    try {
        const resp = await fetch('test_telegram.php?action=get_dispatched_logs&ajax=1&t=' + Date.now());
        if (!resp.ok) return;
        const data = await resp.json();

        if (data.success && Array.isArray(data.logs)) {
            const tbody = document.getElementById('dispatchedLogBody');
            if (!tbody) return;

            if (data.logs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 24px; color: #8b949e;">No Telegram alerts dispatched yet. Send a test alert or wait for high-conviction signals!</td></tr>';
                return;
            }

            let html = '';
            data.logs.forEach(l => {
                const isLong = (l.direction === 'LONG');
                const dirBadge = isLong
                    ? '<span class="badge" style="background:rgba(14,203,129,0.15);color:#0ecb81;border:1px solid #0ecb81;">LONG</span>'
                    : '<span class="badge" style="background:rgba(246,70,93,0.15);color:#f6465d;border:1px solid #f6465d;">SHORT</span>';

                let outBadge = '<span class="badge" style="background:rgba(139,148,158,0.15);color:#8b949e;">NONE</span>';
                if (l.outcome === 'TP1_HIT') outBadge = '<span class="badge" style="background:rgba(14,203,129,0.2);color:#0ecb81;border:1px solid #0ecb81;">● TP1 HIT (+2.0R)</span>';
                else if (l.outcome === 'TP2_HIT') outBadge = '<span class="badge" style="background:rgba(14,203,129,0.2);color:#0ecb81;border:1px solid #0ecb81;">● TP2 HIT (+3.0R)</span>';
                else if (l.outcome === 'SL_HIT') outBadge = '<span class="badge" style="background:rgba(246,70,93,0.2);color:#f6465d;border:1px solid #f6465d;">● SL HIT (-1.0R)</span>';
                else if (l.outcome === 'ACTIVE') outBadge = '<span class="badge" style="background:rgba(240,185,11,0.2);color:#f0b90b;border:1px solid #f0b90b;">● IN TRADE</span>';

                const statusClass = (l.status === 'TRIGGERED') ? '#38bdf8' : (l.status === 'PENDING' ? '#f0b90b' : '#8b949e');

                html += `
                    <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                        <td style="padding: 10px 12px; color: #cbd5e1;">${l.created_at}</td>
                        <td style="padding: 10px 12px; font-weight: 700; color: #f8fafc;">${l.symbol} <span style="font-size: 11px; color: #8b949e;">${l.timeframe}</span></td>
                        <td style="padding: 10px 12px; text-align: center;">${dirBadge}</td>
                        <td style="padding: 10px 12px;"><code>${l.signal_type}</code></td>
                        <td style="padding: 10px 12px; text-align: center;">
                            <span class="badge" style="background: rgba(34,158,217,0.18); border: 1px solid #229ED9; color: #38bdf8; font-weight: 700;">
                                ✉️ #${l.telegram_message_id}
                            </span>
                        </td>
                        <td style="padding: 10px 12px; text-align: center; color: ${statusClass}; font-weight: 600;">${l.status}</td>
                        <td style="padding: 10px 12px; text-align: center;">${outBadge}</td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
        }
    } catch (e) {
    } finally {
        isFetchingLogs = false;
    }
}

// Initial calls and recurring intervals
document.addEventListener('DOMContentLoaded', function() {
    checkTelegramLatency();
    setInterval(checkTelegramLatency, 15000);

    fetchDispatchedLogs();
    setInterval(fetchDispatchedLogs, 3000);
});
</script>
</body>

</html>

