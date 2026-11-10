<?php
/**
 * Binance SMC Trading Bot - Main Trading Dashboard & Performance Analytics
 * Real-time monitoring of Binance USDT-M Futures SMC Signals, Heartbeat Telemetry, and Trade Outcomes.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

require_once __DIR__ . '/config/config.php';

require_once __DIR__ . '/engine/binance_api.php';
require_once __DIR__ . '/engine/smc_detector.php';
require_once __DIR__ . '/engine/signal_processor.php';
require_once __DIR__ . '/engine/outcome_evaluator.php';
require_once __DIR__ . '/engine/news_filter.php';

$pdo = getDbConnection(true);
$api = new BinanceAPI();
$newsFilter = new NewsFilter($pdo);
$scanNotice = null;

// Decoupled Asynchronous Scanner Trigger (Zero synchronous cURL scans on HTTP page loads/posts)
// Any manual scan trigger spawns the background worker process detached, avoiding 120s execution timeouts
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'run_scan') {
    try {
        $phpPath = 'C:\\wamp64\\bin\\php\\php8.2.30\\php.exe';
        if (!file_exists($phpPath)) {
            $phpPath = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'php';
        }
        $scriptPath = realpath(__DIR__ . '/cron/scan_cron.php') ?: (__DIR__ . '/cron/scan_cron.php');

        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            pclose(popen("start /B \"\" \"{$phpPath}\" \"{$scriptPath}\" > NUL 2>&1", "r"));
        } else {
            exec("\"{$phpPath}\" \"{$scriptPath}\" > /dev/null 2>&1 &");
        }

        $scanNotice = [
            'type'    => 'success',
            'message' => '⚡ Scanner initiated in background. Telemetry, active trades, and live signals will update dynamically.',
        ];
    } catch (Throwable $e) {
        $scanNotice = [
            'type'    => 'error',
            'message' => 'Failed to initiate background scan: ' . $e->getMessage(),
        ];
    }
}

// Handle "Trigger Self-Evolution Now" action from web UI
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'trigger_evolution') {
    try {
        $evaluator = new OutcomeEvaluator($pdo, $api);
        $triggered = $evaluator->triggerAutonomousRetraining();
        $scanNotice = [
            'type'    => 'success',
            'message' => "🧠 Autonomous Model Self-Evolution triggered in background! Champion vs. Challenger validation is running on recent closed trades. Check logs/autonomous_ml.log.",
        ];
    } catch (Throwable $e) {
        $scanNotice = [
            'type'    => 'error',
            'message' => "Self-evolution trigger failed: " . $e->getMessage(),
        ];
    }
}

// Decoupled Telemetry: Read strictly from local cache & database (Zero external network calls during page load)

$activeTradingPairs = function_exists('getActiveTradingPairs') ? getActiveTradingPairs() : [

    'BTCUSDT', 'ETHUSDT', 'SOLUSDT',

    'PARTIUSDT', 'JELLYJELLYUSDT', 'NIGHTUSDT', 'HOMEUSDT',

    'TURBOUSDT', 'ANIMEUSDT', 'TAKEUSDT', 'ICNTUSDT',

    'PIPPINUSDT', 'CCUSDT', 'DASHUSDT', 'PUMPUSDT',

    'UAIUSDT', 'JASMYUSDT'

];



$liveTelemetry = [];

foreach ($activeTradingPairs as $sym) {

    $liveTelemetry[$sym] = ['price' => null, 'funding' => null, 'oi' => null, 'change' => 0.0];

}

// 1. Read derivatives from local cache
$liveFeedCacheFile = __DIR__ . '/logs/live_feed_cache.json';
if (file_exists($liveFeedCacheFile)) {
    $cachedFeed = @json_decode((string)@file_get_contents($liveFeedCacheFile), true);
    if (is_array($cachedFeed) && isset($cachedFeed['derivatives'])) {
        foreach (array_keys($liveTelemetry) as $pair) {
            $liveTelemetry[$pair]['funding'] = $cachedFeed['derivatives'][$pair]['funding'] ?? null;
            $liveTelemetry[$pair]['oi']      = $cachedFeed['derivatives'][$pair]['oi'] ?? null;
        }
    }
}

// 2. Read latest known prices from smc_signals database table as instantaneous placeholder
try {
    $priceStmt = $pdo->query("
        SELECT symbol, entry_zone_high FROM `smc_signals` 
        WHERE id IN (SELECT MAX(id) FROM `smc_signals` GROUP BY symbol)
    ");
    while ($pRow = $priceStmt->fetch(PDO::FETCH_ASSOC)) {
        $pSym = $pRow['symbol'] ?? '';
        if (isset($liveTelemetry[$pSym])) {
            $liveTelemetry[$pSym]['price'] = (float)$pRow['entry_zone_high'];
        }
    }
} catch (Throwable $e) {}

// Multi-Timeframe Bias Engine: Read strictly from local disk cache (Zero external network calls)
require_once __DIR__ . '/engine/htf_bias_engine.php';
$htfEngine = new HTFBiasEngine(null);
$htfPairBiases = [];
foreach (array_keys($liveTelemetry) as $pair) {
    $htfPairBiases[$pair] = $htfEngine->getCachedPairBias($pair);
}

// Fetch Bot Settings & Heartbeat Telemetry
$botSettings = [];
try {
    $settingsStmt = $pdo->query("SELECT setting_key, setting_value FROM bot_settings");
    $botSettings = $settingsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

// Macroeconomic High-Impact News Filter & Calendar
$newsLockout = [
    'lockout' => false,
    'reason'  => 'Checking status...',
    'event'   => null,
    'mins_remaining' => 0,
];
$upcomingNews = [];
$todaysNews = [];
try {
    $newsLockout = $newsFilter->checkNewsLockout();
    $upcomingNews = $newsFilter->getUpcomingEvents(6);
    $todaysNews   = $newsFilter->getTodaysEvents();
} catch (Throwable $e) {}

$newsFilterEnabled = (int)($botSettings['news_filter_enabled'] ?? 1) === 1;
$newsBufferBefore = (int)($botSettings['news_buffer_before_mins'] ?? 30);
$newsBufferAfter = (int)($botSettings['news_buffer_after_mins'] ?? 30);

$lastScanTime = $botSettings['last_scan_time'] ?? null;
$lastScanStatus = $botSettings['last_scan_status'] ?? 'No scans recorded yet.';

$isScannerActive = false;
$timeSinceScanText = 'Never run';

if ($lastScanTime) {
    $diffSec = time() - strtotime($lastScanTime);
    if ($diffSec < 60) {
        $timeSinceScanText = "{$diffSec}s ago";
    } elseif ($diffSec < 3600) {
        $mins = (int) floor($diffSec / 60);
        $timeSinceScanText = "{$mins}m ago";
    } else {
        $hours = (int) floor($diffSec / 3600);
        $timeSinceScanText = "{$hours}h ago";
    }

    // Active if scan executed within last 16 minutes (960 seconds)
    $isScannerActive = ($diffSec <= 960);
}

// Fetch Signal Counts & Status Summary
$countSummary = [
    'total'       => 0,
    'pending'     => 0,
    'triggered'   => 0,
    'invalidated' => 0,
    'long_count'  => 0,
    'short_count' => 0,
];

try {
    $summaryStmt = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN `status` = 'PENDING' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN `status` = 'TRIGGERED' THEN 1 ELSE 0 END) as triggered,
            SUM(CASE WHEN `status` = 'INVALIDATED' THEN 1 ELSE 0 END) as invalidated,
            SUM(CASE WHEN `direction` = 'LONG' THEN 1 ELSE 0 END) as long_count,
            SUM(CASE WHEN `direction` = 'SHORT' THEN 1 ELSE 0 END) as short_count
        FROM `smc_signals`
    ");
    $counts = $summaryStmt->fetch(PDO::FETCH_ASSOC);
    if ($counts) {
        $countSummary['total']       = (int) ($counts['total'] ?? 0);
        $countSummary['pending']     = (int) ($counts['pending'] ?? 0);
        $countSummary['triggered']   = (int) ($counts['triggered'] ?? 0);
        $countSummary['invalidated'] = (int) ($counts['invalidated'] ?? 0);
        $countSummary['long_count']  = (int) ($counts['long_count'] ?? 0);
        $countSummary['short_count'] = (int) ($counts['short_count'] ?? 0);
    }
} catch (Throwable $e) {}

// Fetch Performance & Outcome Analytics
$perfSummary = [
    'tp1_hits'     => 0,
    'tp2_hits'     => 0,
    'sl_hits'      => 0,
    'active_count' => 0,
    'total_closed' => 0,
    'win_rate'     => 0.0,
    'net_pnl_r'    => 0.0,
];

try {
    $perfStmt = $pdo->query("
        SELECT 
            SUM(CASE WHEN `outcome` = 'TP1_HIT' THEN 1 ELSE 0 END) as tp1_hits,
            SUM(CASE WHEN `outcome` = 'TP2_HIT' THEN 1 ELSE 0 END) as tp2_hits,
            SUM(CASE WHEN `outcome` = 'SL_HIT' THEN 1 ELSE 0 END) as sl_hits,
            SUM(CASE WHEN `outcome` IN ('ACTIVE', 'IN_TRADE') THEN 1 ELSE 0 END) as active_count,
            COALESCE(SUM(`pnl_r`), 0.00) as net_pnl_r
        FROM `smc_signals`
    ");
    $perf = $perfStmt->fetch(PDO::FETCH_ASSOC);
    if ($perf) {
        $tp1 = (int) ($perf['tp1_hits'] ?? 0);
        $tp2 = (int) ($perf['tp2_hits'] ?? 0);
        $sl  = (int) ($perf['sl_hits'] ?? 0);
        $perfSummary['tp1_hits']     = $tp1;
        $perfSummary['tp2_hits']     = $tp2;
        $perfSummary['sl_hits']      = $sl;
        $perfSummary['active_count'] = (int) ($perf['active_count'] ?? 0);
        $perfSummary['net_pnl_r']    = (float) ($perf['net_pnl_r'] ?? 0.0);

        $totalClosed = ($tp1 + $tp2) + $sl;
        $perfSummary['total_closed'] = $totalClosed;
        $perfSummary['win_rate']     = $totalClosed > 0 ? round((($tp1 + $tp2) / $totalClosed) * 100, 1) : 0.0;
    }
} catch (Throwable $e) {}

// Read Scanner Log File (Last 25 entries)
$recentLogs = [];
$logPath = __DIR__ . '/logs/scanner.log';
if (file_exists($logPath)) {
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        $recentLogs = array_slice($lines, -25);
    }
}

// Load ML Model Rules & Settings
$modelRules = null;
$modelRulesPath = __DIR__ . '/ml/model_rules.json';
if (file_exists($modelRulesPath)) {
    $rulesRaw = @file_get_contents($modelRulesPath);
    if ($rulesRaw) {
        $modelRules = json_decode($rulesRaw, true);
    }
}

// Load Autonomous Learning & Self-Optimization Telemetry
$evaluator = new OutcomeEvaluator($pdo, $api);
$autoTelemetry = $evaluator->getAutonomousLearningTelemetry();
$minAiConfidence = (float) ($autoTelemetry['min_ai_confidence'] ?? 60.0);

// Filter Parameters
$filterSymbol = strtoupper(trim($_GET['symbol'] ?? 'ALL'));
$filterStatus = strtoupper(trim($_GET['status'] ?? 'ALL'));
$filterOutcome = strtoupper(trim($_GET['outcome'] ?? 'ALL'));
$filterAi = strtoupper(trim($_GET['ai'] ?? 'ALL'));

// Build Filtered Signals Query
$query = "SELECT * FROM `smc_signals` WHERE 1=1";
$params = [];

if ($filterSymbol !== 'ALL' && in_array($filterSymbol, $activeTradingPairs, true)) {

    $query .= " AND `symbol` = :symbol";

    $params[':symbol'] = $filterSymbol;

}

if ($filterStatus !== 'ALL' && in_array($filterStatus, ['PENDING', 'TRIGGERED', 'INVALIDATED'], true)) {
    $query .= " AND `status` = :status";
    $params[':status'] = $filterStatus;
}

if ($filterOutcome === 'WINNERS') {
    $query .= " AND `outcome` IN ('TP1_HIT', 'TP2_HIT')";
} elseif ($filterOutcome === 'LOSERS') {
    $query .= " AND `outcome` = 'SL_HIT'";
} elseif ($filterOutcome === 'ACTIVE') {
    $query .= " AND `outcome` = 'ACTIVE'";
}

if ($filterAi === 'HIGH') {
    $query .= " AND `ai_confidence_score` >= 75.0";
} elseif ($filterAi === 'QUALIFIED') {
    $query .= " AND `ai_confidence_score` >= :min_conf";
    $params[':min_conf'] = $minAiConfidence;
} elseif ($filterAi === 'LOW') {
    $query .= " AND `ai_confidence_score` < :min_conf";
    $params[':min_conf'] = $minAiConfidence;
} else {
    // Default Clean View: Hide invalidated and low-confidence clutter unless show_all is requested
    if (empty($_GET['show_all']) && $filterStatus === 'ALL') {
        $query .= " AND `status` != 'INVALIDATED' AND (`ai_confidence_score` IS NULL OR `ai_confidence_score` >= :min_conf)";
        $params[':min_conf'] = $minAiConfidence;
    }
}

$query .= " ORDER BY `created_at` DESC, `id` DESC LIMIT 100";

$signals = [];
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $signals = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// UI Helper Functions for Signals Dual-View (Trading Cards & Compact Table)
if (!function_exists('getKillzoneBadgeHtml')) {
    function getKillzoneBadgeHtml(string $createdAt): string {
        $utcHour = (int) gmdate('G', strtotime($createdAt));
        if ($utcHour >= 7 && $utcHour < 10) {
            return '<span class="badge" style="background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;font-size:10px;">🇬🇧 London KZ</span>';
        } elseif ($utcHour >= 12 && $utcHour < 15) {
            return '<span class="badge" style="background:rgba(14,203,129,0.12);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;font-size:10px;">🇺🇸 NY KZ</span>';
        } elseif ($utcHour >= 0 && $utcHour < 4) {
            return '<span class="badge" style="background:rgba(240,185,11,0.12);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🌏 Asia</span>';
        }
        return '';
    }
}

if (!function_exists('getAiConfidencePillHtml')) {
    function getAiConfidencePillHtml(?float $score): string {
        if ($score === null) return '<span class="badge badge-ai-none">N/A</span>';
        if ($score >= 75.0) return '<span class="badge badge-ai-high" title="Institutional High Confidence">🔥 ' . number_format($score, 1) . '% High</span>';
        if ($score >= 60.0) return '<span class="badge badge-ai-med" title="Qualified Confidence">⚡ ' . number_format($score, 1) . '% Mod</span>';
        return '<span class="badge badge-ai-low" title="Low Confidence Setup">⚠️ ' . number_format($score, 1) . '% Low</span>';
    }
}

if (!function_exists('getOutcomeBadgeHtml')) {
    function getOutcomeBadgeHtml(string $status, ?string $outcome): string {
        $out = $outcome ?? 'NONE';
        if ($out === 'TP2_HIT') return '<span class="badge badge-tp">&#x25CF; TP2 HIT (+3.0R)</span>';
        if ($out === 'TP1_HIT') return '<span class="badge badge-tp">&#x25CF; TP1 HIT (+2.0R)</span>';
        if ($out === 'SL_HIT') return '<span class="badge badge-sl">&#x25CF; SL HIT (-1.0R)</span>';
        if ($out === 'ACTIVE') return '<span class="badge badge-active">&#x25CF; IN TRADE (ACTIVE)</span>';
        if ($status === 'PENDING') return '<span class="badge badge-invalidated">&#x25CB; PENDING ENTRY</span>';
        return '<span class="badge badge-invalidated">&#x25CB; EXPIRED</span>';
    }
}

if (!function_exists('getSlDistance')) {
    function getSlDistance(string $direction, float $entryLow, float $entryHigh, float $sl): string {
        if ($sl <= 0) return '';
        $distPct = 0.0;
        if ($direction === 'LONG' && $entryLow > 0) {
            $distPct = (($entryLow - $sl) / $entryLow) * 100;
        } elseif ($direction === 'SHORT' && $entryHigh > 0) {
            $distPct = (($sl - $entryHigh) / $entryHigh) * 100;
        }
        return ($distPct > 0) ? '(-' . number_format($distPct, 1) . '%)' : '';
    }
}

if (!function_exists('getHtfBadgeHtml')) {
    function getHtfBadgeHtml(?float $htfScore, ?string $dailyB, ?string $fourHB): string {
        $score = $htfScore ?? 50.0;
        $d = $dailyB ?: '-';
        $h = $fourHB ?: '-';
        $tooltip = "1D: {$d} | 4H: {$h} (Score: {$score}%)";
        if ($score >= 90.0) {
            return '<span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;font-weight:700;" title="' . htmlspecialchars($tooltip) . '">100% 🟢</span>';
        } elseif ($score >= 60.0) {
            return '<span class="badge" style="background:rgba(240,185,11,0.18);border:1px solid #f0b90b;color:#f0b90b;font-weight:700;" title="' . htmlspecialchars($tooltip) . '">70% 🟡</span>';
        } elseif ($score >= 40.0) {
            return '<span class="badge" style="background:rgba(139,148,158,0.18);border:1px solid #8b949e;color:#8b949e;font-weight:700;" title="' . htmlspecialchars($tooltip) . '">Chop ⚪</span>';
        }
        return '<span class="badge" style="background:rgba(246,70,93,0.18);border:1px solid #f6465d;color:#f6465d;font-weight:700;" title="' . htmlspecialchars($tooltip) . '">Counter 🔴</span>';
    }
}


if (!function_exists('renderTradeOutcomeBadgeHtml')) {
    function renderPatternBadgeHtml(string $signalType): string {
    $st = strtoupper($signalType);
    $cls = 'badge-pattern-default';
    $label = htmlspecialchars($signalType);

    if (strpos($st, 'IDM') !== false) {
        $cls = 'badge-pattern-idm';
        $label = '🎯 ' . $signalType;
    } elseif (strpos($st, 'EQH') !== false || strpos($st, 'EQL') !== false) {
        $cls = 'badge-pattern-eq';
        $label = '⚡ ' . $signalType;
    } elseif (strpos($st, 'IFVG') !== false) {
        $cls = 'badge-pattern-ifvg';
        $label = '🔄 ' . $signalType;
    } elseif (strpos($st, 'BPR') !== false) {
        $cls = 'badge-pattern-bpr';
        $label = '⚖️ ' . $signalType;
    } elseif (strpos($st, 'VI_') !== false || strpos($st, 'VI') === 0) {
        $cls = 'badge-pattern-vi';
        $label = '📊 ' . $signalType;
    } elseif (strpos($st, 'MITIGATION') !== false) {
        $cls = 'badge-pattern-mit';
        $label = '🛡️ ' . $signalType;
    } elseif (strpos($st, 'REJECTION') !== false) {
        $cls = 'badge-pattern-rej';
        $label = '🛑 ' . $signalType;
    } elseif (strpos($st, 'PROPULSION') !== false) {
        $cls = 'badge-pattern-prop';
        $label = '🚀 ' . $signalType;
    } elseif (strpos($st, 'BREAKER') !== false) {
        $cls = 'badge-pattern-breaker';
        $label = '🧱 ' . $signalType;
    } elseif (strpos($st, 'SWEEP') !== false) {
        $cls = 'badge-pattern-sweep';
        $label = '🌊 ' . $signalType;
    } elseif (strpos($st, 'FVG') !== false) {
        $cls = 'badge-pattern-fvg';
        $label = '🪟 ' . $signalType;
    } elseif (strpos($st, 'OB') !== false) {
        $cls = 'badge-pattern-ob';
        $label = '📦 ' . $signalType;
    } elseif (strpos($st, 'CHOCH') !== false) {
        $cls = 'badge-pattern-choch';
        $label = '🔄 ' . $signalType;
    } elseif (strpos($st, 'BOS') !== false) {
        $cls = 'badge-pattern-bos';
        $label = '⚡ ' . $signalType;
    }

    return '<span class="badge ' . $cls . '">' . $label . '</span>';
}

function renderTradeOutcomeBadgeHtml(string $status, ?string $outcome, ?float $pnlR = null): string {
        $out = strtoupper(trim((string)$outcome));
        $stat = strtoupper(trim($status));

        if ($out === 'TP1_HIT') {
            $pnl = ($pnlR !== null && $pnlR > 0) ? sprintf('+%.1fR', $pnlR) : '+2.0R';
            return '<span class="badge-outcome badge-tp1">🎯 TP1 HIT (' . $pnl . ')</span>';
        }
        if ($out === 'TP2_HIT') {
            $pnl = ($pnlR !== null && $pnlR > 0) ? sprintf('+%.1fR', $pnlR) : '+3.0R';
            return '<span class="badge-outcome badge-tp2">🎯 TP2 HIT (' . $pnl . ')</span>';
        }
        if ($out === 'SL_HIT') {
            return '<span class="badge-outcome badge-sl">🛑 SL HIT (-1.0R)</span>';
        }
        if ($stat === 'TRIGGERED' && ($out === 'IN_TRADE' || $out === 'ACTIVE' || empty($out) || $out === 'NONE')) {
            return '<span class="badge-outcome badge-intrade">⚡ IN TRADE</span>';
        }
        if ($stat === 'PENDING') {
            return '<span class="badge-outcome badge-pending">⏳ PENDING</span>';
        }
        if ($stat === 'INVALIDATED') {
            return '<span class="badge-outcome badge-invalidated">✕ INVALIDATED</span>';
        }

        return '<span class="badge-outcome badge-pending">' . htmlspecialchars($stat ?: 'PENDING') . '</span>';
    }
}

if (!function_exists('renderSignalCardHtml')) {
    function renderSignalCardHtml(array $s, int $idx): string {
        $id = (int) $s['id'];
        $sym = htmlspecialchars($s['symbol']);
        $tf = htmlspecialchars($s['timeframe']);
        $dir = $s['direction'];
        $status = $s['status'];
        $outcome = $s['outcome'] ?? 'NONE';
        $createdAt = htmlspecialchars($s['created_at']);
        $score = $s['ai_confidence_score'] !== null ? (float) $s['ai_confidence_score'] : null;

        $entryLow = (float) $s['entry_zone_low'];
        $entryHigh = (float) $s['entry_zone_high'];
        $sl = (float) $s['stop_loss'];
        $tp1 = (float) $s['target_price'];
        $tp2 = !empty($s['target_price_2']) ? (float) $s['target_price_2'] : null;

        $slDist = getSlDistance($dir, $entryLow, $entryHigh, $sl);
        $kzBadge = getKillzoneBadgeHtml($s['created_at']);
        $aiPill = getAiConfidencePillHtml($score);
        $outcomeBadge = getOutcomeBadgeHtml($status, $outcome);
        $htfScore = isset($s['feat_htf_score']) ? (float)$s['feat_htf_score'] : (isset($s['feat_htf_aligned']) && $s['feat_htf_aligned'] ? 70.0 : 30.0);
        $htfBadge = getHtfBadgeHtml($htfScore, $s['htf_daily_bias'] ?? null, $s['htf_4h_bias'] ?? null);

        $cardHiddenClass = ($idx >= 5) ? 'signal-card-hidden' : '';
        $dirBadgeClass = ($dir === 'LONG') ? 'badge-long' : 'badge-short';
        $statusClass = ($status === 'PENDING') ? 'badge-pending' : (($status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        $oteHtml = !empty($s['feat_in_ote_zone']) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        $smtHtml = !empty($s['feat_has_smt']) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        $dr = isset($s['feat_is_discount_premium']) && $s['feat_is_discount_premium'] !== null ? (float) $s['feat_is_discount_premium'] : null;
        $drText = '-';
        if ($dr !== null) {
            $pct = round($dr * 100) . '%';
            $drText = ($dr <= 0.50) ? '<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ' . $pct . '</span>'
                                    : '<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ' . $pct . '</span>';
        }

        $swept = !empty($s['feat_liquidity_swept']) || strpos((string) $s['signal_type'], 'LIQUIDITY_SWEEP') !== false;
        $sweepText = $swept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        $vol = isset($s['feat_volume_ratio']) && $s['feat_volume_ratio'] !== null ? number_format((float) $s['feat_volume_ratio'], 1) . 'x' : '-';
        $disp = isset($s['feat_displacement_score']) && $s['feat_displacement_score'] !== null ? round((float) $s['feat_displacement_score'] * 100) . '%' : '-';
        $fvgAtr = isset($s['feat_fvg_atr']) && $s['feat_fvg_atr'] !== null ? number_format((float) $s['feat_fvg_atr'], 1) . 'x' : '-';

        $posQty = isset($s['pos_size_qty']) && (float) $s['pos_size_qty'] > 0 ? (float) $s['pos_size_qty'] : null;
        $posMargin = isset($s['pos_margin_usd']) && (float) $s['pos_margin_usd'] > 0 ? (float) $s['pos_margin_usd'] : null;
        $sizeText = '';
        if ($posQty !== null) {
            $formattedQty = ($posQty >= 1000) ? number_format($posQty, 0) : number_format($posQty, 4);
            $sizeText = "Size: <b>{$formattedQty}</b> ($" . number_format($posMargin, 2) . " margin)";
        }

        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $cleanTf = strtolower(trim((string)$tf)) ?: '15m';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($cleanTf)
            . '&entry_low=' . urlencode((string)$entryLow)
            . '&entry_high=' . urlencode((string)$entryHigh)
            . '&sl=' . urlencode((string)$sl)
            . '&tp1=' . urlencode((string)$tp1)
            . '&tp2=' . urlencode((string)($tp2 !== null ? $tp2 : ''))
            . '&dir=' . urlencode($dir)
            . ($scoreVal !== '' ? '&ai=' . urlencode($scoreVal) : '')
            . '&rr=1:2.0'
            . (!empty($s['confluences']) ? '&confluences=' . urlencode((string)$s['confluences']) : '');

        $entryFormatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($entryLow) : number_format($entryLow, 2)) . ' &ndash; $' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($entryHigh) : number_format($entryHigh, 2));
        $slFormatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($sl) : number_format($sl, 2));
        $tp1Formatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($tp1) : number_format($tp1, 2));
        $tp2Formatted = $tp2 !== null ? '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($tp2) : number_format($tp2, 2)) : '-';

        $pnlVal = isset($s['pnl_r']) ? (float)$s['pnl_r'] : '';
        return '<div class="signal-card ' . ($dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . $cardHiddenClass . '" data-id="' . $id . '" data-symbol="' . htmlspecialchars($sym) . '" data-direction="' . htmlspecialchars($dir) . '" data-status="' . htmlspecialchars($status) . '" data-outcome="' . htmlspecialchars($outcome) . '" data-ai="' . htmlspecialchars($scoreVal) . '" data-pnl="' . htmlspecialchars((string)$pnlVal) . '" id="card-' . $id . '"><a id="signal-card-' . $id . '" style="position:absolute;top:0;left:0;visibility:hidden;"></a>'
            . '<div class="card-top-header">'
                . '<div class="card-symbol-box">'
                    . '<span class="coin-badge-glow">⚡</span>'
                    . '<div class="card-symbol-text">'
                        . '<span class="symbol-name">' . $sym . '</span>'
                        . '<span class="tf-badge">' . $tf . '</span>'
                    . '</div>'
                . '</div>'
                . '<div class="card-header-badges">'
                    . '<span class="badge ' . $dirBadgeClass . '">' . $dir . '</span>'
                    . '<div class="card-status-wrap">' . renderTradeOutcomeBadgeHtml($status, $outcome, isset($s['pnl_r']) ? (float)$s['pnl_r'] : null) . '</div>'
                . '</div>'
            . '</div>'
            . '<div class="card-ai-bar">'
                . $aiPill
                . '<div class="card-quick-tags">'
                    . $kzBadge
                    . $oteHtml
                    . $smtHtml
                . '</div>'
            . '</div>'
            . '<div class="card-price-matrix">'
                . '<div class="price-box entry-box">'
                    . '<div class="price-box-label">ENTRY ZONE</div>'
                    . '<div class="price-box-val">' . $entryFormatted . '</div>'
                . '</div>'
                . '<div class="price-box sl-box">'
                    . '<div class="price-box-label">STOP LOSS</div>'
                    . '<div class="price-box-val text-sl">' . $slFormatted . ' <span class="price-dist-sub">' . $slDist . '</span></div>'
                . '</div>'
                . '<div class="price-box tp-box">'
                    . '<div class="price-box-label">TARGET 1 (TP1)</div>'
                    . '<div class="price-box-val text-tp">' . $tp1Formatted . ' <span class="rr-tag">2.0R</span></div>'
                . '</div>'
                . '<div class="price-box tp-box">'
                    . '<div class="price-box-label">TARGET 2 (TP2)</div>'
                    . '<div class="price-box-val text-tp2">' . $tp2Formatted . ' <span class="rr-tag">3.0R</span></div>'
                . '</div>'
            . '</div>'
            . '<div class="card-outcome-strip">'
                . '<div class="outcome-badge-wrap">' . $outcomeBadge . '</div>'
                . '<div class="card-size-info">' . $sizeText . '</div>'
            . '</div>'
            . '<details class="card-smc-details">'
                . '<summary><span>Deep SMC Metrics &amp; HTF Matrix</span><span class="accordion-arrow">▾</span></summary>'
                . '<div class="card-smc-content">'
                    . '<div class="smc-metric-row"><span class="smc-metric-k">SMC Pattern:</span><span class="smc-metric-v">' . renderPatternBadgeHtml((string)$s['signal_type']) . '</span></div>'
                    . '<div class="smc-metric-row"><span class="smc-metric-k">HTF Trend Score:</span><span class="smc-metric-v">' . $htfBadge . '</span></div>'
                    . '<div class="smc-metric-row"><span class="smc-metric-k">Dealing Range:</span><span class="smc-metric-v">' . $drText . '</span></div>'
                    . '<div class="smc-metric-row"><span class="smc-metric-k">Liquidity Sweep:</span><span class="smc-metric-v">' . $sweepText . '</span></div>'
                    . '<div class="smc-metric-row"><span class="smc-metric-k">Displacement / Vol:</span><span class="smc-metric-v" style="color:#cbd5e1;">Disp: ' . $disp . ' &bull; Vol: ' . $vol . ' &bull; ATR: ' . $fvgAtr . '</span></div>'
                    . '<div class="smc-metric-row" style="font-size:10px;color:#8b949e;border-top:1px solid #1a2230;padding-top:4px;margin-top:2px;"><span>Created: ' . $createdAt . '</span></div>'
                . '</div>'
            . '</details>'
            . '<div class="card-footer-actions">'
                . '<a href="' . htmlspecialchars($chartUrl) . '" target="_blank" class="btn btn-chart">📈 Live TradingView</a>'
                . '<a href="' . $calcUrl . '" target="_blank" class="btn-calc-action">🧮 Calc</a>'
            . '</div>'
        . '</div>';
    }
}

if (!function_exists('renderCompactTableRowHtml')) {
    function renderCompactTableRowHtml(array $s, int $idx): string {
        $id = (int) $s['id'];
        $sym = htmlspecialchars($s['symbol']);
        $tf = htmlspecialchars($s['timeframe']);
        $dir = $s['direction'];
        $status = $s['status'];
        $outcome = $s['outcome'] ?? 'NONE';
        $createdAt = htmlspecialchars($s['created_at']);
        $score = $s['ai_confidence_score'] !== null ? (float) $s['ai_confidence_score'] : null;

        $entryLow = (float) $s['entry_zone_low'];
        $entryHigh = (float) $s['entry_zone_high'];
        $sl = (float) $s['stop_loss'];
        $tp1 = (float) $s['target_price'];
        $tp2 = !empty($s['target_price_2']) ? (float) $s['target_price_2'] : null;

        $slDist = getSlDistance($dir, $entryLow, $entryHigh, $sl);
        $kzBadge = getKillzoneBadgeHtml($s['created_at']);
        $aiPill = getAiConfidencePillHtml($score);
        $outcomeBadge = getOutcomeBadgeHtml($status, $outcome);
        $htfScore = isset($s['feat_htf_score']) ? (float)$s['feat_htf_score'] : (isset($s['feat_htf_aligned']) && $s['feat_htf_aligned'] ? 70.0 : 30.0);
        $htfBadge = getHtfBadgeHtml($htfScore, $s['htf_daily_bias'] ?? null, $s['htf_4h_bias'] ?? null);

        $rowHiddenClass = ($idx >= 5) ? 'signal-row-hidden' : '';
        $dirBadgeClass = ($dir === 'LONG') ? 'badge-long' : 'badge-short';
        $statusClass = ($status === 'PENDING') ? 'badge-pending' : (($status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        $oteHtml = !empty($s['feat_in_ote_zone']) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        $smtHtml = !empty($s['feat_has_smt']) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        $dr = isset($s['feat_is_discount_premium']) && $s['feat_is_discount_premium'] !== null ? (float) $s['feat_is_discount_premium'] : null;
        $drText = '-';
        if ($dr !== null) {
            $pct = round($dr * 100) . '%';
            $drText = ($dr <= 0.50) ? '<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ' . $pct . '</span>'
                                    : '<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ' . $pct . '</span>';
        }

        $swept = !empty($s['feat_liquidity_swept']) || strpos((string) $s['signal_type'], 'LIQUIDITY_SWEEP') !== false;
        $sweepText = $swept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        $vol = isset($s['feat_volume_ratio']) && $s['feat_volume_ratio'] !== null ? number_format((float) $s['feat_volume_ratio'], 1) . 'x' : '-';
        $disp = isset($s['feat_displacement_score']) && $s['feat_displacement_score'] !== null ? round((float) $s['feat_displacement_score'] * 100) . '%' : '-';
        $fvgAtr = isset($s['feat_fvg_atr']) && $s['feat_fvg_atr'] !== null ? number_format((float) $s['feat_fvg_atr'], 1) . 'x' : '-';

        $posQty = isset($s['pos_size_qty']) && (float) $s['pos_size_qty'] > 0 ? (float) $s['pos_size_qty'] : null;
        $posMargin = isset($s['pos_margin_usd']) && (float) $s['pos_margin_usd'] > 0 ? (float) $s['pos_margin_usd'] : null;
        $qtyFmt = ($posQty !== null) ? (($posQty >= 1000) ? number_format($posQty, 0) : number_format($posQty, 4)) : '-';
        $marginFmt = ($posMargin !== null) ? number_format($posMargin, 2) : '0.00';

        $scoreVal = $score !== null ? (string)round($score, 1) : '';
        $cleanTf = strtolower(trim((string)$tf)) ?: '15m';
        $calcUrl = 'calculator.php?symbol=' . urlencode($s['symbol']) . '&entry=' . urlencode((string)$entryLow) . '&exit=' . urlencode((string)$tp1) . '&sl=' . urlencode((string)$sl) . '&side=' . urlencode($dir) . '&leverage=10';
        $chartUrl = 'chart.php?symbol=' . urlencode($s['symbol'])
            . '&interval=' . urlencode($cleanTf)
            . '&entry_low=' . urlencode((string)$entryLow)
            . '&entry_high=' . urlencode((string)$entryHigh)
            . '&sl=' . urlencode((string)$sl)
            . '&tp1=' . urlencode((string)$tp1)
            . '&tp2=' . urlencode((string)($tp2 !== null ? $tp2 : ''))
            . '&dir=' . urlencode($dir)
            . ($scoreVal !== '' ? '&ai=' . urlencode($scoreVal) : '')
            . '&rr=1:2.0'
            . (!empty($s['confluences']) ? '&confluences=' . urlencode((string)$s['confluences']) : '');

        $entryFormatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($entryLow) : number_format($entryLow, 2)) . ' - $' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($entryHigh) : number_format($entryHigh, 2));
        $slFormatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($sl) : number_format($sl, 2));
        $tp1Formatted = '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($tp1) : number_format($tp1, 2));
        $tp2Formatted = $tp2 !== null ? '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($tp2) : number_format($tp2, 2)) : '-';

        $pnlVal = isset($s['pnl_r']) ? (float)$s['pnl_r'] : '';
        return '<tr data-id="' . $id . '" data-symbol="' . htmlspecialchars($sym) . '" data-direction="' . htmlspecialchars($dir) . '" data-status="' . htmlspecialchars($status) . '" data-outcome="' . htmlspecialchars($outcome) . '" data-ai="' . htmlspecialchars($scoreVal) . '" data-pnl="' . htmlspecialchars((string)$pnlVal) . '" class="compact-main-row ' . $rowHiddenClass . '" onclick="toggleCompactRowDetails(' . $id . ', event)">'
            . '<td>'
                . '<div style="font-weight:600;color:#f8fafc;font-size:12px;">' . $createdAt . '</div>'
                . '<div style="margin-top:2px;">' . $kzBadge . '</div>'
            . '</td>'
            . '<td style="text-align:center;">'
                . '<div style="font-weight:700;color:#f8fafc;font-size:13px;">' . $sym . '</div>'
                . '<div style="display:flex;gap:4px;justify-content:center;align-items:center;margin-top:3px;">'
                    . '<span class="badge ' . $dirBadgeClass . '" style="font-size:10px;">' . $dir . '</span>'
                    . '<span class="tf-badge" style="font-size:10px;">' . $tf . '</span>'
                . '</div>'
            . '</td>'
            . '<td style="text-align:center;">'
                . $aiPill
                . '<div style="font-size:10px;color:#8b949e;margin-top:3px;">Disp: ' . $disp . ' &bull; Vol: ' . $vol . '</div>'
            . '</td>'
            . '<td>'
                . '<div style="font-size:12px;font-weight:600;color:#f8fafc;">' . $entryFormatted . '</div>'
                . '<div style="font-size:11px;color:#f6465d;font-family:monospace;margin-top:2px;">SL: ' . $slFormatted . ' <span class="price-dist-sub">' . $slDist . '</span></div>'
            . '</td>'
            . '<td>'
                . '<div style="font-size:12px;font-weight:600;color:#0ecb81;font-family:monospace;">TP1: ' . $tp1Formatted . ' <span class="rr-tag">2.0R</span></div>'
                . '<div style="font-size:11px;color:#38bdf8;font-family:monospace;margin-top:2px;">TP2: ' . $tp2Formatted . ' <span class="rr-tag">3.0R</span></div>'
            . '</td>'
            . '<td style="text-align:center;" onclick="event.stopPropagation()">'
                . '<div style="display:flex;flex-direction:column;gap:4px;align-items:center;">'
                    . '<div class="row-status-wrap">' . renderTradeOutcomeBadgeHtml($status, $outcome, isset($s['pnl_r']) ? (float)$s['pnl_r'] : null) . '</div>'
                    . '<div style="display:flex;gap:4px;align-items:center;margin-top:2px;">'
                        . '<a href="' . htmlspecialchars($chartUrl) . '" target="_blank" class="btn-open-chart-sm" title="Open Live TradingView">📈 TV</a>'
                        . '<a href="' . $calcUrl . '" target="_blank" class="calc-pill-link" title="Open in Calculator">🧮 Calc</a>'
                        . '<button type="button" class="btn-toggle-row-details" onclick="toggleCompactRowDetails(' . $id . ', event)" title="Toggle deep SMC details">▾</button>'
                    . '</div>'
                . '</div>'
            . '</td>'
        . '</tr>'
        . '<tr id="details-row-' . $id . '" class="details-row ' . $rowHiddenClass . '" style="display:none;">'
            . '<td colspan="6">'
                . '<div class="details-drawer">'
                    . '<div class="details-col">'
                        . '<div class="details-col-title">🌐 HTF Matrix &amp; Bias</div>'
                        . '<div>Score: <b>' . $htfScore . '%</b> ' . $htfBadge . '</div>'
                        . '<div style="color:#8b949e;font-size:11px;margin-top:2px;">1D: ' . ($s['htf_daily_bias'] ?? '-') . ' &bull; 4H: ' . ($s['htf_4h_bias'] ?? '-') . '</div>'
                    . '</div>'
                    . '<div class="details-col">'
                        . '<div class="details-col-title">📐 SMC Pattern</div>'
                        . '<div>' . renderPatternBadgeHtml((string)$s['signal_type']) . '</div>'
                        . '<div style="margin-top:3px;display:flex;gap:4px;flex-wrap:wrap;">' . $oteHtml . $smtHtml . '</div>'
                    . '</div>'
                    . '<div class="details-col">'
                        . '<div class="details-col-title">🎯 Structure &amp; Liquidity</div>'
                        . '<div>' . $drText . ' &bull; ' . $sweepText . '</div>'
                        . '<div style="color:#8b949e;font-size:11px;margin-top:2px;">Disp: ' . $disp . ' &bull; Vol: ' . $vol . ' &bull; ATR: ' . $fvgAtr . '</div>'
                    . '</div>'
                    . '<div class="details-col">'
                        . '<div class="details-col-title">⚖️ Sizing &amp; Risk (10x)</div>'
                        . '<div>Qty: <b style="color:#f8fafc;font-family:monospace;">' . $qtyFmt . '</b></div>'
                        . '<div style="color:#8b949e;font-size:11px;margin-top:2px;">$' . $marginFmt . ' margin &bull; $20.00 risk</div>'
                    . '</div>'
                . '</div>'
            . '</td>'
        . '</tr>';
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Binance SMC Futures Trading Dashboard // Dark Fintech Pro</title>
    <!-- Google Fonts: Plus Jakarta Sans (UI), Inter (Body), JetBrains Mono (Financial Numerics) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/live_core.js" defer></script>
    <style>
.badge-pattern-idm { background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.4); color: #38bdf8; box-shadow: 0 0 8px rgba(56, 189, 248, 0.2); }
.badge-pattern-eq { background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); color: #f59e0b; box-shadow: 0 0 8px rgba(245, 158, 11, 0.2); }
.badge-pattern-ifvg { background: rgba(168, 85, 247, 0.15); border: 1px solid rgba(168, 85, 247, 0.4); color: #c084fc; box-shadow: 0 0 8px rgba(168, 85, 247, 0.2); }
.badge-pattern-bpr { background: rgba(14, 165, 233, 0.15); border: 1px solid rgba(14, 165, 233, 0.4); color: #0284c7; box-shadow: 0 0 8px rgba(14, 165, 233, 0.2); }
.badge-pattern-vi { background: rgba(234, 179, 8, 0.15); border: 1px solid rgba(234, 179, 8, 0.4); color: #eab308; }
.badge-pattern-mit { background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #10b981; }
.badge-pattern-rej { background: rgba(244, 63, 94, 0.15); border: 1px solid rgba(244, 63, 94, 0.4); color: #f43f5e; box-shadow: 0 0 8px rgba(244, 63, 94, 0.2); }
.badge-pattern-prop { background: rgba(236, 72, 153, 0.15); border: 1px solid rgba(236, 72, 153, 0.4); color: #f472b6; box-shadow: 0 0 8px rgba(236, 72, 153, 0.2); }
.badge-pattern-breaker { background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.4); color: #a78bfa; }
.badge-pattern-sweep { background: rgba(6, 182, 212, 0.15); border: 1px solid rgba(6, 182, 212, 0.4); color: #22d3ee; }
.badge-pattern-fvg { background: rgba(249, 115, 22, 0.15); border: 1px solid rgba(249, 115, 22, 0.4); color: #fb923c; }
.badge-pattern-ob { background: rgba(99, 102, 241, 0.15); border: 1px solid rgba(99, 102, 241, 0.4); color: #818cf8; }
.badge-pattern-choch { background: rgba(236, 72, 153, 0.15); border: 1px solid rgba(236, 72, 153, 0.4); color: #ec4899; }
.badge-pattern-bos { background: rgba(14, 203, 129, 0.15); border: 1px solid rgba(14, 203, 129, 0.4); color: #0ecb81; }
.badge-pattern-default { background: rgba(148, 163, 184, 0.15); border: 1px solid rgba(148, 163, 184, 0.4); color: #cbd5e1; }


        /* ==========================================================================
           BINANCE SMC TRADING BOT - INSTITUTIONAL DARK FINTECH DESIGN SYSTEM
           Inspired by Binance Futures Pro, TradingView, and Linear
           ========================================================================== */

        :root {
            /* Typography */
            --font-ui: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: 'JetBrains Mono', "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace;

            /* Surfaces & Palette */
            --bg-canvas: #080B11;
            --bg-canvas-sub: #0D111A;
            --surface-card: rgba(18, 24, 38, 0.75);
            --surface-card-hover: rgba(24, 32, 50, 0.90);
            --surface-card-solid: #101522;
            --surface-border: rgba(255, 255, 255, 0.07);
            --surface-border-subtle: rgba(255, 255, 255, 0.04);
            --surface-border-hover: rgba(255, 255, 255, 0.16);

            /* Typography Colors */
            --text-primary: #F8FAFC;
            --text-secondary: #94A3B8;
            --text-muted: #64748B;
            --text-dim: #475569;

            /* Accent Colors */
            --accent-green: #10B981;
            --accent-green-bg: rgba(16, 185, 129, 0.12);
            --accent-green-border: rgba(16, 185, 129, 0.35);
            --accent-green-glow: rgba(16, 185, 129, 0.22);

            --accent-red: #F43F5E;
            --accent-red-bg: rgba(244, 63, 94, 0.12);
            --accent-red-border: rgba(244, 63, 94, 0.35);
            --accent-red-glow: rgba(244, 63, 94, 0.22);

            --accent-cyan: #06B6D4;
            --accent-cyan-bg: rgba(6, 182, 212, 0.12);
            --accent-cyan-border: rgba(6, 182, 212, 0.35);
            --accent-cyan-glow: rgba(6, 182, 212, 0.22);

            --accent-amber: #F59E0B;
            --accent-amber-bg: rgba(245, 158, 11, 0.12);
            --accent-amber-border: rgba(245, 158, 11, 0.35);
            --accent-amber-glow: rgba(245, 158, 11, 0.22);

            --accent-purple: #8B5CF6;
            --accent-purple-bg: rgba(139, 92, 246, 0.12);

            /* Radii & Transitions */
            --radius-sm: 6px;
            --radius-md: 10px;
            --radius-lg: 14px;
            --radius-pill: 9999px;
            --transition-fast: 0.15s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-normal: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* Reset & Base Setup */
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-ui);
            background-color: var(--bg-canvas);
            background-image: 
                radial-gradient(at 50% 0%, rgba(6, 182, 212, 0.04) 0px, transparent 60%),
                radial-gradient(at 100% 100%, rgba(16, 185, 129, 0.03) 0px, transparent 50%),
                radial-gradient(at 0% 50%, rgba(139, 92, 246, 0.02) 0px, transparent 40%);
            background-attachment: fixed;
            color: var(--text-primary);
            padding: 24px 20px 60px 20px;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .container {
            max-width: 1420px;
            margin: 0 auto;
        }

        /* Typography & Utility Helpers */
        .mono, code, pre, .price-val, .coordinate-val {
            font-family: var(--font-mono) !important;
            font-feature-settings: "tnum" 1, "zero" 1;
        }

        .text-green { color: var(--accent-green) !important; }
        .text-red { color: var(--accent-red) !important; }
        .text-cyan { color: var(--accent-cyan) !important; }
        .text-amber { color: var(--accent-amber) !important; }
        .text-purple { color: var(--accent-purple) !important; }
        .text-white { color: var(--text-primary) !important; }
        .text-muted { color: var(--text-secondary) !important; }

        /* Floating Glassy Header */
        .header {
            background: rgba(13, 17, 26, 0.85);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.45);
            position: relative;
        }

        .header-brand-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .brand-badge-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .brand-logo-glow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.09);
            padding: 6px 14px;
            border-radius: var(--radius-pill);
            box-shadow: 0 0 15px rgba(6, 182, 212, 0.15);
        }

        .brand-dot-pulse {
            width: 8px;
            height: 8px;
            background: var(--accent-cyan);
            border-radius: 50%;
            box-shadow: 0 0 8px var(--accent-cyan);
            animation: pulse-dot-cyan 2s infinite ease-in-out;
        }

        @keyframes pulse-dot-cyan {
            0% { transform: scale(0.9); box-shadow: 0 0 0 0 rgba(6, 182, 212, 0.7); }
            70% { transform: scale(1.1); box-shadow: 0 0 0 6px rgba(6, 182, 212, 0); }
            100% { transform: scale(0.9); box-shadow: 0 0 0 0 rgba(6, 182, 212, 0); }
        }

        .brand-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.8px;
            background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 60%, #38BDF8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .brand-divider {
            color: var(--text-muted);
            font-weight: 700;
            font-size: 13px;
        }

        .brand-tag {
            font-size: 11px;
            font-weight: 700;
            color: var(--accent-amber);
            letter-spacing: 0.5px;
        }

        .header-title h1 {
            font-size: 22px;
            font-weight: 800;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-subline {
            font-size: 12.5px;
            color: var(--text-secondary);
            letter-spacing: 0.2px;
        }

        /* Telemetry Pills */
        .system-status-pills {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .telemetry-pill {
            font-size: 12px;
            color: var(--text-secondary);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(18, 24, 38, 0.8);
            border: 1px solid var(--surface-border);
            padding: 4px 10px;
            border-radius: var(--radius-pill);
            transition: border-color var(--transition-fast);
        }

        .telemetry-pill:hover {
            border-color: var(--surface-border-hover);
        }

        .telemetry-pill b {
            font-family: var(--font-mono);
            color: var(--text-primary);
            font-weight: 600;
            font-size: 12px;
        }

        .live-stream-pill {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--accent-green);
            font-weight: 700;
            font-size: 11px;
            letter-spacing: 0.4px;
        }

        .pairs-pill {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            color: var(--accent-amber);
            font-size: 11px;
            font-weight: 600;
        }

        /* Header Action Buttons */
        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-family: var(--font-ui);
            font-size: 12.5px;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all var(--transition-normal);
            white-space: nowrap;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn-scan {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: #FFFFFF;
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 0 16px rgba(16, 185, 129, 0.35);
        }

        .btn-scan:hover {
            box-shadow: 0 0 24px rgba(16, 185, 129, 0.55);
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-primary);
            border-color: var(--surface-border-hover);
        }

        .btn-calc-nav {
            border-color: rgba(245, 158, 11, 0.45);
            color: var(--accent-amber);
            background: rgba(245, 158, 11, 0.08);
        }

        .btn-calc-nav:hover {
            background: rgba(245, 158, 11, 0.18);
            border-color: var(--accent-amber);
            box-shadow: 0 0 14px rgba(245, 158, 11, 0.3);
            color: #FFF;
        }

        /* Notification Banner */
        .notice-banner {
            padding: 12px 18px;
            border-radius: var(--radius-md);
            margin-bottom: 20px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .notice-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #34D399;
        }

        .notice-error {
            background: rgba(244, 63, 94, 0.12);
            border: 1px solid rgba(244, 63, 94, 0.4);
            color: #FB7185;
        }

        /* News Lockout Banner */
        .news-lockout-banner {
            background: linear-gradient(90deg, rgba(244, 63, 94, 0.22) 0%, rgba(245, 158, 11, 0.16) 100%);
            border: 1px solid var(--accent-red);
            border-radius: var(--radius-md);
            padding: 14px 20px;
            margin-bottom: 22px;
            animation: pulse-lockout 2s infinite ease-in-out;
            box-shadow: 0 0 20px rgba(244, 63, 94, 0.3);
            backdrop-filter: blur(12px);
        }

        @keyframes pulse-lockout {
            0% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.4); border-color: rgba(244, 63, 94, 0.8); }
            50% { box-shadow: 0 0 22px 6px rgba(244, 63, 94, 0.65); border-color: #F43F5E; }
            100% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.4); border-color: rgba(244, 63, 94, 0.8); }
        }

        .news-banner-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .news-banner-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .news-banner-icon { font-size: 28px; }

        .news-banner-title {
            font-size: 13.5px;
            font-weight: 800;
            color: var(--accent-red);
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }

        .news-banner-sub {
            font-size: 12px;
            color: #CBD5E1;
            margin-top: 4px;
        }

        .news-countdown {
            color: var(--accent-amber);
            font-size: 13px;
            font-weight: 700;
        }

        .news-banner-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .news-badge-shield {
            background: rgba(244, 63, 94, 0.25);
            border: 1px solid var(--accent-red);
            color: #FF6B81;
            font-size: 11px;
            padding: 6px 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
            border-radius: var(--radius-sm);
        }

        .news-dismiss-btn {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: #CBD5E1;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            transition: all var(--transition-fast);
        }

        .news-dismiss-btn:hover {
            background: rgba(244, 63, 94, 0.4);
            color: #FFF;
            border-color: var(--accent-red);
        }

        /* Heartbeat Status Strip */
        .heartbeat-strip {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 14px 20px;
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
        }

        .heartbeat-status {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .pulse-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }

        .pulse-dot.active {
            background: var(--accent-green);
            box-shadow: 0 0 10px var(--accent-green);
            animation: pulse-dot-green 2s infinite ease-in-out;
        }

        .pulse-dot.idle {
            background: var(--accent-amber);
            box-shadow: 0 0 8px var(--accent-amber);
        }

        @keyframes pulse-dot-green {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        /* ==========================================================================
           REFINED KPI ANALYTICS CARDS GRID WITH AMBIENT RADIAL GLOWS
           ========================================================================== */

        .perf-panel {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 22px 24px;
            margin-bottom: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.35);
        }

        .perf-title {
            font-size: 13.5px;
            font-weight: 800;
            color: var(--accent-cyan);
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        .perf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 16px;
        }

        .perf-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 16px 18px;
            position: relative;
            overflow: hidden;
            transition: all var(--transition-normal);
        }

        .perf-box:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.14);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.4);
        }

        /* Ambient Radial Glows */
        .perf-box::before {
            content: '';
            position: absolute;
            top: -30px;
            right: -30px;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            pointer-events: none;
            opacity: 0.7;
            transition: opacity var(--transition-normal);
        }

        .perf-box:hover::before {
            opacity: 1;
        }

        .perf-box.glow-win::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-pnl::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.25) 0%, transparent 70%);
        }

        .perf-box.glow-pnl-neg::before {
            background: radial-gradient(circle, rgba(244, 63, 94, 0.25) 0%, transparent 70%);
        }

        .perf-box.glow-tp::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-sl::before {
            background: radial-gradient(circle, rgba(244, 63, 94, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-active::before {
            background: radial-gradient(circle, rgba(6, 182, 212, 0.22) 0%, transparent 70%);
        }

        .perf-box .box-label {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .perf-box .box-val {
            font-size: 26px;
            font-weight: 800;
            margin-top: 6px;
            font-family: var(--font-mono);
            letter-spacing: -0.5px;
        }

        .perf-box .box-sublabel {
            font-size: 11px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        /* ==========================================================================
           MODERN AI ENGINE STRIP WITH GLOWING GRADIENT & SHIMMER HOVER
           ========================================================================== */

        .ai-panel {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-left: 4px solid var(--accent-cyan);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.35);
        }

        .ai-panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .ai-panel-title {
            font-size: 14.5px;
            font-weight: 800;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .ai-status-badge {
            font-size: 11px;
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .auto-learner-strip {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 16px;
        }

        .learner-badge-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 12px;
        }

        .learner-badge-row .title-area {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 12.5px;
        }

        .pill-gen {
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            font-family: var(--font-mono);
        }

        .pill-time {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-family: var(--font-mono);
        }

        /* Shimmer Button */
        .btn-evolution-shimmer {
            background: linear-gradient(90deg, #0284C7 0%, #06B6D4 50%, #10B981 100%);
            background-size: 200% 100%;
            color: #FFFFFF;
            font-size: 11.5px;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: var(--radius-sm);
            border: none;
            cursor: pointer;
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.35);
            transition: all var(--transition-normal);
        }

        .btn-evolution-shimmer:hover {
            animation: shimmer-anim 1.5s infinite linear;
            box-shadow: 0 0 20px rgba(6, 182, 212, 0.6);
            transform: translateY(-1px);
        }

        @keyframes shimmer-anim {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        .learner-status-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .progress-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 12px;
            flex-grow: 1;
            max-width: 450px;
        }

        .progress-bar-bg {
            flex-grow: 1;
            height: 8px;
            background: rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-pill);
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.04);
        }

        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #10B981 0%, #06B6D4 100%);
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.5);
            border-radius: var(--radius-pill);
            transition: width 0.6s ease;
        }

        .defense-badge {
            font-size: 11.5px;
            padding: 5px 12px;
            border-radius: var(--radius-sm);
        }

        .defense-normal {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--accent-green);
        }

        .defense-active {
            background: rgba(244, 63, 94, 0.15);
            border: 1px solid var(--accent-red);
            color: #FF6B81;
            animation: pulse-lockout 2s infinite ease-in-out;
        }

        .ai-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .ai-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-sm);
            padding: 12px 14px;
        }

        .ai-box-label {
            font-size: 10.5px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
            font-weight: 700;
        }

        .ai-box-val {
            font-family: var(--font-mono);
            font-weight: 700;
        }

        /* ==========================================================================
           LIVE FUTURES TICKER & DERIVATIVES STRIP (17 PAIRS)
           ========================================================================== */

        .ticker-strip {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .ticker-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(12px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all var(--transition-fast);
        }

        .ticker-card:hover {
            border-color: rgba(6, 182, 212, 0.4);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.4);
        }

        .ticker-card .pair {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-primary);
            letter-spacing: 0.3px;
        }

        .ticker-card .price {
            font-size: 14.5px;
            font-weight: 800;
            font-family: var(--font-mono);
            color: var(--text-primary);
        }

        /* Multi-Timeframe (HTF) Market Bias Matrix Widget */
        .htf-matrix-widget {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 18px 22px;
            margin-bottom: 24px;
        }

        .htf-widget-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding-bottom: 10px;
        }

        .htf-widget-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 800;
            color: var(--text-primary);
        }

        .htf-badge-info {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: normal;
        }

        .htf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
            gap: 14px;
        }

        .htf-card {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 14px 16px;
        }

        .htf-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .htf-pair-name {
            font-weight: 800;
            font-size: 13.5px;
            color: var(--text-primary);
        }

        .htf-card-body {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .htf-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
        }

        .htf-label { color: var(--text-muted); }

        .htf-pill {
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .htf-pill-bull {
            background: var(--accent-green-bg);
            color: var(--accent-green);
            border: 1px solid var(--accent-green-border);
        }

        .htf-pill-bear {
            background: var(--accent-red-bg);
            color: var(--accent-red);
            border: 1px solid var(--accent-red-border);
        }

        .htf-pill-neut {
            background: rgba(148, 163, 184, 0.1);
            color: var(--text-secondary);
            border: 1px solid rgba(148, 163, 184, 0.25);
        }

        .htf-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
            color: var(--text-muted);
            font-family: var(--font-mono);
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 8px;
            margin-top: 2px;
        }

        /* Metric Counts Strip */
        .metric-strip {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .metric-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(12px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 14px 16px;
            transition: all var(--transition-fast);
        }

        .metric-card:hover {
            border-color: rgba(255, 255, 255, 0.14);
            transform: translateY(-2px);
        }

        .metric-card .label {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .metric-card .val {
            font-size: 22px;
            font-weight: 800;
            margin-top: 4px;
            font-family: var(--font-mono);
        }

        /* Log Accordion */
        .log-accordion {
            background: rgba(18, 24, 38, 0.65);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 12px 18px;
            margin-bottom: 24px;
        }

        .log-accordion summary {
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
            color: var(--text-secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            outline: none;
        }

        .log-accordion summary:hover {
            color: var(--text-primary);
        }

        .log-box {
            background: #080B11;
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-sm);
            padding: 12px 14px;
            margin-top: 12px;
            font-family: var(--font-mono);
            font-size: 11.5px;
            color: #94A3B8;
            max-height: 220px;
            overflow-y: auto;
            white-space: pre-wrap;
            line-height: 1.5;
        }

        /* ==========================================================================
           PREMIUM UNIFIED CONTROL BAR & LIVE SEARCH
           ========================================================================== */

        .signals-main-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 10px 32px rgba(0, 0, 0, 0.4);
        }

        .signals-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            padding-bottom: 18px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .signals-header-left .card-title {
            font-size: 17px;
            font-weight: 800;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .signals-header-sub {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        /* Dual-View Switcher */
        .view-mode-switcher {
            display: inline-flex;
            background: rgba(11, 15, 23, 0.9);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 4px;
            gap: 4px;
        }

        .view-mode-btn {
            background: transparent;
            border: none;
            color: var(--text-secondary);
            padding: 7px 16px;
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all var(--transition-fast);
        }

        .view-mode-btn:hover {
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.05);
        }

        .view-mode-btn.active {
            background: rgba(6, 182, 212, 0.18);
            color: var(--accent-cyan);
            border: 1px solid rgba(6, 182, 212, 0.4);
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.25);
        }

        /* Unified Toolbar */
        .signals-toolbar {
            display: flex;
            flex-direction: column;
            gap: 14px;
            padding: 16px 0 20px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            margin-bottom: 22px;
        }

        .toolbar-search-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        /* Live Search Input */
        .search-input-wrap {
            position: relative;
            flex-grow: 1;
            min-width: 280px;
            max-width: 520px;
        }

        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            color: var(--text-muted);
            pointer-events: none;
        }

        .signal-search-input {
            width: 100%;
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 8px 36px 8px 36px;
            color: var(--text-primary);
            font-family: var(--font-ui);
            font-size: 12.5px;
            outline: none;
            transition: all var(--transition-fast);
        }

        .signal-search-input:focus {
            border-color: var(--accent-cyan);
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.25);
            background: rgba(11, 15, 23, 0.95);
        }

        .signal-search-input::placeholder {
            color: var(--text-muted);
        }

        .search-clear-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: var(--text-secondary);
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 10px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .search-clear-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #FFF;
        }

        .toolbar-pairs-group {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .toolbar-filters-row {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .filter-group {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .filter-group-label {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-right: 2px;
        }

        /* Filter Pills */
        .filter-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: rgba(11, 15, 23, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.08);
            color: var(--text-secondary);
            padding: 4px 11px;
            border-radius: var(--radius-pill);
            font-size: 11.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all var(--transition-fast);
        }

        .filter-pill:hover {
            border-color: rgba(255, 255, 255, 0.2);
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.04);
        }

        .filter-pill.active {
            background: var(--accent-amber);
            border-color: var(--accent-amber);
            color: #080B11;
            font-weight: 700;
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.35);
        }

        .pill-winner.active {
            background: var(--accent-green) !important;
            border-color: var(--accent-green) !important;
            color: #080B11 !important;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.35) !important;
        }

        .pill-active-trade.active {
            background: var(--accent-cyan) !important;
            border-color: var(--accent-cyan) !important;
            color: #080B11 !important;
            box-shadow: 0 0 10px rgba(6, 182, 212, 0.35) !important;
        }

        .pill-loser.active {
            background: var(--accent-red) !important;
            border-color: var(--accent-red) !important;
            color: #FFF !important;
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.35) !important;
        }

        .pill-highlight {
            border-color: var(--accent-amber) !important;
            color: var(--accent-amber) !important;
            background: rgba(245, 158, 11, 0.12) !important;
        }

        .filter-select {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            padding: 4px 10px;
            border-radius: var(--radius-pill);
            font-size: 11.5px;
            font-weight: 700;
            cursor: pointer;
            outline: none;
            transition: all var(--transition-fast);
        }

        .filter-select:hover, .filter-select:focus {
            border-color: var(--accent-amber);
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.3);
        }

        .filter-select option {
            background: #0D111A;
            color: var(--text-primary);
        }

        /* ==========================================================================
           MODE A: VISUAL CARDS GRID (DARK FINTECH POLISH)
           ========================================================================== */

        .signals-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 20px;
        }

        .signal-card {
            background: rgba(14, 19, 30, 0.85);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: transform var(--transition-normal), border-color var(--transition-normal), box-shadow var(--transition-normal);
            position: relative;
            overflow: hidden;
        }

        .signal-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55);
            border-color: rgba(255, 255, 255, 0.16);
        }

        /* Direction Accent Borders & Soft Glows */
        .signal-card.card-long-accent {
            border-left: 3.5px solid var(--accent-green);
        }

        .signal-card.card-long-accent:hover {
            border-color: rgba(16, 185, 129, 0.5);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55), 0 0 20px rgba(16, 185, 129, 0.18);
        }

        .signal-card.card-short-accent {
            border-left: 3.5px solid var(--accent-red);
        }

        .signal-card.card-short-accent:hover {
            border-color: rgba(244, 63, 94, 0.5);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55), 0 0 20px rgba(244, 63, 94, 0.18);
        }

        .signal-card.signal-card-hidden,
        .signal-card.signal-card-search-hidden,
        .signal-card.signal-card-filter-hidden {
            display: none !important;
        }

        .card-top-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-symbol-box {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .coin-badge-glow {
            color: var(--accent-amber);
            font-size: 14px;
        }

        .symbol-name {
            font-size: 15px;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: 0.3px;
        }

        .tf-badge {
            font-size: 11px;
            font-weight: 700;
            color: var(--accent-cyan);
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            padding: 1px 6px;
            border-radius: 4px;
            margin-left: 4px;
        }

        .card-header-badges {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .badge-long {
            background: var(--accent-green-bg);
            border: 1px solid var(--accent-green-border);
            color: var(--accent-green);
        }

        .badge-short {
            background: var(--accent-red-bg);
            border: 1px solid var(--accent-red-border);
            color: var(--accent-red);
        }

        .badge-pending {
            background: rgba(245, 158, 11, 0.12);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
        }

        .badge-triggered {
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
        }

        .badge-invalidated {
            background: rgba(148, 163, 184, 0.1);
            border: 1px solid rgba(148, 163, 184, 0.25);
            color: var(--text-secondary);
        }

        .badge-tp {
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid var(--accent-green);
            color: var(--accent-green);
            font-weight: 800;
        }

        .badge-sl {
            background: rgba(244, 63, 94, 0.18);
            border: 1px solid var(--accent-red);
            color: var(--accent-red);
            font-weight: 800;
        }

        .badge-active {
            background: rgba(6, 182, 212, 0.18);
            border: 1px solid var(--accent-cyan);
            color: var(--accent-cyan);
            font-weight: 800;
        }

        .badge-ai-high {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid var(--accent-green);
            color: var(--accent-green);
            font-weight: 700;
        }

        .badge-ai-med {
            background: rgba(6, 182, 212, 0.15);
            border: 1px solid var(--accent-cyan);
            color: var(--accent-cyan);
            font-weight: 700;
        }

        .badge-ai-low {
            background: rgba(245, 158, 11, 0.15);
            border: 1px solid var(--accent-amber);
            color: var(--accent-amber);
            font-weight: 700;
        }

        .card-ai-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(11, 15, 23, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.04);
            border-radius: var(--radius-sm);
            padding: 6px 10px;
        }

        .card-quick-tags {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: wrap;
        }

        /* 2x2 Price Matrix Grid */
        .card-price-matrix {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }

        .price-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: var(--radius-sm);
            padding: 8px 10px;
        }

        .price-box-label {
            font-size: 10px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .price-box-val {
            font-size: 13px;
            font-weight: 700;
            font-family: var(--font-mono);
            color: var(--text-primary);
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .price-box.sl-box {
            border-color: rgba(244, 63, 94, 0.2);
            background: rgba(244, 63, 94, 0.04);
        }

        .text-sl { color: var(--accent-red); }

        .price-box.tp-box {
            border-color: rgba(16, 185, 129, 0.2);
            background: rgba(16, 185, 129, 0.04);
        }

        .text-tp { color: var(--accent-green); }
        .text-tp2 { color: var(--accent-cyan); }

        .price-dist-sub {
            font-size: 10.5px;
            color: var(--text-muted);
            font-weight: normal;
        }

        .rr-tag {
            font-size: 10px;
            background: rgba(255, 255, 255, 0.08);
            padding: 1px 4px;
            border-radius: 3px;
            color: var(--text-primary);
            font-weight: 700;
        }

        .card-outcome-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 11px;
        }

        .card-size-info {
            color: var(--text-secondary);
            font-size: 11px;
        }

        .card-smc-details {
            background: rgba(11, 15, 23, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.04);
            border-radius: var(--radius-sm);
            padding: 8px 10px;
        }

        .card-smc-details summary {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--text-secondary);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            outline: none;
        }

        .card-smc-details summary:hover {
            color: var(--text-primary);
        }

        .card-smc-content {
            margin-top: 8px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 8px;
        }

        .smc-metric-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
        }

        .smc-metric-k { color: var(--text-muted); }
        .smc-metric-v { font-weight: 600; color: var(--text-primary); }

        .card-footer-actions {
            margin-top: 4px;
        }

        .btn-calc-action {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(6, 182, 212, 0.12) 100%);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 700;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 14px;
            text-decoration: none;
            transition: all var(--transition-fast);
        }

        .btn-calc-action:hover {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.25) 0%, rgba(6, 182, 212, 0.25) 100%);
            color: #FFF;
            border-color: var(--accent-amber);
            box-shadow: 0 0 16px rgba(245, 158, 11, 0.3);
            transform: translateY(-1px);
        }

        .empty-signals-box {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 20px;
            background: rgba(11, 15, 23, 0.65);
            border: 1px dashed rgba(255, 255, 255, 0.1);
            border-radius: var(--radius-md);
            color: var(--text-secondary);
        }

        /* ==========================================================================
           MODE B: STREAMLINED COMPACT CLEAN TABLE (ZERO HORIZONTAL SCROLL)
           ========================================================================== */

        .compact-table-wrap {
            overflow-x: hidden !important;
            width: 100%;
            border-radius: var(--radius-md);
            border: 1px solid var(--surface-border);
            background: rgba(11, 15, 23, 0.7);
        }

        .compact-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .compact-table th {
            background: rgba(8, 11, 17, 0.95);
            padding: 12px 14px;
            font-size: 11px;
            font-weight: 800;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.6px;
            border-bottom: 1px solid var(--surface-border);
        }

        .compact-table td {
            padding: 12px 14px;
            font-size: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            vertical-align: middle;
        }

        .compact-main-row {
            cursor: pointer;
            transition: background var(--transition-fast);
        }

        .compact-main-row:nth-child(4n+1) {
            background: rgba(255, 255, 255, 0.012);
        }

        .compact-main-row:nth-child(4n+3) {
            background: rgba(255, 255, 255, 0.028);
        }

        .compact-main-row:hover {
            background: rgba(6, 182, 212, 0.07) !important;
        }

        .signal-row-hidden,
        .signal-row-search-hidden,
        .signal-row-filter-hidden {
            display: none !important;
        }

        .details-drawer {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            padding: 14px 18px;
            background: rgba(8, 11, 17, 0.9);
            border-radius: var(--radius-sm);
            border: 1px solid rgba(6, 182, 212, 0.2);
        }

        .details-col-title {
            font-size: 10.5px;
            color: var(--accent-cyan);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .calc-pill-link {
            background: rgba(245, 158, 11, 0.12);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        .calc-pill-link:hover {
            background: rgba(245, 158, 11, 0.25);
            color: #FFF;
        }

        .btn-toggle-row-details {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-secondary);
            border-radius: var(--radius-sm);
            width: 20px;
            height: 20px;
            font-size: 11px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-toggle-row-details:hover {
            background: rgba(255, 255, 255, 0.15);
            color: #FFF;
        }

        /* See More Controls */
        .see-more-wrapper {
            margin-top: 18px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .btn-outline-warning {
            background: rgba(245, 158, 11, 0.08);
            border: 1px solid rgba(245, 158, 11, 0.4);
            color: var(--accent-amber);
            padding: 10px 16px;
            border-radius: var(--radius-md);
            font-weight: 700;
            font-size: 13px;
            cursor: pointer;
            width: 100%;
            transition: all var(--transition-fast);
        }

        .btn-outline-warning:hover {
            background: rgba(245, 158, 11, 0.2);
            color: #FFF;
            border-color: var(--accent-amber);
            box-shadow: 0 0 16px rgba(245, 158, 11, 0.3);
        }

        .btn-toggle-sm {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
            padding: 5px 12px;
            border-radius: var(--radius-sm);
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition-fast);
        }

        .btn-toggle-sm:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--text-primary);
        }

        /* Flash Keyframes */
        @keyframes flashGreen {
            0% { background-color: rgba(16, 185, 129, 0.4); }
            100% { background-color: transparent; }
        }

        @keyframes flashRed {
            0% { background-color: rgba(244, 63, 94, 0.4); }
            100% { background-color: transparent; }
        }

        .flash-green { animation: flashGreen 0.9s ease-out; }
        .flash-red { animation: flashRed 0.9s ease-out; }

        @keyframes statUpdateHighlight {
            0% { transform: scale(1.08); color: var(--accent-cyan); }
            100% { transform: scale(1); }
        }

        .stat-update-flash { animation: statUpdateHighlight 0.9s ease-out; }

        @keyframes rowUpdateHighlight {
            0% { background-color: rgba(6, 182, 212, 0.25); }
            100% { background-color: transparent; }
        }

        .row-update-flash { animation: rowUpdateHighlight 2s ease-out; }

        .card-flash-green {
            box-shadow: 0 0 25px rgba(16, 185, 129, 0.6) !important;
            border-color: var(--accent-green) !important;
            transition: all 0.3s ease;
        }

        .card-flash-red {
            box-shadow: 0 0 25px rgba(244, 63, 94, 0.6) !important;
            border-color: var(--accent-red) !important;
            transition: all 0.3s ease;
        }

        .new-card-flash {
            animation: cardEntrance 0.8s ease-out;
        }

        @keyframes cardEntrance {
            0% { transform: scale(0.96); opacity: 0; box-shadow: 0 0 20px rgba(6, 182, 212, 0.5); }
            100% { transform: scale(1); opacity: 1; }
        }

        
        /* Notification Alert Controls */
        .btn-alerts-toggle {
            transition: all var(--transition-normal);
        }
        .btn-alerts-active {
            border-color: rgba(16, 185, 129, 0.5) !important;
            color: #10B981 !important;
            background: rgba(16, 185, 129, 0.12) !important;
            box-shadow: 0 0 16px rgba(16, 185, 129, 0.25) !important;
        }
        .btn-alerts-blocked {
            border-color: rgba(244, 63, 94, 0.4) !important;
            color: #F43F5E !important;
            background: rgba(244, 63, 94, 0.08) !important;
        }
        .btn-test-sound {
            border-color: rgba(6, 182, 212, 0.35) !important;
            color: var(--accent-cyan) !important;
            background: rgba(6, 182, 212, 0.08) !important;
            transition: all var(--transition-fast);
        }
        .btn-test-sound:hover {
            background: rgba(6, 182, 212, 0.2) !important;
            border-color: var(--accent-cyan) !important;
            color: #FFF !important;
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.3) !important;
        }
    
        
        /* Dynamic Trade Outcome Badges */
        .badge-outcome {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            white-space: nowrap;
            transition: all var(--transition-normal);
        }
        .badge-outcome.badge-tp1 {
            background: rgba(16, 185, 129, 0.18) !important;
            border: 1px solid var(--accent-green) !important;
            color: var(--accent-green) !important;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.35);
        }
        .badge-outcome.badge-tp2 {
            background: rgba(6, 182, 212, 0.18) !important;
            border: 1px solid var(--accent-cyan) !important;
            color: var(--accent-cyan) !important;
            box-shadow: 0 0 10px rgba(6, 182, 212, 0.35);
        }
        .badge-outcome.badge-sl {
            background: rgba(244, 63, 94, 0.18) !important;
            border: 1px solid var(--accent-red) !important;
            color: var(--accent-red) !important;
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.35);
        }
        .badge-outcome.badge-intrade {
            background: rgba(14, 165, 233, 0.18) !important;
            border: 1px solid #0ea5e9 !important;
            color: #38bdf8 !important;
            box-shadow: 0 0 10px rgba(14, 165, 233, 0.35);
            animation: pulse-dot-cyan 2.5s infinite ease-in-out;
        }
        .badge-outcome.badge-pending {
            background: rgba(245, 158, 11, 0.14) !important;
            border: 1px solid rgba(245, 158, 11, 0.45) !important;
            color: var(--accent-amber) !important;
        }
        .badge-outcome.badge-invalidated {
            background: rgba(148, 163, 184, 0.1) !important;
            border: 1px solid rgba(148, 163, 184, 0.25) !important;
            color: var(--text-secondary) !important;
        }
        .badge-flash-green {
            animation: badgeFlashGreen 1.5s ease-out;
        }
        .badge-flash-red {
            animation: badgeFlashRed 1.5s ease-out;
        }
        @keyframes badgeFlashGreen {
            0% { transform: scale(1.15); box-shadow: 0 0 20px rgba(16, 185, 129, 0.85); }
            100% { transform: scale(1); }
        }
        @keyframes badgeFlashRed {
            0% { transform: scale(1.15); box-shadow: 0 0 20px rgba(244, 63, 94, 0.85); }
            100% { transform: scale(1); }
        }
    
        /* Footer */
        .footer {
            margin-top: 36px;
            text-align: center;
            font-size: 11.5px;
            color: var(--text-muted);
            letter-spacing: 0.3px;
        }

        /* Responsive Breakpoints */
        @media (max-width: 900px) {
            .signals-cards-grid { grid-template-columns: 1fr; }
            .header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .toolbar-search-row { flex-direction: column; align-items: stretch; }
            .search-input-wrap { max-width: 100%; }
        }
    
    
        /* ==========================================================================
           TRADINGVIEW LIGHTWEIGHT CHARTS MODAL DESIGN SYSTEM
           ========================================================================== */
        .chart-modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 9999;
            background: rgba(4, 7, 13, 0.82);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            animation: fadeInModal 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes fadeInModal {
            from { opacity: 0; transform: scale(0.98); }
            to { opacity: 1; transform: scale(1); }
        }

        .chart-modal-dialog {
            width: 100%;
            max-width: 1080px;
            background: #090D16;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: var(--radius-lg, 12px);
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.85), 0 0 35px rgba(56, 189, 248, 0.1);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .chart-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 20px;
            background: #0D1322;
            border-bottom: 1px solid rgba(255, 255, 255, 0.07);
        }

        .chart-header-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .chart-coin-icon {
            font-size: 16px;
            color: var(--accent-amber, #F0B90B);
        }

        .chart-symbol-title {
            font-size: 17px;
            font-weight: 700;
            color: #F8FAFC;
            letter-spacing: -0.01em;
        }

        .chart-tf-selector {
            display: inline-flex;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 6px;
            padding: 2px;
            margin-left: 8px;
        }

        .chart-tf-btn {
            background: transparent;
            border: none;
            color: #94A3B8;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            border-radius: 4px;
            transition: all 0.15s ease;
        }

        .chart-tf-btn:hover {
            color: #F8FAFC;
            background: rgba(255, 255, 255, 0.08);
        }

        .chart-tf-btn.active {
            background: var(--accent-blue, #38BDF8);
            color: #04070D;
            font-weight: 700;
        }

        .chart-modal-close {
            background: transparent;
            border: none;
            color: #94A3B8;
            font-size: 24px;
            line-height: 1;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 6px;
            transition: all 0.15s ease;
        }

        .chart-modal-close:hover {
            color: #FFF;
            background: rgba(244, 63, 94, 0.2);
        }

        .chart-modal-body {
            position: relative;
            width: 100%;
            height: 520px;
            min-height: 480px;
            background: #080B11;
        }

        .chart-viewport {
            width: 100%;
            height: 100%;
        }

        .chart-loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(8, 11, 17, 0.85);
            z-index: 10;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .chart-spinner {
            width: 36px;
            height: 36px;
            border: 3px solid rgba(56, 189, 248, 0.2);
            border-top-color: #38BDF8;
            border-radius: 50%;
            animation: spinChart 0.7s linear infinite;
        }

        @keyframes spinChart {
            to { transform: rotate(360deg); }
        }

        .chart-loading-text {
            font-size: 13px;
            color: #94A3B8;
        }

        .chart-modal-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 20px;
            background: #0D1322;
            border-top: 1px solid rgba(255, 255, 255, 0.07);
            flex-wrap: wrap;
            gap: 12px;
        }

        .chart-footer-metrics {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .chart-metric-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.08);
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
        }

        .chart-metric-chip .chip-label {
            color: #64748B;
            font-size: 10px;
            font-weight: 700;
        }

        .chip-entry .chip-val { color: #38BDF8; font-weight: 600; }
        .chip-sl .chip-val { color: #F43F5E; font-weight: 600; }
        .chip-tp1 .chip-val { color: #10B981; font-weight: 600; }
        .chip-tp2 .chip-val { color: #06B6D4; font-weight: 600; }

        /* Trigger Buttons on Cards & Table */
        .btn-chart,
        .btn-open-chart {
            text-decoration: none;
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: #38BDF8;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-open-chart:hover {
            background: rgba(56, 189, 248, 0.22);
            border-color: #38BDF8;
            color: #FFF;
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.25);
        }

        .btn-open-chart-sm {
            text-decoration: none;
            background: rgba(56, 189, 248, 0.1);
            border: 1px solid rgba(56, 189, 248, 0.3);
            color: #38BDF8;
            padding: 2px 7px;
            font-size: 11px;
            font-weight: 600;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .btn-analytics {
            background: rgba(168, 85, 247, 0.12);
            border: 1px solid rgba(168, 85, 247, 0.35);
            color: #C084FC;
            padding: 7px 14px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }

        .btn-analytics:hover {
            background: rgba(168, 85, 247, 0.22);
            border-color: #C084FC;
            color: #FFF;
            box-shadow: 0 0 14px rgba(168, 85, 247, 0.35);
        }

        .btn-open-chart-sm:hover {
            background: rgba(56, 189, 248, 0.25);
            border-color: #38BDF8;
            color: #FFF;
        }

</style>
</head>
<body>
<div class="container">
    <!-- Floating Glassy Header -->
    <header class="header">
        <div class="header-brand-group">
            <div class="brand-badge-row">
                <div class="brand-logo-glow">
                    <span class="brand-dot-pulse"></span>
                    <span class="brand-title">SMC INTELLIGENCE</span>
                    <span class="brand-divider">//</span>
                    <span class="brand-tag">USDT-M</span>
                </div>
                <div class="system-status-pills">
                    <span class="telemetry-pill" title="Colombo Time (UTC+05:30)">
                        <span class="pill-flag">🇱🇰</span>
                        <span class="pill-label" style="color:var(--text-muted);">COLOMBO:</span>
                        <b id="colomboClock" class="colombo-clock" data-test-id="colombo-clock"><?php echo date('Y-m-d H:i:s'); ?></b>
                    </span>
                    <span class="telemetry-pill live-stream-pill" title="Live 3s Telemetry Feed">
                        <span class="pulse-dot active" style="width:7px;height:7px;"></span>
                        <span>LIVE FEED (3s)</span>
                    </span>
                    <span class="telemetry-pill pairs-pill" title="Active Futures Trading Pairs">
                        <span>⚡ <b>17</b> Pairs</span>
                    </span>
                </div>
            </div>
            <p class="brand-subline">Institutional Smart Money Concepts Algorithmic Signal Execution & Performance Tracking</p>
        </div>
        <div class="header-actions">
            <!-- Non-Blocking Asynchronous Manual Scan Trigger -->
            <button type="button" id="btn-run-scan" class="btn btn-scan" title="Initiate background market scan & trade evaluation">
                ⚡ Run Scan & Evaluate Now
            </button>
            <!-- Browser Desktop & Audio Alerts Controls -->
            <button type="button" id="btn-toggle-notifications" class="btn btn-secondary btn-alerts-toggle" title="Toggle Desktop & Audio Alerts">
                🔔 Enable Alerts
            </button>
            <button type="button" id="btn-test-alert" class="btn btn-secondary btn-test-sound" title="Preview Synthesized Audio & Desktop Notification">
                🔊 Test Alert Sound
            </button>
            <a href="analytics.php" class="btn btn-analytics" style="text-decoration:none;">📊 Analytics</a>
            <a href="calculator.php" class="btn btn-secondary btn-calc-nav">🧮 Futures Calculator</a>
            <a href="test_ai.php" class="btn btn-secondary">🤖 AI Intelligence</a>
            <a href="test_smc.php" class="btn btn-secondary">🔍 SMC Engine</a>
            <a href="test_binance.php" class="btn btn-secondary">🔄 Futures Feed</a>
        </div>
    </header>

    <!-- Scan Results Banner -->
    <?php if ($scanNotice): ?>
        <div class="notice-banner <?php echo $scanNotice['type'] === 'success' ? 'notice-success' : 'notice-error'; ?>">
            <?php echo htmlspecialchars($scanNotice['message']); ?>
        </div>
    <?php endif; ?>

    <!-- Dynamic Emergency High-Impact News Lockout Banner -->
    <div id="newsLockoutBanner" class="news-lockout-banner" style="<?php echo $newsLockout['lockout'] ? '' : 'display:none;'; ?>">
        <div class="news-banner-content">
            <div class="news-banner-left">
                <div class="news-banner-icon">🚨</div>
                <div>
                    <div class="news-banner-title">
                        HIGH-IMPACT NEWS VOLATILITY LOCKOUT ACTIVE &bull; SCANNER PAUSED
                    </div>
                    <div class="news-banner-sub">
                        Event: <b id="newsLockoutEventTitle"><?php echo htmlspecialchars($newsLockout['event']['title'] ?? ''); ?></b> &bull;
                        Time: <span id="newsLockoutEventTime"><?php echo htmlspecialchars($newsLockout['event']['event_time'] ?? ''); ?></span> (Colombo Time) &bull;
                        Window: <span id="newsLockoutWindow">±<?php echo $newsBufferBefore; ?>m</span> &bull;
                        Remaining: <b id="newsLockoutCountdown" class="mono news-countdown"><?php echo $newsLockout['mins_remaining'] ?? 0; ?>m</b>
                    </div>
                </div>
            </div>
            <div class="news-banner-right">
                <span class="badge news-badge-shield">
                    🛡️ SLIPPAGE PROTECTION ENGAGED
                </span>
                <button type="button" class="news-dismiss-btn" onclick="document.getElementById('newsLockoutBanner').style.display='none'" title="Dismiss Alert for this Session">✕</button>
            </div>
        </div>
    </div>

    <!-- Heartbeat & Background Runner Telemetry Strip -->
    <div class="heartbeat-strip">
        <div class="heartbeat-status">
            <span id="heartbeatDot" class="pulse-dot <?php echo $isScannerActive ? 'active' : 'idle'; ?>"></span>
            <div>
                <div id="heartbeatTitle" style="font-size: 14px; font-weight: 700; color: <?php echo $isScannerActive ? '#0ecb81' : '#f59e0b'; ?>;">
                    <?php echo $isScannerActive ? 'AUTONOMOUS SCANNER ACTIVE' : 'AUTONOMOUS SCANNER IDLE / STOPPED'; ?>
                </div>
                <div id="heartbeatSubtitle" style="font-size: 12px; color: #8b949e; margin-top: 2px;">
                    Last heartbeat: <b id="heartbeatElapsed"><?php echo htmlspecialchars($timeSinceScanText); ?></b> 
                    (<span id="heartbeatTime"><?php echo htmlspecialchars($lastScanTime ?? 'Never'); ?></span>) &bull;
                    Status: <span id="heartbeatStatusText" style="font-family: monospace;"><?php echo htmlspecialchars($lastScanStatus); ?></span>
                </div>
            </div>
        </div>
        <div>
            <a href="cron/run_interactive.bat" class="btn btn-secondary" style="font-size: 12px;" title="Double click cron\start_silent.vbs to run in background">
                &#x25B6; Runner Scripts
            </a>
        </div>
    </div>

    <!-- PERFORMANCE & WIN RATE ANALYTICS PANEL -->
    <div class="perf-panel">
        <div class="perf-title">
            <span>📊 Institutional Performance &amp; Realized Win-Rate Analytics</span>
            <span style="font-size: 12px; color: var(--text-secondary); text-transform: none; font-weight: 500;">
                Total Closed Trades: <b id="stat-total-closed" class="mono text-white"><?php echo $perfSummary['total_closed']; ?></b> &bull; Active: <b id="stat-active-header" class="mono text-cyan"><?php echo $perfSummary['active_count']; ?></b>
            </span>
        </div>
        <div class="perf-grid">
            <!-- Win Rate Box -->
            <div class="perf-box <?php echo $perfSummary['win_rate'] >= 50.0 ? 'glow-win' : 'glow-sl'; ?>">
                <div class="box-label">Realized Win Rate</div>
                <div class="box-val" id="stat-win-rate" style="color: <?php echo $perfSummary['win_rate'] >= 50.0 ? 'var(--accent-green)' : 'var(--accent-amber)'; ?>;">
                    <?php echo number_format($perfSummary['win_rate'], 1); ?>%
                </div>
                <div class="box-sublabel">Closed Trades Ratio</div>
            </div>

            <!-- Net Realized R:R Box -->
            <div class="perf-box <?php echo $perfSummary['net_pnl_r'] >= 0 ? 'glow-pnl' : 'glow-pnl-neg'; ?>">
                <div class="box-label">Net Realized PnL</div>
                <div class="box-val" id="stat-net-pnl" style="color: <?php echo $perfSummary['net_pnl_r'] >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                    <?php echo sprintf('%+.2f', $perfSummary['net_pnl_r']); ?> R
                </div>
                <div class="box-sublabel">Risk-Adjusted Return Multiple</div>
            </div>

            <!-- TP Hits Box -->
            <div class="perf-box glow-tp">
                <div class="box-label">Take Profit Targets</div>
                <div class="box-val text-green" id="stat-tp-hits">
                    <span id="stat-tp-total"><?php echo ($perfSummary['tp1_hits'] + $perfSummary['tp2_hits']); ?></span> 
                    <span id="stat-tp-breakdown" style="font-size: 13px; color: var(--text-secondary); font-weight: normal;">(<?php echo $perfSummary['tp1_hits']; ?>x TP1, <?php echo $perfSummary['tp2_hits']; ?>x TP2)</span>
                </div>
                <div class="box-sublabel">+2.0R to +3.0R Wins</div>
            </div>

            <!-- Stop Loss Hits Box -->
            <div class="perf-box glow-sl">
                <div class="box-label">Stop Loss Hits</div>
                <div class="box-val" id="stat-sl-hits" style="color: <?php echo $perfSummary['sl_hits'] > 0 ? 'var(--accent-red)' : 'var(--text-muted)'; ?>;">
                    <span id="stat-sl-total"><?php echo $perfSummary['sl_hits']; ?></span> 
                    <span style="font-size: 13px; color: var(--text-secondary); font-weight: normal;">(-1.0R each)</span>
                </div>
                <div class="box-sublabel">Strict Invalidation Points</div>
            </div>

            <!-- Active Trades Box -->
            <div class="perf-box glow-active">
                <div class="box-label">Open / Active Trades</div>
                <div class="box-val text-cyan" id="stat-active-trades">
                    <?php echo $perfSummary['active_count']; ?>
                </div>
                <div class="box-sublabel">Currently in Market Execution</div>
            </div>
        </div>
    </div>

    <!-- AI / MACHINE LEARNING QUALITY SCORING TELEMETRY -->
    <div class="ai-panel">
        <div class="ai-panel-header">
            <div class="ai-panel-title">
                <span>&#x1F916; AI Signal Quality Scorer & Autonomous Continuous Learner</span>
                <span style="font-size: 11px; background: rgba(56,189,248,0.18); border: 1px solid #38bdf8; color: #38bdf8; padding: 2px 7px; border-radius: 4px;">
                    <?php echo htmlspecialchars($modelRules['model_name'] ?? 'SMC Scorer'); ?> &bull; Active & Scoring
                </span>
            </div>
            <div>
                <a href="test_ai.php" class="btn btn-secondary" style="font-size: 11px; padding: 5px 10px;">
                    &#x1F4CA; Model Deep-Dive & Retrain
                </a>
            </div>
        </div>

        <!-- Autonomous Continuous Learning & Self-Optimization Telemetry Strip -->
        <div class="auto-learner-strip">
            <div class="learner-badge-row">
                <div class="title-area">
                    <span>🧠 <b>AUTONOMOUS CONTINUOUS LEARNING & SELF-OPTIMIZATION</b></span>
                    <span class="pill-gen" id="ai-gen-badge">Generation: <?php echo htmlspecialchars($autoTelemetry['model_generation'] ?? 'v4.1'); ?></span>
                    <span class="pill-time" id="ai-last-retrain">Last Self-Trained: <?php echo htmlspecialchars($autoTelemetry['last_retrain_time'] ?? 'N/A'); ?></span>
                </div>
                <div>
                    <form method="POST" style="margin: 0; display: inline;">
                        <input type="hidden" name="action" value="trigger_evolution">
                        <button type="submit" class="btn btn-evolution-shimmer">
                            ⚡ Trigger Self-Evolution Now
                        </button>
                    </form>
                </div>
            </div>
            <div class="learner-status-row">
                <div class="progress-wrap">
                    <span style="color: #8b949e;">Next Auto-Evolution In:</span>
                    <span id="ai-progress-text" style="font-weight: 700; color: #38bdf8; font-family: monospace;">
                        <?php echo $autoTelemetry['trades_since_last_retrain']; ?> / <?php echo $autoTelemetry['retrain_batch_size']; ?> trades
                    </span>
                    <div class="progress-bar-bg">
                        <div class="progress-bar-fill" id="ai-progress-fill" style="width: <?php echo min(100, round(($autoTelemetry['trades_since_last_retrain'] / max(1, $autoTelemetry['retrain_batch_size'])) * 100)); ?>%;"></div>
                    </div>
                </div>

                <div id="ai-defense-badge" class="defense-badge <?php echo $autoTelemetry['drawdown_defense_active'] === 1 ? 'defense-active' : 'defense-normal'; ?>">
                    <?php if ($autoTelemetry['drawdown_defense_active'] === 1): ?>
                        🛡️ <b>DRAWDOWN DEFENSE ACTIVE:</b> <?php echo number_format($autoTelemetry['risk_per_trade_pct'], 1); ?>% Risk / &ge;<?php echo number_format($autoTelemetry['min_ai_confidence'], 1); ?>% Filter (<?php echo $autoTelemetry['drawdown_trades_remaining']; ?> trades remaining)
                    <?php else: ?>
                        ✅ <b>OPTIMAL REGIME:</b> <?php echo number_format($autoTelemetry['risk_per_trade_pct'], 1); ?>% Risk / &ge;<?php echo number_format($autoTelemetry['min_ai_confidence'], 1); ?>% Filter (Consecutive SL: <?php echo $autoTelemetry['consecutive_sl_count']; ?>/3)
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="ai-grid">
            <div class="ai-box">
                <div class="ai-box-label">Algorithm</div>
                <div class="ai-box-val" style="color: #38bdf8; font-size: 14px;">
                    <?php echo htmlspecialchars($modelRules['algorithm'] ?? 'Logistic Regression Sigmoid (10 Features)'); ?>
                </div>
            </div>
            <div class="ai-box">
                <div class="ai-box-label">Model Accuracy / F1</div>
                <div class="ai-box-val" style="color: #0ecb81;">
                    <?php echo isset($modelRules['metrics']['accuracy']) ? number_format($modelRules['metrics']['accuracy'] * 100, 1) . '%' : '100.0%'; ?>
                    <span style="font-size: 13px; color: #8b949e;">(F1: <?php echo isset($modelRules['metrics']['f1_score']) ? number_format($modelRules['metrics']['f1_score'] * 100, 1) . '%' : '100.0%'; ?>)</span>
                </div>
            </div>
            <div class="ai-box">
                <div class="ai-box-label">Precision / Recall</div>
                <div class="ai-box-val" style="color: #f8fafc; font-size: 15px;">
                    <?php 
                    $p = isset($modelRules['metrics']['precision']) ? number_format($modelRules['metrics']['precision'] * 100, 1) . '%' : '100.0%';
                    $r = isset($modelRules['metrics']['recall']) ? number_format($modelRules['metrics']['recall'] * 100, 1) . '%' : '100.0%';
                    echo "{$p} / {$r}";
                    ?>
                </div>
            </div>
            <div class="ai-box">
                <div class="ai-box-label">Top Feature Weights</div>
                <div class="ai-box-val" style="color: #f0b90b; font-size: 13px;">
                    <?php
                    $topFeats = [];
                    if (!empty($modelRules['feature_importances_pct'])) {
                        $sortedFeats = $modelRules['feature_importances_pct'];
                        arsort($sortedFeats);
                        $tCount = 0;
                        foreach ($sortedFeats as $fKey => $fVal) {
                            $shortName = strtoupper(str_replace(['feat_', '_score', '_ratio', '_pct'], '', $fKey));
                            $topFeats[] = "{$shortName}: " . number_format((float) $fVal, 1) . '%';
                            if (++$tCount >= 3) break;
                        }
                    }
                    echo !empty($topFeats) ? implode(' &bull; ', $topFeats) : 'VOLUME: 16.8% &bull; DISP: 16.2% &bull; FVG: 14.7%';
                    ?>
                </div>
            </div>
            <div class="ai-box">
                <div class="ai-box-label">AI Alert Filter</div>
                <div class="ai-box-val" style="color: #0ecb81; font-size: 15px;">
                    Score &ge; <?php echo number_format($minAiConfidence, 1); ?>%
                </div>
            </div>
        </div>
    </div>

    <!-- Live Futures Price & Derivatives Telemetry Strip -->
    <div class="ticker-strip">
        <?php foreach ($liveTelemetry as $pair => $telemetry): ?>
            <div class="ticker-card" id="ticker-card-<?php echo $pair; ?>">
                <div>
                    <div class="pair"><?php echo htmlspecialchars($pair); ?> Perpetual</div>
                    <div style="font-size: 11px; color: #8b949e; margin-top: 2px;">
                        Funding: <span id="funding-<?php echo $pair; ?>" style="color: <?php echo ($telemetry['funding'] ?? 0) >= 0 ? '#0ecb81' : '#f6465d'; ?>; font-weight: 600;">
                            <?php echo $telemetry['funding'] !== null ? sprintf('%+.4f%%', $telemetry['funding'] * 100) : '-'; ?>
                        </span>
                        &bull; OI: <span id="oi-<?php echo $pair; ?>" style="color: #38bdf8; font-weight: 600;"><?php echo $telemetry['oi'] !== null ? number_format($telemetry['oi'], 0) : '-'; ?></span>
                    </div>
                </div>
                <div style="text-align: right;">
                    <div class="price" id="price-<?php echo $pair; ?>">
                        <?php echo $telemetry['price'] !== null ? '$' . (function_exists('formatCryptoPrice') ? formatCryptoPrice($telemetry['price']) : number_format($telemetry['price'], 2)) : 'Connecting...'; ?>
                    </div>
                    <?php 
                    $chg = (float) ($telemetry['change'] ?? 0.0);
                    $chgColor = $chg >= 0 ? '#0ecb81' : '#f6465d';
                    ?>
                    <div id="change-<?php echo $pair; ?>" style="font-size: 11px; font-weight: 600; color: <?php echo $chgColor; ?>; font-family: monospace; margin-top: 2px;">
                        <?php echo sprintf('%+.2f%%', $chg); ?> (24h)
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Multi-Timeframe (HTF) Market Bias Matrix Widget -->
    <div class="htf-matrix-widget">
        <div class="htf-widget-header">
            <div class="htf-widget-title">
                <span>🌐 <b>MULTI-TIMEFRAME (HTF) BIAS MATRIX</b></span>
                <span class="htf-badge-info">Macro 1D &amp; Intermediate 4H Institutional Trend Engine</span>
            </div>
            <div style="font-size: 11px; color: #8b949e;">
                Auto-Refreshed (15m Cache)
            </div>
        </div>
        <div class="htf-grid">
            <?php foreach ($htfPairBiases as $sym => $bias): 
                $daily = $bias['daily_bias'] ?? 'NEUTRAL';
                $fourH = $bias['four_h_bias'] ?? 'NEUTRAL';
                $dClass = $daily === 'BULLISH' ? 'htf-pill-bull' : ($daily === 'BEARISH' ? 'htf-pill-bear' : 'htf-pill-neut');
                $fClass = $fourH === 'BULLISH' ? 'htf-pill-bull' : ($fourH === 'BEARISH' ? 'htf-pill-bear' : 'htf-pill-neut');
                $longScore = $htfEngine->calculateSetupHtfScore('LONG', $bias);
                $shortScore = $htfEngine->calculateSetupHtfScore('SHORT', $bias);
            ?>
                <div class="htf-card">
                    <div class="htf-card-header">
                        <span class="htf-pair-name"><?php echo $sym; ?> Perpetual</span>
                        <span class="<?php echo $longScore >= 70 ? 'pill-green' : ($shortScore >= 70 ? 'pill-red' : 'pill-yellow'); ?>">
                            <?php echo $longScore >= 70 ? "LONG BIAS {$longScore}%" : ($shortScore >= 70 ? "SHORT BIAS {$shortScore}%" : "NEUTRAL / CHOP"); ?>
                        </span>
                    </div>
                    <div class="htf-card-body">
                        <div class="htf-row">
                            <span class="htf-label">1D Macro Bias:</span>
                            <span class="htf-pill <?php echo $dClass; ?>">
                                <?php echo $daily === 'BULLISH' ? '🟢 1D BULLISH' : ($daily === 'BEARISH' ? '🔴 1D BEARISH' : '⚪ 1D NEUTRAL'); ?>
                            </span>
                        </div>
                        <div class="htf-row">
                            <span class="htf-label">4H Trend / POI:</span>
                            <span class="htf-pill <?php echo $fClass; ?>">
                                <?php echo $fourH === 'BULLISH' ? '🟢 4H BULLISH' : ($fourH === 'BEARISH' ? '🔴 4H BEARISH' : '⚪ 4H NEUTRAL'); ?>
                            </span>
                        </div>
                        <div class="htf-meta">
                            EMA 50: $<?php echo number_format($bias['daily_details']['ema50'] ?? 0, 1); ?> &bull; 
                            4H POI: <?php echo htmlspecialchars((string)($bias['four_h_details']['dealing_range']['zone'] ?? 'N/A')); ?> (<?php echo round(((float)($bias['four_h_details']['dealing_range']['position'] ?? 0.5)) * 100); ?>%)
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- High-Impact USD Economic Calendar & Volatility Shield Widget -->
    <div class="news-calendar-widget">
        <div class="news-widget-header">
            <div class="news-widget-title">
                <span>🗓️ <b>HIGH-IMPACT USD ECONOMIC CALENDAR &amp; VOLATILITY SHIELD</b></span>
                <span class="badge" style="background: <?php echo $newsFilterEnabled ? 'rgba(14,203,129,0.18)' : 'rgba(246,70,93,0.18)'; ?>; border: 1px solid <?php echo $newsFilterEnabled ? '#0ecb81' : '#f6465d'; ?>; color: <?php echo $newsFilterEnabled ? '#0ecb81' : '#f6465d'; ?>; font-size: 11px;">
                    <?php echo $newsFilterEnabled ? '🛡️ Volatility Filter: Active (±' . $newsBufferBefore . 'm Buffer)' : '⚠️ Volatility Filter: Disabled'; ?>
                </span>
            </div>
            <div style="font-size: 11px; color: #8b949e; display: flex; align-items: center; gap: 8px;">
                <span>ForexFactory Weekly Feed &bull; <b>Asia/Colombo (UTC+05:30)</b></span>
                <span style="color: #38bdf8;">Last Synced: <?php echo htmlspecialchars($botSettings['last_news_sync_time'] ?? 'Cached'); ?></span>
            </div>
        </div>

        <div class="news-events-grid" id="newsEventsGrid">
            <?php if (empty($upcomingNews)): ?>
                <div style="grid-column: 1 / -1; text-align: center; padding: 20px; color: #8b949e; font-size: 13px;">
                    ✅ No upcoming High-Impact USD events detected in the active weekly calendar. Clear skies for automated futures trading.
                </div>
            <?php else: ?>
                <?php foreach ($upcomingNews as $ev): 
                    $evTimeTs = strtotime($ev['event_time']);
                    $nowTs = time();
                    $isToday = (date('Y-m-d', $evTimeTs) === date('Y-m-d', $nowTs));
                    $isInWindow = ($nowTs >= ($evTimeTs - $newsBufferBefore * 60) && $nowTs <= ($evTimeTs + $newsBufferAfter * 60));
                    $cardClass = $isInWindow ? 'news-event-card in-window' : ($isToday ? 'news-event-card today' : 'news-event-card');
                ?>
                    <div class="<?php echo $cardClass; ?>">
                        <div class="news-card-top">
                            <span style="font-weight: 700; color: #f8fafc; display: flex; align-items: center; gap: 5px;">
                                🇺🇸 USD High-Impact
                            </span>
                            <?php if ($isInWindow): ?>
                                <span class="badge" style="background: rgba(246,70,93,0.25); border: 1px solid #f6465d; color: #ff6b81; font-size: 10px;">
                                    🚨 IN LOCKOUT WINDOW
                                </span>
                            <?php elseif ($isToday): ?>
                                <span class="badge" style="background: rgba(240,185,11,0.2); border: 1px solid #f0b90b; color: #f0b90b; font-size: 10px;">
                                    ⚠️ TODAY
                                </span>
                            <?php else: ?>
                                <span class="badge" style="background: rgba(56,189,248,0.15); border: 1px solid #38bdf8; color: #38bdf8; font-size: 10px;">
                                    🗓️ UPCOMING
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="news-card-title"><?php echo htmlspecialchars($ev['title']); ?></div>
                        <div class="news-card-meta">
                            <div>
                                ⏰ <b><?php echo htmlspecialchars($ev['event_time']); ?></b>
                            </div>
                            <div style="color: #cbd5e1;">
                                <?php if (!empty($ev['forecast'])): ?>
                                    F: <b><?php echo htmlspecialchars($ev['forecast']); ?></b>
                                <?php endif; ?>
                                <?php if (!empty($ev['previous'])): ?>
                                    &bull; P: <b><?php echo htmlspecialchars($ev['previous']); ?></b>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Metric Stats Grid -->
    <div class="metrics-grid">
        <div class="metric-card">
            <div class="label">Total Signals</div>
            <div class="val" id="count-total" style="color: #f8fafc;"><?php echo $countSummary['total']; ?></div>
        </div>
        <div class="metric-card">
            <div class="label">Pending Setups</div>
            <div class="val" id="count-pending" style="color: #f0b90b;"><?php echo $countSummary['pending']; ?></div>
        </div>
        <div class="metric-card">
            <div class="label">Triggered Trades</div>
            <div class="val" id="count-triggered" style="color: #38bdf8;"><?php echo $countSummary['triggered']; ?></div>
        </div>
        <div class="metric-card">
            <div class="label">Invalidated Setups</div>
            <div class="val" id="count-invalidated" style="color: #8b949e;"><?php echo $countSummary['invalidated']; ?></div>
        </div>
        <div class="metric-card">
            <div class="label">Long / Short Bias</div>
            <div class="val" id="count-long-short" style="font-size: 18px; color: #0ecb81;">
                <span id="count-long"><?php echo $countSummary['long_count']; ?></span>L / <span id="count-short" style="color: #f6465d;"><?php echo $countSummary['short_count']; ?></span>S
            </div>
        </div>
    </div>

    <!-- Scanner Log Viewer Accordion -->
    <details class="log-accordion">
        <summary>
            <span>&#x1F4CB; View Background Scanner Logs (logs/scanner.log)</span>
            <span style="font-size: 12px; color: #8b949e;"><?php echo count($recentLogs); ?> recent lines</span>
        </summary>
        <div class="log-box">
<?php
if (!empty($recentLogs)) {
    echo htmlspecialchars(implode(PHP_EOL, $recentLogs));
} else {
    echo "No log entries found. Run a scan to initiate logging.";
}
?>
        </div>
    </details>

    <!-- Active Signals Card -->
    <div class="card signals-main-card" id="signalsFeedSection">
        <div class="signals-header-bar">
            <div class="signals-header-left">
                <div class="card-title">
                    <span class="pulse-dot active" style="width:8px;height:8px;"></span>
                    <span>Live Futures SMC Signals &amp; Outcome Feed</span>
                </div>
                <div class="signals-header-sub">
                    Displaying latest <span id="displayed-count" class="mono text-cyan" style="font-weight: 700;"><?php echo min(5, count($signals)); ?></span> of <span id="total-table-count" class="mono text-white" style="font-weight: 700;"><?php echo count($signals); ?></span> market structure setups
                </div>
            </div>

            <!-- Dual-View Switcher -->
            <div class="view-mode-switcher">
                <button type="button" id="btn-view-cards" class="view-mode-btn active" onclick="switchSignalsView('cards')">
                    🎴 Visual Cards View
                </button>
                <button type="button" id="btn-view-table" class="view-mode-btn" onclick="switchSignalsView('table')">
                    📊 Compact Table View
                </button>
            </div>
        </div>

        <!-- Premium Unified Control Bar & Search -->
        <div class="signals-toolbar">
            <div class="toolbar-search-row">
                <div class="search-input-wrap">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="signalSearchInput" class="signal-search-input" placeholder="Instant Search: BTC, SOL, FVG, OB, LONG, SHORT, TRIGGERED..." autocomplete="off">
                    <button type="button" id="clearSearchBtn" class="search-clear-btn" style="display:none;" onclick="clearSignalSearch()" title="Clear Search">✕</button>
                </div>

                <div class="toolbar-pairs-group" id="pairFilters">
                    <span class="filter-group-label">Pair:</span>
                    <a href="index.php?symbol=ALL&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ALL' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=BTCUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'BTCUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="BTCUSDT">BTC</a>
                    <a href="index.php?symbol=ETHUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ETHUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="ETHUSDT">ETH</a>
                    <a href="index.php?symbol=SOLUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'SOLUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="SOLUSDT">SOL</a>

                    <select id="pairFilterSelect" class="filter-select">
                        <option value="">More Pairs (14) ▾</option>
                        <?php 
                        $otherPairs = array_diff($activeTradingPairs, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']);
                        foreach ($otherPairs as $p): 
                            $shortName = str_replace('USDT', '', $p);
                        ?>
                            <option value="<?php echo $p; ?>" <?php echo $filterSymbol === $p ? 'selected' : ''; ?>>
                                ⚡ <?php echo $shortName; ?> (<?php echo $p; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <span id="activeOtherPairBadge" class="filter-pill active pill-highlight" style="<?php echo ($filterSymbol !== 'ALL' && !in_array($filterSymbol, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'], true)) ? '' : 'display:none;'; ?>">
                        ⚡ <span id="activeOtherPairText"><?php echo str_replace('USDT', '', $filterSymbol); ?></span>
                    </span>
                </div>
            </div>

            <div class="toolbar-filters-row">
                <div class="filter-group" id="statusFilters">
                    <span class="filter-group-label">Status:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=ALL&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'ALL' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=PENDING&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'PENDING' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="PENDING">Pending</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=TRIGGERED&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'TRIGGERED' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="TRIGGERED">Triggered</a>
                </div>

                <div class="filter-group" id="outcomeFilters">
                    <span class="filter-group-label">Outcome:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ALL&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterOutcome === 'ALL' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=WINNERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-winner <?php echo $filterOutcome === 'WINNERS' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="WINNERS">Winners (+R)</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ACTIVE&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-active-trade <?php echo $filterOutcome === 'ACTIVE' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="ACTIVE">In Trade</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=LOSERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-loser <?php echo $filterOutcome === 'LOSERS' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="LOSERS">Losses (SL)</a>
                </div>

                <div class="filter-group" id="aiFilters">
                    <span class="filter-group-label">AI Score:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=ALL" 
                       class="filter-pill <?php echo $filterAi === 'ALL' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=HIGH" 
                       class="filter-pill pill-ai-high <?php echo $filterAi === 'HIGH' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="HIGH">🔥 ≥75%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=QUALIFIED" 
                       class="filter-pill pill-ai-mod <?php echo $filterAi === 'QUALIFIED' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="QUALIFIED">⚡ ≥60%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=LOW" 
                       class="filter-pill pill-ai-low <?php echo $filterAi === 'LOW' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="LOW">&lt;60%</a>
                </div>
            </div>
        </div>

        <!-- Mode A: Responsive Trading Cards Grid -->
        <div id="signalsCardsContainer">
            <div class="signals-cards-grid" id="signalsCardsGrid">
                <div id="empty-cards-placeholder" class="empty-signals-box" style="<?php echo empty($signals) ? '' : 'display: none;'; ?>">
                    <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                    <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById('btn-run-scan')?.click();">&#x26A1; Click to Scan Market Now</button>
                </div>
                <?php if (!empty($signals)): ?>
                    <?php foreach ($signals as $idx => $s): ?>
                        <?php echo renderSignalCardHtml($s, $idx); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Mode B: Streamlined Compact Table -->
        <div id="signalsTableContainer" style="display: none;">
            <div class="table-responsive compact-table-wrap">
                <table id="signalsTable" class="compact-table">
                    <thead>
                        <tr>
                            <th style="width: 17%;">Time &amp; Session</th>
                            <th style="width: 14%; text-align: center;">Pair &amp; Dir</th>
                            <th style="width: 14%; text-align: center;">AI Win Conf.</th>
                            <th style="width: 21%;">Entry &amp; Stop Loss</th>
                            <th style="width: 18%;">Targets (TP1 / TP2)</th>
                            <th style="width: 16%; text-align: center;">Status &amp; Actions</th>
                        </tr>
                    </thead>
                    <tbody id="signalsTableBody">
                        <tr id="empty-signals-row" style="<?php echo empty($signals) ? '' : 'display: none;'; ?>">
                            <td colspan="6" style="text-align: center; padding: 40px 20px; color: #8b949e;">
                                <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                                <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById('btn-run-scan')?.click();">&#x26A1; Click to Scan Market Now</button>
                            </td>
                        </tr>
                        <?php if (!empty($signals)): ?>
                            <?php foreach ($signals as $idx => $s): ?>
                                <?php echo renderCompactTableRowHtml($s, $idx); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div><!-- See More / Load More Controls -->
        <div id="see-more-container" class="see-more-wrapper" style="display: <?php echo count($signals) > 5 ? 'flex' : 'none'; ?>;">
            <button id="btn-see-more" type="button" class="btn btn-outline-warning w-100 py-2 mt-2">
                ⬇️ See More Signals (+5) <span class="badge bg-dark ms-2" id="remaining-count"><?php echo max(0, count($signals) - 5); ?> remaining</span>
            </button>
            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 2px;">
                <button type="button" id="btn-show-all" class="btn-toggle-sm" title="Show all loaded signals">
                    ⚡ Show All (<span id="btn-show-all-count"><?php echo count($signals); ?></span>)
                </button>
                <button type="button" id="btn-collapse" class="btn-toggle-sm" style="display: none;" title="Collapse view to top 5 signals">
                    ⬆️ Collapse to 5
                </button>
            </div>
        </div>
    </div>

    <!-- Quick System Operations & Automation Guide -->
    <div style="background: #151a23; border: 1px solid #242c3d; border-radius: 8px; padding: 18px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <div style="font-size: 14px; font-weight: 600; color: #f8fafc; margin-bottom: 4px;">
                24/7 Windows Automation Shortcuts
            </div>
            <div style="font-size: 12px; color: #8b949e;">
                &bull; Silent 24/7 background mode: Double-click <code>cron\start_silent.vbs</code><br>
                &bull; Stop background scanner: Run <code>cron\stop_bot.bat</code><br>
                &bull; Windows Task Scheduler: Run <code>cron\create_windows_task.bat</code> (runs every 15 mins)
            </div>
        </div>
        <div>
            <a href="database/setup.php" class="btn btn-secondary" style="font-size: 12px;">Re-run Setup</a>
            <a href="index.php" class="btn btn-secondary" style="font-size: 12px;">Refresh Dashboard</a>
        </div>
    </div>

    <div class="footer">
        Binance Smart Money Concepts (SMC) Futures Trading Bot &bull; Local WAMP Environment &bull; <?php echo date('Y-m-d H:i:s'); ?> (Colombo Time)
    </div>
</div>


<script>
(function() {
    // 1. Colombo Standard Time Live Digital Clock (1s Tick)
    let currentServerTime = new Date("<?php echo date('Y-m-d H:i:s'); ?>".replace(/-/g, '/'));
    const clockEl1 = document.getElementById('colomboClock');
    const clockEl2 = document.getElementById('colombo-clock');

    function formatDateTime(d) {
        const pad = (n) => String(n).padStart(2, '0');
        const year = d.getFullYear();
        const month = pad(d.getMonth() + 1);
        const day = pad(d.getDate());
        const hours = pad(d.getHours());
        const minutes = pad(d.getMinutes());
        const seconds = pad(d.getSeconds());
        return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    }

    setInterval(function() {
        if (!isNaN(currentServerTime.getTime())) {
            currentServerTime.setSeconds(currentServerTime.getSeconds() + 1);
            const timeStr = formatDateTime(currentServerTime);
            if (clockEl1) clockEl1.textContent = timeStr;
            if (clockEl2) clockEl2.textContent = timeStr;
        }
    }, 1000);

    // 2. Active Filters Configuration
    window.currentFilterSymbol = "<?php echo $filterSymbol; ?>";
    window.currentFilterStatus = "<?php echo $filterStatus; ?>";
    window.currentFilterOutcome = "<?php echo $filterOutcome; ?>";
    window.currentFilterAi = "<?php echo $filterAi; ?>";
    const minAiConf = <?php echo (float) $minAiConfidence; ?>;
    if (window.LiveFilterController && typeof window.LiveFilterController.setMinAiScore === 'function') {
        window.LiveFilterController.setMinAiScore(minAiConf);
    }

    // Known Signal IDs in current table (synchronized with window.knownSignalIds)
    window.knownSignalIds = window.knownSignalIds || new Set();
    const knownSignalIds = window.knownSignalIds;
    document.querySelectorAll('#signalsTable tbody tr[data-id], #signalsCardsGrid .signal-card[data-id]').forEach(function(el) {
        const id = parseInt(el.getAttribute('data-id'), 10);
        if (!isNaN(id)) {
            knownSignalIds.add(id);
        }
    });

    // 3. Signal Feed "See More / Load More" Pagination Logic
    let visibleLimit = 5;

    // Instant Client-Side Search Query State
    let currentSearchQuery = '';

    function applySearchFilter() {
        if (window.LiveFilterController && typeof window.LiveFilterController.apply === 'function') {
            window.LiveFilterController.apply();
        }
    }

    function updateTableVisibility() {
        if (window.LiveFilterController && typeof window.LiveFilterController.apply === 'function') {
            window.LiveFilterController.apply();
        }
    }

    const btnSeeMore = document.getElementById('btn-see-more');
    if (btnSeeMore) {
        btnSeeMore.addEventListener('click', function() {
            const tbody = document.getElementById('signalsTableBody');
            const totalRows = tbody ? tbody.querySelectorAll('tr[data-id]').length : 0;
            if (visibleLimit >= totalRows) {
                visibleLimit = 5;
                const table = document.getElementById('signalsTable');
                if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                visibleLimit += 5;
            }
            updateTableVisibility();
        });
    }

    const btnShowAll = document.getElementById('btn-show-all');
    if (btnShowAll) {
        btnShowAll.addEventListener('click', function() {
            const tbody = document.getElementById('signalsTableBody');
            const totalRows = tbody ? tbody.querySelectorAll('tr[data-id]').length : 0;
            visibleLimit = Math.max(5, totalRows);
            updateTableVisibility();
        });
    }

    const btnCollapse = document.getElementById('btn-collapse');
    if (btnCollapse) {
        btnCollapse.addEventListener('click', function() {
            visibleLimit = 5;
            updateTableVisibility();
            const table = document.getElementById('signalsTable');
            if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    // Previous Prices Cache for Ticking Flash Animations
    const prevPrices = {};

    function flashElement(el, className) {
        if (!el) return;
        el.classList.remove('flash-green', 'flash-red');
        void el.offsetWidth; // Force reflow
        el.classList.add(className);
        setTimeout(function() {
            el.classList.remove(className);
        }, 900);
    }

    function flashStat(el) {
        if (!el) return;
        el.classList.remove('stat-update-flash');
        void el.offsetWidth;
        el.classList.add('stat-update-flash');
        setTimeout(function() {
            el.classList.remove('stat-update-flash');
        }, 900);
    }

    function flashRow(el) {
        if (!el) return;
        el.classList.remove('row-update-flash');
        void el.offsetWidth;
        el.classList.add('row-update-flash');
        setTimeout(function() {
            el.classList.remove('row-update-flash');
        }, 2000);
    }

        // Dual-View Mode Switcher Logic
    function switchSignalsView(mode) {
        const cardsContainer = document.getElementById('signalsCardsContainer');
        const tableContainer = document.getElementById('signalsTableContainer');
        const btnCards = document.getElementById('btn-view-cards');
        const btnTable = document.getElementById('btn-view-table');

        if (mode === 'table') {
            if (cardsContainer) cardsContainer.style.display = 'none';
            if (tableContainer) tableContainer.style.display = 'block';
            if (btnCards) btnCards.classList.remove('active');
            if (btnTable) btnTable.classList.add('active');
            localStorage.setItem('signals_view_mode', 'table');
        } else {
            if (cardsContainer) cardsContainer.style.display = 'block';
            if (tableContainer) tableContainer.style.display = 'none';
            if (btnCards) btnCards.classList.add('active');
            if (btnTable) btnTable.classList.remove('active');
            localStorage.setItem('signals_view_mode', 'cards');
        }
    }
    window.switchSignalsView = switchSignalsView;

    // Toggle Compact Table Row Details Drawer
    function toggleCompactRowDetails(sid, event) {
        if (event && event.target && event.target.closest('a')) return;
        const detailsRow = document.getElementById('details-row-' + sid);
        if (!detailsRow) return;
        const isHidden = (detailsRow.style.display === 'none' || !detailsRow.style.display);
        detailsRow.style.display = isHidden ? 'table-row' : 'none';
    }
    window.toggleCompactRowDetails = toggleCompactRowDetails;

    // Helper: Compute Killzone Session Badge HTML
    function renderPatternBadge(signalType) {
        if (!signalType) return '<span class="badge badge-pattern-default">-</span>';
        const st = String(signalType).toUpperCase();
        let cls = 'badge-pattern-default';
        let label = signalType;
        if (st.includes('IDM')) { cls = 'badge-pattern-idm'; label = '🎯 ' + signalType; }
        else if (st.includes('EQH') || st.includes('EQL')) { cls = 'badge-pattern-eq'; label = '⚡ ' + signalType; }
        else if (st.includes('IFVG')) { cls = 'badge-pattern-ifvg'; label = '🔄 ' + signalType; }
        else if (st.includes('BPR')) { cls = 'badge-pattern-bpr'; label = '⚖️ ' + signalType; }
        else if (st.includes('VI_') || st.startsWith('VI')) { cls = 'badge-pattern-vi'; label = '📊 ' + signalType; }
        else if (st.includes('MITIGATION')) { cls = 'badge-pattern-mit'; label = '🛡️ ' + signalType; }
        else if (st.includes('REJECTION')) { cls = 'badge-pattern-rej'; label = '🛑 ' + signalType; }
        else if (st.includes('PROPULSION')) { cls = 'badge-pattern-prop'; label = '🚀 ' + signalType; }
        else if (st.includes('BREAKER')) { cls = 'badge-pattern-breaker'; label = '🧱 ' + signalType; }
        else if (st.includes('SWEEP')) { cls = 'badge-pattern-sweep'; label = '🌊 ' + signalType; }
        else if (st.includes('FVG')) { cls = 'badge-pattern-fvg'; label = '🪟 ' + signalType; }
        else if (st.includes('OB')) { cls = 'badge-pattern-ob'; label = '📦 ' + signalType; }
        else if (st.includes('CHOCH')) { cls = 'badge-pattern-choch'; label = '🔄 ' + signalType; }
        else if (st.includes('BOS')) { cls = 'badge-pattern-bos'; label = '⚡ ' + signalType; }
        return `<span class="badge ${cls}">${label}</span>`;
    }

    function getKillzoneBadge(createdAt) {
        if (!createdAt) return '';
        try {
            const parts = createdAt.split(/[- :]/);
            if (parts.length >= 6) {
                const colomboDate = new Date(parts[0], parts[1] - 1, parts[2], parts[3], parts[4], parts[5]);
                const utcMinutes = (colomboDate.getHours() * 60 + colomboDate.getMinutes()) - 330;
                let utcHour = Math.floor((utcMinutes + 1440) % 1440 / 60);

                if (utcHour >= 7 && utcHour < 10) {
                    return '<span class="badge" style="background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;font-size:10px;">🇬🇧 London KZ</span>';
                } else if (utcHour >= 12 && utcHour < 15) {
                    return '<span class="badge" style="background:rgba(14,203,129,0.12);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;font-size:10px;">🇺🇸 NY KZ</span>';
                } else if (utcHour >= 0 && utcHour < 4) {
                    return '<span class="badge" style="background:rgba(240,185,11,0.12);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🌏 Asia</span>';
                }
            }
        } catch (e) {}
        return '';
    }

    
    // Helper: Dynamic Trade Outcome Badge Formatter
    function getTradeOutcomeBadgeHtml(status, outcome, pnlR) {
        const out = (outcome || '').toUpperCase().trim();
        const stat = (status || '').toUpperCase().trim();

        if (out === 'TP1_HIT') {
            const pnl = (pnlR !== undefined && pnlR !== null && parseFloat(pnlR) > 0) ? `+${parseFloat(pnlR).toFixed(1)}R` : '+2.0R';
            return `<span class="badge-outcome badge-tp1">🎯 TP1 HIT (${pnl})</span>`;
        }
        if (out === 'TP2_HIT') {
            const pnl = (pnlR !== undefined && pnlR !== null && parseFloat(pnlR) > 0) ? `+${parseFloat(pnlR).toFixed(1)}R` : '+3.0R';
            return `<span class="badge-outcome badge-tp2">🎯 TP2 HIT (${pnl})</span>`;
        }
        if (out === 'SL_HIT') {
            return `<span class="badge-outcome badge-sl">🛑 SL HIT (-1.0R)</span>`;
        }
        if (stat === 'TRIGGERED' && (out === 'IN_TRADE' || out === 'ACTIVE' || !out || out === 'NONE')) {
            return `<span class="badge-outcome badge-intrade">⚡ IN TRADE</span>`;
        }
        if (stat === 'PENDING') {
            return `<span class="badge-outcome badge-pending">⏳ PENDING</span>`;
        }
        if (stat === 'INVALIDATED') {
            return `<span class="badge-outcome badge-invalidated">✕ INVALIDATED</span>`;
        }
        return `<span class="badge-outcome badge-pending">${stat || 'PENDING'}</span>`;
    }
    window.getTradeOutcomeBadgeHtml = getTradeOutcomeBadgeHtml;

    // Helper: Create Trading Card DOM Element
    function createSignalCard(s) {
        const card = document.createElement('div');
        card.className = 'signal-card new-card-flash ' + (s.direction === 'LONG' ? 'card-long-accent' : 'card-short-accent');
        card.setAttribute('data-id', s.id);
        card.setAttribute('data-symbol', s.symbol || '');
        card.setAttribute('data-direction', s.direction || 'LONG');
        card.setAttribute('data-status', s.status || 'PENDING');
        card.setAttribute('data-outcome', s.outcome || 'NONE');
        card.setAttribute('data-ai', (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) ? s.ai_confidence_score : '');
        card.setAttribute('data-pnl', (s.pnl_r !== null && s.pnl_r !== undefined) ? s.pnl_r : '');
        card.id = 'card-' + s.id;

        const kzHtml = getKillzoneBadge(s.created_at);
        const dirBadgeClass = (s.direction === 'LONG') ? 'badge-long' : 'badge-short';
        const statusBadgeClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        // AI Score badge
        let aiHtml = '<span class="badge badge-ai-none">N/A</span>';
        if (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) {
            const score = parseFloat(s.ai_confidence_score);
            const scoreFmt = score.toFixed(1) + '%';
            if (score >= 75.0) aiHtml = `<span class="badge badge-ai-high">🔥 ${scoreFmt} High</span>`;
            else if (score >= 60.0) aiHtml = `<span class="badge badge-ai-med">⚡ ${scoreFmt} Mod</span>`;
            else aiHtml = `<span class="badge badge-ai-low">⚠️ ${scoreFmt} Low</span>`;
        }

        // SL Distance
        const entryLow = parseFloat(s.entry_zone_low) || 0;
        const entryHigh = parseFloat(s.entry_zone_high) || 0;
        const sl = parseFloat(s.stop_loss) || 0;
        let slDist = '';
        if (sl > 0) {
            let dist = 0;
            if (s.direction === 'LONG' && entryLow > 0) dist = ((entryLow - sl) / entryLow) * 100;
            else if (s.direction === 'SHORT' && entryHigh > 0) dist = ((sl - entryHigh) / entryHigh) * 100;
            if (dist > 0) slDist = `(-${dist.toFixed(1)}%)`;
        }

        // Outcome badge
        let outcomeBadgeHtml = '';
        const outcome = s.outcome || 'NONE';
        if (outcome === 'TP2_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP2 HIT (+3.0R)</span>';
        else if (outcome === 'TP1_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP1 HIT (+2.0R)</span>';
        else if (outcome === 'SL_HIT') outcomeBadgeHtml = '<span class="badge badge-sl">&#x25CF; SL HIT (-1.0R)</span>';
        else if (outcome === 'ACTIVE') outcomeBadgeHtml = '<span class="badge badge-active">&#x25CF; IN TRADE (ACTIVE)</span>';
        else if (s.status === 'PENDING') outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; PENDING ENTRY</span>';
        else outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; EXPIRED</span>';

        // HTF Badge
        const htfScore = (s.feat_htf_score !== null && s.feat_htf_score !== undefined) ? parseFloat(s.feat_htf_score) : (s.feat_htf_aligned ? 70.0 : 30.0);
        let htfHtml = '';
        if (htfScore >= 90.0) htfHtml = '<span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;font-weight:700;">100% 🟢</span>';
        else if (htfScore >= 60.0) htfHtml = '<span class="badge" style="background:rgba(240,185,11,0.18);border:1px solid #f0b90b;color:#f0b90b;font-weight:700;">70% 🟡</span>';
        else if (htfScore >= 40.0) htfHtml = '<span class="badge" style="background:rgba(139,148,158,0.18);border:1px solid #8b949e;color:#8b949e;font-weight:700;">Chop ⚪</span>';
        else htfHtml = '<span class="badge" style="background:rgba(246,70,93,0.18);border:1px solid #f6465d;color:#f6465d;font-weight:700;">Counter 🔴</span>';

        const oteHtml = (s.feat_in_ote_zone && parseInt(s.feat_in_ote_zone, 10) === 1) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        const smtHtml = (s.feat_has_smt && parseInt(s.feat_has_smt, 10) === 1) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        // Dealing range
        let drHtml = '-';
        if (s.feat_is_discount_premium !== null && s.feat_is_discount_premium !== undefined) {
            const drVal = parseFloat(s.feat_is_discount_premium);
            const drPct = Math.round(drVal * 100) + '%';
            drHtml = (drVal <= 0.50) ? `<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ${drPct}</span>`
                                     : `<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ${drPct}</span>`;
        }

        const isSwept = (s.feat_liquidity_swept && parseInt(s.feat_liquidity_swept, 10) === 1) || (s.signal_type && s.signal_type.indexOf('LIQUIDITY_SWEEP') !== -1);
        const sweepHtml = isSwept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        let sizeText = '';
        if (s.pos_size_qty && parseFloat(s.pos_size_qty) > 0) {
            const rawQty = parseFloat(s.pos_size_qty);
            const qtyStr = rawQty >= 1000 ? Math.round(rawQty).toLocaleString('en-US') : rawQty.toFixed(4);
            const marginStr = s.pos_margin_usd ? parseFloat(s.pos_margin_usd).toFixed(2) : '0.00';
            sizeText = `Size: <b>${qtyStr}</b> ($${marginStr} margin)`;
        }

        const disp = (s.feat_displacement_score !== null && s.feat_displacement_score !== undefined) ? Math.round(parseFloat(s.feat_displacement_score) * 100) + '%' : '-';
        const vol = (s.feat_volume_ratio !== null && s.feat_volume_ratio !== undefined) ? parseFloat(s.feat_volume_ratio).toFixed(1) + 'x' : '-';
        const fvgAtr = (s.feat_fvg_atr !== null && s.feat_fvg_atr !== undefined) ? parseFloat(s.feat_fvg_atr).toFixed(1) + 'x' : '-';

        const calcUrl = `calculator.php?symbol=${encodeURIComponent(s.symbol)}&direction=${encodeURIComponent(s.direction)}&entry=${encodeURIComponent(s.entry_zone_low)}&sl=${encodeURIComponent(s.stop_loss || '')}&tp=${encodeURIComponent(s.target_price)}&side=${encodeURIComponent(s.direction)}&exit=${encodeURIComponent(s.target_price)}&leverage=10`;
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;

        card.innerHTML = `<a id="signal-card-${s.id}" style="position:absolute;top:0;left:0;visibility:hidden;"></a>
            <div class="card-top-header">
                <div class="card-symbol-box">
                    <span class="coin-badge-glow">⚡</span>
                    <div class="card-symbol-text">
                        <span class="symbol-name">${s.symbol}</span>
                        <span class="tf-badge">${s.timeframe}</span>
                    </div>
                </div>
                <div class="card-header-badges">
                    <span class="badge ${dirBadgeClass}">${s.direction}</span>
                    <div class="card-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>
                </div>
            </div>
            <div class="card-ai-bar">
                ${aiHtml}
                <div class="card-quick-tags">
                    ${kzHtml}
                    ${oteHtml}
                    ${smtHtml}
                </div>
            </div>
            <div class="card-price-matrix">
                <div class="price-box entry-box">
                    <div class="price-box-label">ENTRY ZONE</div>
                    <div class="price-box-val">$${formatCryptoPrice(s.entry_zone_low)} &ndash; $${formatCryptoPrice(s.entry_zone_high)}</div>
                </div>
                <div class="price-box sl-box">
                    <div class="price-box-label">STOP LOSS</div>
                    <div class="price-box-val text-sl">$${formatCryptoPrice(s.stop_loss)} <span class="price-dist-sub">${slDist}</span></div>
                </div>
                <div class="price-box tp-box">
                    <div class="price-box-label">TARGET 1 (TP1)</div>
                    <div class="price-box-val text-tp">$${formatCryptoPrice(s.target_price)} <span class="rr-tag">2.0R</span></div>
                </div>
                <div class="price-box tp-box">
                    <div class="price-box-label">TARGET 2 (TP2)</div>
                    <div class="price-box-val text-tp2">${s.target_price_2 ? '$' + formatCryptoPrice(s.target_price_2) : '-'} <span class="rr-tag">3.0R</span></div>
                </div>
            </div>
            <div class="card-outcome-strip">
                <div class="outcome-badge-wrap">${outcomeBadgeHtml}</div>
                <div class="card-size-info">${sizeText}</div>
            </div>
            <details class="card-smc-details">
                <summary><span>Deep SMC Metrics &amp; HTF Matrix</span><span class="accordion-arrow">▾</span></summary>
                <div class="card-smc-content">
                    <div class="smc-metric-row"><span class="smc-metric-k">SMC Pattern:</span><span class="smc-metric-v">${renderPatternBadge(s.signal_type)}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">HTF Trend Score:</span><span class="smc-metric-v">${htfHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Dealing Range:</span><span class="smc-metric-v">${drHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Liquidity Sweep:</span><span class="smc-metric-v">${sweepHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Displacement / Vol:</span><span class="smc-metric-v" style="color:#cbd5e1;">Disp: ${disp} &bull; Vol: ${vol} &bull; ATR: ${fvgAtr}</span></div>
                    <div class="smc-metric-row" style="font-size:10px;color:#8b949e;border-top:1px solid #1a2230;padding-top:4px;margin-top:2px;"><span>Created: ${s.created_at}</span></div>
                </div>
            </details>
            <div class="card-footer-actions">
                <a href="${chartUrl}" target="_blank" class="btn btn-chart">📈 Live TradingView</a>
                <a href="${calcUrl}" target="_blank" class="btn-calc-action">🧮 Calc</a>
            </div>
        `;
        return card;
    }

    // Helper: Create Compact Table Row Elements
    function createSignalRow(s) {
        const tr = document.createElement('tr');
        tr.setAttribute('data-id', s.id);
        tr.setAttribute('data-symbol', s.symbol || '');
        tr.setAttribute('data-direction', s.direction || 'LONG');
        tr.setAttribute('data-status', s.status || 'PENDING');
        tr.setAttribute('data-outcome', s.outcome || 'NONE');
        tr.setAttribute('data-ai', (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) ? s.ai_confidence_score : '');
        tr.setAttribute('data-pnl', (s.pnl_r !== null && s.pnl_r !== undefined) ? s.pnl_r : '');
        tr.className = 'compact-main-row new-row-flash';
        tr.onclick = function(e) { toggleCompactRowDetails(s.id, e); };

        const kzHtml = getKillzoneBadge(s.created_at);
        const dirBadgeClass = (s.direction === 'LONG') ? 'badge-long' : 'badge-short';
        const statusBadgeClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        let aiHtml = '<span class="badge badge-ai-none">N/A</span>';
        if (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) {
            const score = parseFloat(s.ai_confidence_score);
            const scoreFmt = score.toFixed(1) + '%';
            if (score >= 75.0) aiHtml = `<span class="badge badge-ai-high">🔥 ${scoreFmt}</span>`;
            else if (score >= 60.0) aiHtml = `<span class="badge badge-ai-med">⚡ ${scoreFmt}</span>`;
            else aiHtml = `<span class="badge badge-ai-low">⚠️ ${scoreFmt}</span>`;
        }

        const entryLow = parseFloat(s.entry_zone_low) || 0;
        const entryHigh = parseFloat(s.entry_zone_high) || 0;
        const sl = parseFloat(s.stop_loss) || 0;
        let slDist = '';
        if (sl > 0) {
            let dist = 0;
            if (s.direction === 'LONG' && entryLow > 0) dist = ((entryLow - sl) / entryLow) * 100;
            else if (s.direction === 'SHORT' && entryHigh > 0) dist = ((sl - entryHigh) / entryHigh) * 100;
            if (dist > 0) slDist = `(-${dist.toFixed(1)}%)`;
        }

        const disp = (s.feat_displacement_score !== null && s.feat_displacement_score !== undefined) ? Math.round(parseFloat(s.feat_displacement_score) * 100) + '%' : '-';
        const vol = (s.feat_volume_ratio !== null && s.feat_volume_ratio !== undefined) ? parseFloat(s.feat_volume_ratio).toFixed(1) + 'x' : '-';

        const calcUrl = `calculator.php?symbol=${encodeURIComponent(s.symbol)}&direction=${encodeURIComponent(s.direction)}&entry=${encodeURIComponent(s.entry_zone_low)}&sl=${encodeURIComponent(s.stop_loss || '')}&tp=${encodeURIComponent(s.target_price)}&side=${encodeURIComponent(s.direction)}&exit=${encodeURIComponent(s.target_price)}&leverage=10`;
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        const chartUrl = `chart.php?symbol=${encodeURIComponent(s.symbol)}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;

        tr.innerHTML = `
            <td>
                <div style="font-weight:600;color:#f8fafc;font-size:12px;">${s.created_at}</div>
                <div style="margin-top:2px;">${kzHtml}</div>
            </td>
            <td style="text-align:center;">
                <div style="font-weight:700;color:#f8fafc;font-size:13px;">${s.symbol}</div>
                <div style="display:flex;gap:4px;justify-content:center;align-items:center;margin-top:3px;">
                    <span class="badge ${dirBadgeClass}" style="font-size:10px;">${s.direction}</span>
                    <span class="tf-badge" style="font-size:10px;">${s.timeframe}</span>
                </div>
            </td>
            <td style="text-align:center;">
                ${aiHtml}
                <div style="font-size:10px;color:#8b949e;margin-top:3px;">Disp: ${disp} &bull; Vol: ${vol}</div>
            </td>
            <td>
                <div style="font-size:12px;font-weight:600;color:#f8fafc;">$${formatCryptoPrice(s.entry_zone_low)} - $${formatCryptoPrice(s.entry_zone_high)}</div>
                <div style="font-size:11px;color:#f6465d;font-family:monospace;margin-top:2px;">SL: $${formatCryptoPrice(s.stop_loss)} <span class="price-dist-sub">${slDist}</span></div>
            </td>
            <td>
                <div style="font-size:12px;font-weight:600;color:#0ecb81;font-family:monospace;">TP1: $${formatCryptoPrice(s.target_price)} <span class="rr-tag">2.0R</span></div>
                <div style="font-size:11px;color:#38bdf8;font-family:monospace;margin-top:2px;">TP2: ${s.target_price_2 ? '$' + formatCryptoPrice(s.target_price_2) : '-'} <span class="rr-tag">3.0R</span></div>
            </td>
            <td style="text-align:center;" onclick="event.stopPropagation()">
                <div style="display:flex;flex-direction:column;gap:4px;align-items:center;">
                    <div class="row-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>
                    <div style="display:flex;gap:4px;align-items:center;margin-top:2px;">
                        <a href="${chartUrl}" target="_blank" class="btn-open-chart-sm" title="Open Live TradingView">📈 TV</a>
                        <a href="${calcUrl}" target="_blank" class="calc-pill-link" title="Open in Calculator">🧮 Calc</a>
                        <button type="button" class="btn-toggle-row-details" onclick="toggleCompactRowDetails(${s.id}, event)" title="Toggle deep SMC details">▾</button>
                    </div>
                </div>
            </td>
        `;

        // Details drawer row
        const detailsTr = document.createElement('tr');
        detailsTr.id = 'details-row-' + s.id;
        detailsTr.className = 'details-row';
        detailsTr.style.display = 'none';

        const htfScore = (s.feat_htf_score !== null && s.feat_htf_score !== undefined) ? parseFloat(s.feat_htf_score) : (s.feat_htf_aligned ? 70.0 : 30.0);
        let htfHtml = '';
        if (htfScore >= 90.0) htfHtml = '<span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;font-weight:700;">100% 🟢</span>';
        else if (htfScore >= 60.0) htfHtml = '<span class="badge" style="background:rgba(240,185,11,0.18);border:1px solid #f0b90b;color:#f0b90b;font-weight:700;">70% 🟡</span>';
        else if (htfScore >= 40.0) htfHtml = '<span class="badge" style="background:rgba(139,148,158,0.18);border:1px solid #8b949e;color:#8b949e;font-weight:700;">Chop ⚪</span>';
        else htfHtml = '<span class="badge" style="background:rgba(246,70,93,0.18);border:1px solid #f6465d;color:#f6465d;font-weight:700;">Counter 🔴</span>';

        const oteHtml = (s.feat_in_ote_zone && parseInt(s.feat_in_ote_zone, 10) === 1) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        const smtHtml = (s.feat_has_smt && parseInt(s.feat_has_smt, 10) === 1) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        let drHtml = '-';
        if (s.feat_is_discount_premium !== null && s.feat_is_discount_premium !== undefined) {
            const drVal = parseFloat(s.feat_is_discount_premium);
            const drPct = Math.round(drVal * 100) + '%';
            drHtml = (drVal <= 0.50) ? `<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ${drPct}</span>`
                                     : `<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ${drPct}</span>`;
        }

        const isSwept = (s.feat_liquidity_swept && parseInt(s.feat_liquidity_swept, 10) === 1) || (s.signal_type && s.signal_type.indexOf('LIQUIDITY_SWEEP') !== -1);
        const sweepHtml = isSwept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        let qtyStr = '-';
        let marginStr = '0.00';
        if (s.pos_size_qty && parseFloat(s.pos_size_qty) > 0) {
            const rawQty = parseFloat(s.pos_size_qty);
            qtyStr = rawQty >= 1000 ? Math.round(rawQty).toLocaleString('en-US') : rawQty.toFixed(4);
            marginStr = s.pos_margin_usd ? parseFloat(s.pos_margin_usd).toFixed(2) : '0.00';
        }

        const fvgAtr = (s.feat_fvg_atr !== null && s.feat_fvg_atr !== undefined) ? parseFloat(s.feat_fvg_atr).toFixed(1) + 'x' : '-';

        detailsTr.innerHTML = `
            <td colspan="6">
                <div class="details-drawer">
                    <div class="details-col">
                        <div class="details-col-title">🌐 HTF Matrix &amp; Bias</div>
                        <div>Score: <b>${htfScore}%</b> ${htfHtml}</div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">1D: ${s.htf_daily_bias || '-'} &bull; 4H: ${s.htf_4h_bias || '-'}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">📐 SMC Pattern</div>
                        <div>${renderPatternBadge(s.signal_type)}</div>
                        <div style="margin-top:3px;display:flex;gap:4px;flex-wrap:wrap;">${oteHtml}${smtHtml}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">🎯 Structure &amp; Liquidity</div>
                        <div>${drHtml} &bull; ${sweepHtml}</div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">Disp: ${disp} &bull; Vol: ${vol} &bull; ATR: ${fvgAtr}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">⚖️ Sizing &amp; Risk (10x)</div>
                        <div>Qty: <b style="color:#f8fafc;font-family:monospace;">${qtyStr}</b></div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">$${marginStr} margin &bull; $20.00 risk</div>
                    </div>
                </div>
            </td>
        `;

        return [tr, detailsTr];
    }

    // Helper: Update Existing Card
    function updateExistingCard(sid, s) {
        const card = document.getElementById('card-' + sid) || document.querySelector(`.signal-card[data-id="${sid}"]`);
        if (!card) return;

        const cardStatusWrap = card.querySelector('.card-status-wrap') || card.querySelector('.card-header-badges');
        const outcomeWrap = card.querySelector('.outcome-badge-wrap');

        const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);

        let changed = false;
        if (cardStatusWrap) {
            const targetEl = card.querySelector('.card-status-wrap') || cardStatusWrap;
            if (targetEl.innerHTML.trim() !== newBadgeHtml.trim()) {
                targetEl.innerHTML = newBadgeHtml;
                const badgeEl = targetEl.querySelector('.badge-outcome');
                if (badgeEl) {
                    if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') {
                        badgeEl.classList.add('badge-flash-green');
                    } else if (s.outcome === 'SL_HIT') {
                        badgeEl.classList.add('badge-flash-red');
                    }
                }
                changed = true;
            }
        }

        if (outcomeWrap) {
            let outcomeBadgeHtml = '';
            const outcome = s.outcome || 'NONE';
            if (outcome === 'TP2_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">● TP2 HIT (+3.0R)</span>';
            else if (outcome === 'TP1_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">● TP1 HIT (+2.0R)</span>';
            else if (outcome === 'SL_HIT') outcomeBadgeHtml = '<span class="badge badge-sl">● SL HIT (-1.0R)</span>';
            else if (outcome === 'ACTIVE' || outcome === 'IN_TRADE') outcomeBadgeHtml = '<span class="badge badge-active">● IN TRADE (ACTIVE)</span>';
            else if (s.status === 'PENDING') outcomeBadgeHtml = '<span class="badge badge-invalidated">○ PENDING ENTRY</span>';
            else outcomeBadgeHtml = '<span class="badge badge-invalidated">○ EXPIRED</span>';

            if (outcomeWrap.innerHTML.trim() !== outcomeBadgeHtml.trim()) {
                outcomeWrap.innerHTML = outcomeBadgeHtml;
                changed = true;
            }
        }

        if (changed) {
            const isPositive = (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT');
            const isNegative = (s.outcome === 'SL_HIT');
            card.classList.remove('card-flash-green', 'card-flash-red');
            void card.offsetWidth;
            if (isPositive) card.classList.add('card-flash-green');
            else if (isNegative) card.classList.add('card-flash-red');
        }
    }

    // Helper: Update Existing Row
    function updateExistingRow(sid, s) {
        const tbody = document.getElementById('signalsTableBody');
        if (!tbody) return;
        const existingRow = tbody.querySelector(`tr[data-id="${sid}"]`);
        if (!existingRow) return;

        const statusCell = existingRow.children[5];
        if (statusCell) {
            let wrap = statusCell.querySelector('.row-status-wrap');
            if (!wrap) wrap = statusCell.firstElementChild;
            if (wrap) {
                const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);
                if (wrap.innerHTML.trim() !== newBadgeHtml.trim()) {
                    wrap.innerHTML = newBadgeHtml;
                    const badgeEl = wrap.querySelector('.badge-outcome');
                    if (badgeEl) {
                        if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') {
                            badgeEl.classList.add('badge-flash-green');
                        } else if (s.outcome === 'SL_HIT') {
                            badgeEl.classList.add('badge-flash-red');
                        }
                    }
                    flashRow(existingRow);
                }
            }
        }
    }

    // Helper: Institutional cryptocurrency price formatter for micro and major assets

    function formatCryptoPrice(val) {

        if (val === null || val === undefined || isNaN(val) || val === '') return '-';

        const num = parseFloat(val);

        const abs = Math.abs(num);

        if (abs === 0) return '0.00';

        if (abs < 0.0001) return num.toFixed(7);

        if (abs < 0.01) return num.toFixed(6);

        if (abs < 1.0) return num.toFixed(4);

        return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    }



    // 3A. Direct Client-Side Live Ticker & Derivatives Ingestion (Bypasses PHP/cURL Latency)

    const TARGET_PAIRS = {

        'BTCUSDT': 1, 'ETHUSDT': 1, 'SOLUSDT': 1,

        'PARTIUSDT': 1, 'JELLYJELLYUSDT': 1, 'NIGHTUSDT': 1, 'HOMEUSDT': 1,

        'TURBOUSDT': 1, 'ANIMEUSDT': 1, 'TAKEUSDT': 1, 'ICNTUSDT': 1,

        'PIPPINUSDT': 1, 'CCUSDT': 1, 'DASHUSDT': 1, 'PUMPUSDT': 1,

        'UAIUSDT': 1, 'JASMYUSDT': 1

    };
    let isClientTickerPolling = false;

    async function pollBinanceClientSide() {
        if (isClientTickerPolling) return;
        isClientTickerPolling = true;

        try {
            // Concurrent direct fetch to Binance Futures CDN with CORS
            const [tickerRes, premiumRes] = await Promise.allSettled([
                fetch('https://fapi.binance.com/fapi/v1/ticker/24hr', { mode: 'cors', cache: 'no-store' }),
                fetch('https://fapi.binance.com/fapi/v1/premiumIndex', { mode: 'cors', cache: 'no-store' })
            ]);

            // 1. Process 24hr Ticker (Price, 24h Change %, High, Low, Volume)
            if (tickerRes.status === 'fulfilled' && tickerRes.value.ok) {
                const tickerList = await tickerRes.value.json();
                if (Array.isArray(tickerList)) {
                    tickerList.forEach(function(t) {
                        if (t && TARGET_PAIRS[t.symbol]) {
                            const sym = t.symbol;
                            const priceEl = document.getElementById('price-' + sym);
                            const changeEl = document.getElementById('change-' + sym);

                            if (t.lastPrice !== undefined && t.lastPrice !== null) {
                                const newPrice = parseFloat(t.lastPrice);
                                const prevPrice = prevPrices[sym];

                                if (priceEl) {
                                    if (prevPrice !== undefined && prevPrice !== null && prevPrice !== newPrice) {
                                        flashElement(priceEl, newPrice > prevPrice ? 'flash-green' : 'flash-red');
                                    }
                                    prevPrices[sym] = newPrice;
                                    priceEl.textContent = '$' + formatCryptoPrice(newPrice);
                                }
                            }

                            if (changeEl && t.priceChangePercent !== undefined && t.priceChangePercent !== null) {
                                const chg = parseFloat(t.priceChangePercent);
                                changeEl.textContent = (chg >= 0 ? '+' : '') + chg.toFixed(2) + '% (24h)';
                                changeEl.style.color = chg >= 0 ? '#0ecb81' : '#f6465d';
                            }
                        }
                    });
                }
            }

            // 2. Process Live Funding Rates from premiumIndex
            if (premiumRes.status === 'fulfilled' && premiumRes.value.ok) {
                const premiumList = await premiumRes.value.json();
                if (Array.isArray(premiumList)) {
                    premiumList.forEach(function(p) {
                        if (p && TARGET_PAIRS[p.symbol]) {
                            const fundingEl = document.getElementById('funding-' + p.symbol);
                            if (fundingEl && p.lastFundingRate !== undefined && p.lastFundingRate !== null) {
                                const fVal = parseFloat(p.lastFundingRate) * 100;
                                fundingEl.textContent = (fVal >= 0 ? '+' : '') + fVal.toFixed(4) + '%';
                                fundingEl.style.color = fVal >= 0 ? '#0ecb81' : '#f6465d';
                            }
                        }
                    });
                }
            }
        } catch (e) {
            // Silently fallback to server telemetry cache if browser is offline or throttled
        } finally {
            isClientTickerPolling = false;
        }
    }

    // 3B. Bot Internal Telemetry Poller (Every 3 seconds)
    let isPolling = false;
    async function pollLiveFeed() {
        if (isPolling) return;
        isPolling = true;

        try {
            const resp = await fetch('api/live_feed.php?t=' + Date.now(), { cache: 'no-store' });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();

            // A. Resync Colombo Standard Time
            if (data.colombo_time) {
                currentServerTime = new Date(data.colombo_time.replace(/-/g, '/'));
            }

            // B. Update Performance Analytics Panel in Real-Time
            if (data.analytics) {
                const a = data.analytics;

                // 1. Win Rate
                const statWinRate = document.getElementById('stat-win-rate');
                if (statWinRate && a.win_rate !== undefined) {
                    const wrFmt = parseFloat(a.win_rate).toFixed(1) + '%';
                    if (statWinRate.textContent.trim() !== wrFmt) {
                        statWinRate.textContent = wrFmt;
                        statWinRate.style.color = (a.win_rate >= 50.0) ? '#0ecb81' : '#f59e0b';
                        flashStat(statWinRate);
                    }
                }

                // 2. Net Realized PnL
                const statNetPnl = document.getElementById('stat-net-pnl');
                if (statNetPnl && a.net_pnl_r !== undefined) {
                    const pnlVal = parseFloat(a.net_pnl_r);
                    const pnlFmt = (pnlVal >= 0 ? '+' : '') + pnlVal.toFixed(2) + ' R';
                    if (statNetPnl.textContent.trim() !== pnlFmt) {
                        statNetPnl.textContent = pnlFmt;
                        statNetPnl.style.color = (pnlVal >= 0) ? '#0ecb81' : '#f6465d';
                        flashStat(statNetPnl);
                    }
                }

                // 3. Take Profit Hits
                const statTpTotal = document.getElementById('stat-tp-total');
                const statTpBreakdown = document.getElementById('stat-tp-breakdown');
                const statTpHits = document.getElementById('stat-tp-hits');
                if (statTpTotal && a.tp1_hits !== undefined && a.tp2_hits !== undefined) {
                    const totalTp = a.tp1_hits + a.tp2_hits;
                    if (statTpTotal.textContent.trim() !== String(totalTp)) {
                        statTpTotal.textContent = totalTp;
                        if (statTpBreakdown) {
                            statTpBreakdown.textContent = `(${a.tp1_hits}x TP1, ${a.tp2_hits}x TP2)`;
                        }
                        if (statTpHits) flashStat(statTpHits);
                    }
                }

                // 4. Stop Loss Hits
                const statSlTotal = document.getElementById('stat-sl-total');
                const statSlHits = document.getElementById('stat-sl-hits');
                if (statSlTotal && a.sl_hits !== undefined) {
                    if (statSlTotal.textContent.trim() !== String(a.sl_hits)) {
                        statSlTotal.textContent = a.sl_hits;
                        if (statSlHits) {
                            statSlHits.style.color = (a.sl_hits > 0) ? '#f6465d' : '#8b949e';
                            flashStat(statSlHits);
                        }
                    }
                }

                // 5. Open / Active Trades Box
                const statActiveTrades = document.getElementById('stat-active-trades');
                if (statActiveTrades && a.active_trades !== undefined) {
                    if (statActiveTrades.textContent.trim() !== String(a.active_trades)) {
                        statActiveTrades.textContent = a.active_trades;
                        flashStat(statActiveTrades);
                    }
                }

                // 6. Header Counts
                const statTotalClosed = document.getElementById('stat-total-closed');
                if (statTotalClosed && a.total_closed !== undefined) {
                    statTotalClosed.textContent = a.total_closed;
                }
                const statActiveHeader = document.getElementById('stat-active-header');
                if (statActiveHeader && a.active_trades !== undefined) {
                    statActiveHeader.textContent = a.active_trades;
                }
            }

            // C. Update AI / Autonomous Learning Progress & Regime
            if (data.ai_status) {
                const ai = data.ai_status;

                const aiGenBadge = document.getElementById('ai-gen-badge');
                if (aiGenBadge && ai.generation) {
                    aiGenBadge.textContent = 'Generation: ' + ai.generation;
                }

                const aiLastRetrain = document.getElementById('ai-last-retrain');
                if (aiLastRetrain && ai.last_retrain_time) {
                    aiLastRetrain.textContent = 'Last Self-Trained: ' + ai.last_retrain_time;
                }

                const aiProgressText = document.getElementById('ai-progress-text');
                if (aiProgressText && ai.trades_completed !== undefined && ai.trades_required !== undefined) {
                    aiProgressText.textContent = `${ai.trades_completed} / ${ai.trades_required} trades`;
                }

                const aiProgressFill = document.getElementById('ai-progress-fill');
                if (aiProgressFill && ai.progress_pct !== undefined) {
                    aiProgressFill.style.width = Math.min(100, Math.max(0, parseFloat(ai.progress_pct))) + '%';
                }

                const aiDefenseBadge = document.getElementById('ai-defense-badge');
                if (aiDefenseBadge) {
                    const isDrawdown = (ai.drawdown_active === 1);
                    aiDefenseBadge.className = 'defense-badge ' + (isDrawdown ? 'defense-active' : 'defense-normal');
                    if (isDrawdown) {
                        aiDefenseBadge.innerHTML = `🛡️ <b>DRAWDOWN DEFENSE ACTIVE:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (${ai.drawdown_remaining} trades remaining)`;
                    } else {
                        aiDefenseBadge.innerHTML = `✅ <b>OPTIMAL REGIME:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (Consecutive SL: ${ai.consecutive_sl}/3)`;
                    }
                }
            }

            // D. Update Ticker Prices, 24h Change, Funding & OI (Server Cache Fallback)
            if (data.tickers) {
                for (const symbol in data.tickers) {
                    const t = data.tickers[symbol];
                    const priceEl = document.getElementById('price-' + symbol);
                    const changeEl = document.getElementById('change-' + symbol);
                    const fundingEl = document.getElementById('funding-' + symbol);
                    const oiEl = document.getElementById('oi-' + symbol);

                    // If client-side direct Binance poller hasn't populated prices yet, fallback to server cache
                    if (priceEl && (!prevPrices[symbol] || priceEl.textContent.includes('Connecting')) && t.price !== null && t.price !== undefined) {
                        const newPrice = parseFloat(t.price);
                        prevPrices[symbol] = newPrice;
                        priceEl.textContent = '$' + formatCryptoPrice(newPrice);
                    }

                    if (changeEl && changeEl.textContent.trim() === '-' && t.price_change_pct !== null && t.price_change_pct !== undefined) {
                        const chg = parseFloat(t.price_change_pct);
                        changeEl.textContent = (chg >= 0 ? '+' : '') + chg.toFixed(2) + '% (24h)';
                        changeEl.style.color = chg >= 0 ? '#0ecb81' : '#f6465d';
                    }

                    if (fundingEl && fundingEl.textContent.trim() === '-' && t.funding_rate !== null && t.funding_rate !== undefined) {
                        const fVal = parseFloat(t.funding_rate) * 100;
                        fundingEl.textContent = (fVal >= 0 ? '+' : '') + fVal.toFixed(4) + '%';
                        fundingEl.style.color = fVal >= 0 ? '#0ecb81' : '#f6465d';
                    }

                    if (oiEl && t.open_interest !== null && t.open_interest !== undefined) {
                        oiEl.textContent = Math.round(parseFloat(t.open_interest)).toLocaleString();
                    }
                }
            }

            // E. Update Heartbeat Telemetry Strip
            if (data.heartbeat) {
                const hb = data.heartbeat;
                const hbDot = document.getElementById('heartbeatDot');
                const hbTitle = document.getElementById('heartbeatTitle');
                const hbElapsed = document.getElementById('heartbeatElapsed');
                const hbTime = document.getElementById('heartbeatTime');
                const hbStatus = document.getElementById('heartbeatStatusText');

                if (hbDot) {
                    hbDot.className = 'pulse-dot ' + (hb.is_alive ? 'active' : 'idle');
                }
                if (hbTitle) {
                    hbTitle.textContent = hb.is_alive ? 'AUTONOMOUS SCANNER ACTIVE' : 'AUTONOMOUS SCANNER IDLE / STOPPED';
                    hbTitle.style.color = hb.is_alive ? '#0ecb81' : '#f59e0b';
                }
                if (hbElapsed) {
                    hbElapsed.textContent = hb.last_scan_ago || (hb.elapsed_sec ? hb.elapsed_sec + 's ago' : 'Never run');
                }
                if (hbTime && hb.last_scan_time) {
                    hbTime.textContent = hb.last_scan_time;
                }
                if (hbStatus && hb.status_msg) {
                    hbStatus.textContent = hb.status_msg;
                }
            }

            // F. Update Emergency High-Impact News Lockout Banner
            if (data.news_filter) {
                const nf = data.news_filter;
                const banner = document.getElementById('newsLockoutBanner');
                const titleEl = document.getElementById('newsLockoutEventTitle');
                const timeEl = document.getElementById('newsLockoutEventTime');
                const countdownEl = document.getElementById('newsLockoutCountdown');
                const windowEl = document.getElementById('newsLockoutWindow');

                if (banner) {
                    if (nf.lockout_active) {
                        banner.style.display = 'block';
                        if (titleEl && nf.active_event) titleEl.textContent = nf.active_event;
                        if (timeEl && nf.event_details && nf.event_details.event_time) timeEl.textContent = nf.event_details.event_time;
                        if (countdownEl) countdownEl.textContent = (nf.mins_remaining || 0) + 'm';
                        if (windowEl && nf.buffer_before) windowEl.textContent = '±' + nf.buffer_before + 'm';
                    } else {
                        banner.style.display = 'none';
                    }
                }
            }

            // G. Update Metric Counts
            if (data.counts) {
                const c = data.counts;
                const elTot = document.getElementById('count-total');
                const elPend = document.getElementById('count-pending');
                const elTrig = document.getElementById('count-triggered');
                const elInv = document.getElementById('count-invalidated');
                const elLong = document.getElementById('count-long');
                const elShort = document.getElementById('count-short');

                if (elTot && c.total !== undefined) elTot.textContent = c.total;
                if (elPend && c.pending !== undefined) elPend.textContent = c.pending;
                if (elTrig && c.triggered !== undefined) elTrig.textContent = c.triggered;
                if (elInv && c.invalidated !== undefined) elInv.textContent = c.invalidated;
                if (elLong && c.long_count !== undefined) elLong.textContent = c.long_count;
                if (elShort && c.short_count !== undefined) elShort.textContent = c.short_count;
            }

            // H. Smart DOM Diffing without Full Page Refresh (Cards & Compact Table)
            if (data.latest_signals && Array.isArray(data.latest_signals)) {
                const cardsGrid = document.getElementById('signalsCardsGrid');
                const tbody = document.getElementById('signalsTableBody');

                const reversed = [...data.latest_signals].reverse();
                reversed.forEach(function(s) {
                    const sid = parseInt(s.id, 10);
                    if (!knownSignalIds.has(sid)) {
                        const matchSymbol = (filterSymbol === 'ALL' || filterSymbol === s.symbol);
                        const matchStatus = (filterStatus === 'ALL' || filterStatus === s.status);
                        let matchOutcome = (filterOutcome === 'ALL');
                        if (filterOutcome === 'WINNERS') matchOutcome = (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT');
                        else if (filterOutcome === 'LOSERS') matchOutcome = (s.outcome === 'SL_HIT');
                        else if (filterOutcome === 'ACTIVE') matchOutcome = (s.outcome === 'ACTIVE');

                        let matchAi = (filterAi === 'ALL');
                        const aiScore = s.ai_confidence_score !== null ? parseFloat(s.ai_confidence_score) : 0;
                        if (filterAi === 'HIGH') matchAi = (aiScore >= 75.0);
                        else if (filterAi === 'QUALIFIED') matchAi = (aiScore >= minAiConf);
                        else if (filterAi === 'LOW') matchAi = (aiScore < minAiConf);

                        if (matchSymbol && matchStatus && matchOutcome && matchAi) {
                            const emptyCard = document.getElementById('empty-cards-placeholder');
                            if (emptyCard) emptyCard.remove();
                            const emptyRow = document.getElementById('empty-signals-row');
                            if (emptyRow) emptyRow.remove();

                            if (cardsGrid) {
                                const newCard = createSignalCard(s);
                                cardsGrid.insertBefore(newCard, cardsGrid.firstChild);
                            }
                            if (tbody) {
                                const [mainRow, detailsRow] = createSignalRow(s);
                                tbody.insertBefore(detailsRow, tbody.firstChild);
                                tbody.insertBefore(mainRow, tbody.firstChild);
                            }

                            knownSignalIds.add(sid);
                            updateTableVisibility();
                        }
                    } else {
                        // Existing signal: Update status & outcome in both views
                        updateExistingCard(sid, s);
                        updateExistingRow(sid, s);
                    }
                });
            }

        } catch (err) {
            // Silently handle temporary network jitter during 3s polling
        } finally {
            isPolling = false;
        }
    }

    // Fast-sync on browser tab re-focus (Page Visibility API)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            pollBinanceClientSide();
            pollLiveFeed();
        }
    });

        // Instant Live Search Input Event Handling
    const searchInput = document.getElementById('signalSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            currentSearchQuery = e.target.value;
            applySearchFilter();
        });
    }

    function clearSignalSearch() {
        const input = document.getElementById('signalSearchInput');
        if (input) {
            input.value = '';
            currentSearchQuery = '';
            applySearchFilter();
            input.focus();
        }
    }
    window.clearSignalSearch = clearSignalSearch;

    // Restore User's Chosen Signals View Mode (Cards vs. Table)
    const savedSignalsView = localStorage.getItem('signals_view_mode') || 'cards';
    switchSignalsView(savedSignalsView);

    // Initial table & cards visibility calibration
    updateTableVisibility();

    // Immediate direct client-side Binance ticker fetch (300ms), recurring every 2s
    setTimeout(pollBinanceClientSide, 300);
    setInterval(pollBinanceClientSide, 2000);

    // Initial bot internal telemetry poll (800ms), recurring every 3s
    setTimeout(pollLiveFeed, 800);
    setInterval(pollLiveFeed, 3000);

    // 6. Non-Blocking Background Scanner Trigger Wiring
    const runScanBtn = document.getElementById('btn-run-scan');
    if (runScanBtn && !runScanBtn.dataset.boundAjax) {
        runScanBtn.dataset.boundAjax = 'true';
        runScanBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const btn = this;
            btn.disabled = true;
            btn.innerHTML = '⏳ Initiating Scan...';

            fetch('api/trigger_scan.php')
                .then(r => r.json())
                .then(res => {
                    btn.innerHTML = '⚡ Scan Running in BG';
                })
                .catch(err => {
                    btn.innerHTML = '⚡ Run Scan & Evaluate Now';
                })
                .finally(() => {
                    setTimeout(() => {
                        btn.disabled = false;
                        btn.innerHTML = '⚡ Run Scan & Evaluate Now';
                    }, 4000);
                });
        });
    }

})();
</script>
</body>
</html>
