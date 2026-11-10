<?php
/**
 * Binance SMC Trading Bot - Live Telemetry & Market Feed API
 * Provides sub-second real-time JSON feed of Colombo Standard Time,
 * Futures ticker prices, 24h change %, funding rates, open interest,
 * autonomous scanner heartbeat telemetry, and recent SMC signals.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../engine/binance_api.php';
require_once __DIR__ . '/../engine/news_filter.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$startTime = microtime(true);
$api = new BinanceAPI();
$pdo = getDbConnection(true);
$newsFilter = new NewsFilter($pdo);

$pairs = function_exists('getActiveTradingPairs') ? getActiveTradingPairs() : ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'];

// Decoupled Telemetry: Load strictly from local cache & database (Zero synchronous external cURL requests)
$cacheFile = __DIR__ . '/../logs/live_feed_cache.json';
$cache = [];
if (file_exists($cacheFile)) {
    $raw = @file_get_contents($cacheFile);
    if ($raw) {
        $cache = json_decode($raw, true) ?: [];
    }
}

// Fetch latest known prices from smc_signals table as database fallback
$dbPrices = [];
try {
    $priceStmt = $pdo->query("
        SELECT symbol, entry_zone_high FROM `smc_signals` 
        WHERE id IN (SELECT MAX(id) FROM `smc_signals` GROUP BY symbol)
    ");
    while ($row = $priceStmt->fetch(PDO::FETCH_ASSOC)) {
        if (!empty($row['symbol'])) {
            $dbPrices[$row['symbol']] = (float)$row['entry_zone_high'];
        }
    }
} catch (Throwable $e) {}

$tickers = [];
foreach ($pairs as $p) {
    $cachedTicker = $cache['tickers'][$p] ?? [];
    $cachedDeriv  = $cache['derivatives'][$p] ?? [];

    $price = $cachedTicker['price'] ?? ($dbPrices[$p] ?? null);
    $funding = $cachedDeriv['funding'] ?? ($cachedTicker['funding_rate'] ?? null);
    $oi = $cachedDeriv['oi'] ?? ($cachedTicker['open_interest'] ?? null);

    $tickers[$p] = [
        'symbol'           => $p,
        'price'            => $price,
        'price_change_pct' => (float)($cachedTicker['price_change_pct'] ?? 0.0),
        'high'             => $cachedTicker['high'] ?? null,
        'low'              => $cachedTicker['low'] ?? null,
        'volume'           => $cachedTicker['volume'] ?? null,
        'funding_rate'     => $funding,
        'open_interest'    => $oi,
    ];
}

// Scanner Heartbeat & Telemetry
$botSettings = [];
try {
    $hStmt = $pdo->query("SELECT setting_key, setting_value FROM bot_settings");
    $botSettings = $hStmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

$lastScanTime = $botSettings['last_scan_time'] ?? null;
$lastScanStatus = $botSettings['last_scan_status'] ?? 'No scans recorded yet.';
$elapsedSec = $lastScanTime ? (time() - strtotime($lastScanTime)) : null;
$isAlive = ($elapsedSec !== null && $elapsedSec <= 960);

$timeSinceScanText = 'Never run';
if ($lastScanTime && $elapsedSec !== null) {
    if ($elapsedSec < 60) {
        $timeSinceScanText = "{$elapsedSec}s ago";
    } elseif ($elapsedSec < 3600) {
        $mins = (int) floor($elapsedSec / 60);
        $timeSinceScanText = "{$mins}m ago";
    } else {
        $hours = (int) floor($elapsedSec / 3600);
        $timeSinceScanText = "{$hours}h ago";
    }
}

// Performance & Realized Outcome Analytics
$perfSummary = [
    'win_rate'     => 0.0,
    'net_pnl_r'    => 0.0,
    'total_closed' => 0,
    'active_trades'=> 0,
    'tp1_hits'     => 0,
    'tp2_hits'     => 0,
    'sl_hits'      => 0,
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
        $totalClosed = ($tp1 + $tp2) + $sl;
        $perfSummary['tp1_hits']      = $tp1;
        $perfSummary['tp2_hits']      = $tp2;
        $perfSummary['sl_hits']       = $sl;
        $perfSummary['active_trades'] = (int) ($perf['active_count'] ?? 0);
        $perfSummary['total_closed']  = $totalClosed;
        $perfSummary['net_pnl_r']     = (float) ($perf['net_pnl_r'] ?? 0.0);
        $perfSummary['win_rate']      = $totalClosed > 0 ? round((($tp1 + $tp2) / $totalClosed) * 100, 1) : 0.0;
    }
} catch (Throwable $e) {}

// Autonomous Continuous Learning & AI Quality Scoring Telemetry
$modelRules = null;
$modelRulesPath = __DIR__ . '/../ml/model_rules.json';
if (file_exists($modelRulesPath)) {
    $rulesRaw = @file_get_contents($modelRulesPath);
    if ($rulesRaw) {
        $modelRules = json_decode($rulesRaw, true);
    }
}
$tradesSinceRetrain = (int)($botSettings['trades_since_last_retrain'] ?? 0);
$retrainBatchSize   = (int)($botSettings['retrain_batch_size'] ?? 30);
$drawdownActive     = (int)($botSettings['drawdown_defense_active'] ?? 0);
$progressPct        = min(100.0, round(($tradesSinceRetrain / max(1, $retrainBatchSize)) * 100, 1));

$aiStatus = [
    'generation'         => $botSettings['model_generation'] ?? 'v4.1',
    'active_scorer'      => $modelRules['model_name'] ?? 'SMC Scorer',
    'trades_completed'   => $tradesSinceRetrain,
    'trades_required'    => $retrainBatchSize,
    'progress_pct'       => $progressPct,
    'regime_label'       => ($drawdownActive === 1) ? 'DRAWDOWN DEFENSE' : 'OPTIMAL REGIME',
    'consecutive_sl'     => (int)($botSettings['consecutive_sl_count'] ?? 0),
    'risk_pct'           => (float)($botSettings['risk_per_trade_pct'] ?? 1.0),
    'min_conf'           => (float)($botSettings['min_ai_confidence'] ?? 60.0),
    'drawdown_active'    => $drawdownActive,
    'drawdown_remaining' => (int)($botSettings['drawdown_trades_remaining'] ?? 0),
    'last_retrain_time'  => $botSettings['last_retrain_time'] ?? 'N/A',
];

// Macroeconomic News Lockout Evaluation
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
    $upcomingNews = $newsFilter->getUpcomingEvents(5);
    $todaysNews   = $newsFilter->getTodaysEvents();
} catch (Throwable $e) {}

// Signal & Status Counts
$counts = [
    'total'       => 0,
    'pending'     => 0,
    'triggered'   => 0,
    'invalidated' => 0,
    'long_count'  => 0,
    'short_count' => 0,
];

try {
    $cStmt = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN `status` = 'PENDING' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN `status` = 'TRIGGERED' THEN 1 ELSE 0 END) as triggered,
            SUM(CASE WHEN `status` = 'INVALIDATED' THEN 1 ELSE 0 END) as invalidated,
            SUM(CASE WHEN `direction` = 'LONG' THEN 1 ELSE 0 END) as long_count,
            SUM(CASE WHEN `direction` = 'SHORT' THEN 1 ELSE 0 END) as short_count
        FROM `smc_signals`
    ");
    $row = $cStmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        foreach ($counts as $k => $v) {
            $counts[$k] = (int) ($row[$k] ?? 0);
        }
    }
} catch (Throwable $e) {}

// Latest Signals for Seamless DOM Diffing (Default: Clean High-Conviction Stream)
$latestSignals = [];
$showAll = !empty($_GET['show_all']) || (isset($_GET['filter_noise']) && $_GET['filter_noise'] === '0');
$minConf = (float)($botSettings['min_ai_confidence'] ?? 60.0);

try {
    if ($showAll) {
        $sStmt = $pdo->query("
            SELECT * FROM `smc_signals`
            ORDER BY `created_at` DESC, `id` DESC
            LIMIT 25
        ");
    } else {
        // High-conviction clean stream: hide historical invalidated and low-score (< 60%) micro-signals
        $sStmt = $pdo->prepare("
            SELECT * FROM `smc_signals`
            WHERE `status` != 'INVALIDATED'
              AND (`ai_confidence_score` IS NULL OR `ai_confidence_score` >= :min_conf)
            ORDER BY `created_at` DESC, `id` DESC
            LIMIT 25
        ");
        $sStmt->execute([':min_conf' => $minConf]);
    }
    $latestSignals = $sStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$response = [
    'status'           => 'success',
    'colombo_time'     => date('Y-m-d H:i:s'),
    'tickers'          => $tickers,
    'analytics'        => $perfSummary,
    'ai_status'        => $aiStatus,
    'heartbeat'        => [
        'is_alive'       => $isAlive,
        'last_scan_ago'  => $timeSinceScanText,
        'last_scan_time' => $lastScanTime,
        'elapsed_sec'    => $elapsedSec,
        'status_msg'     => $lastScanStatus,
    ],
    'news_filter'      => [
        'enabled'        => (int)($botSettings['news_filter_enabled'] ?? 1) === 1,
        'lockout_active' => (bool)$newsLockout['lockout'],
        'active_event'   => $newsLockout['event']['title'] ?? ($botSettings['active_news_event_name'] ?? null),
        'event_details'  => $newsLockout['event'],
        'mins_remaining' => $newsLockout['mins_remaining'] ?? 0,
        'buffer_before'  => (int)($botSettings['news_buffer_before_mins'] ?? 30),
        'buffer_after'   => (int)($botSettings['news_buffer_after_mins'] ?? 30),
        'last_sync_time' => $botSettings['last_news_sync_time'] ?? null,
        'reason'         => $newsLockout['reason'],
        'todays_events'  => $todaysNews,
        'upcoming_events'=> $upcomingNews,
    ],
    'counts'           => $counts,
    'latest_signals'   => $latestSignals,
    'response_time_ms' => round((microtime(true) - $startTime) * 1000, 1),
];

echo json_encode($response, JSON_UNESCAPED_SLASHES);
