<?php
/**
 * Binance SMC Trading Bot - Deep Historical Performance Analytics Dashboard
 * Period-filtered institutional analytics across all historical SMC setups, win rates, killzones, and equity curves.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';

$pdo = getDbConnection(true);

// 1. Period Filtering Pipeline via GET parameter `period` (default: '7d')
$period = strtolower(trim((string) ($_GET['period'] ?? '7d')));
$validPeriods = ['24h', '7d', '30d', 'all'];
if (!in_array($period, $validPeriods, true)) {
    $period = '7d';
}

$dateCondition = '';
$andDateCondition = '';
$periodLabel = 'Last 7 Days';
if ($period === '24h') {
    $dateCondition = 'WHERE created_at >= NOW() - INTERVAL 24 HOUR';
    $andDateCondition = 'AND created_at >= NOW() - INTERVAL 24 HOUR';
    $periodLabel = 'Last 24 Hours';
} elseif ($period === '7d') {
    $dateCondition = 'WHERE created_at >= NOW() - INTERVAL 7 DAY';
    $andDateCondition = 'AND created_at >= NOW() - INTERVAL 7 DAY';
    $periodLabel = 'Last 7 Days';
} elseif ($period === '30d') {
    $dateCondition = 'WHERE created_at >= NOW() - INTERVAL 30 DAY';
    $andDateCondition = 'AND created_at >= NOW() - INTERVAL 30 DAY';
    $periodLabel = 'Last 30 Days';
} else {
    $dateCondition = '';
    $andDateCondition = '';
    $periodLabel = 'All-Time Cumulative';
}

$t_start = microtime(true);

// 2. Executive KPI Summary Aggregation
$t0 = microtime(true);
$kpiStmt = $pdo->query("
    SELECT 
        COUNT(*) AS total_setups,
        COUNT(CASE WHEN status = 'TRIGGERED' THEN 1 END) AS total_triggered,
        COUNT(CASE WHEN status = 'PENDING' THEN 1 END) AS total_pending,
        COUNT(CASE WHEN status = 'INVALIDATED' THEN 1 END) AS total_invalidated,
        COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) AS wins,
        COUNT(CASE WHEN outcome = 'SL_HIT' THEN 1 END) AS losses,
        COUNT(CASE WHEN outcome = 'TP1_HIT' THEN 1 END) AS tp1_wins,
        COUNT(CASE WHEN outcome = 'TP2_HIT' THEN 1 END) AS tp2_wins,
        COUNT(CASE WHEN outcome = 'ACTIVE' THEN 1 END) AS active_trades,
        COALESCE(SUM(pnl_r), 0) AS net_r,
        COALESCE(SUM(CASE WHEN pnl_r > 0 THEN pnl_r ELSE 0 END), 0) AS win_r,
        COALESCE(SUM(CASE WHEN pnl_r < 0 THEN ABS(pnl_r) ELSE 0 END), 0) AS loss_r
    FROM smc_signals
    {$dateCondition}
");
$kpis = $kpiStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$t_kpi = (microtime(true) - $t0) * 1000;

$totalSetups = (int) ($kpis['total_setups'] ?? 0);
$totalTriggered = (int) ($kpis['total_triggered'] ?? 0);
$totalPending = (int) ($kpis['total_pending'] ?? 0);
$totalInvalidated = (int) ($kpis['total_invalidated'] ?? 0);
$wins = (int) ($kpis['wins'] ?? 0);
$losses = (int) ($kpis['losses'] ?? 0);
$tp1Wins = (int) ($kpis['tp1_wins'] ?? 0);
$tp2Wins = (int) ($kpis['tp2_wins'] ?? 0);
$activeTrades = (int) ($kpis['active_trades'] ?? 0);

$resolvedTrades = $wins + $losses;
$winRate = $resolvedTrades > 0 ? round(($wins / $resolvedTrades) * 100, 1) : 0.0;
$netR = (float) ($kpis['net_r'] ?? 0.0);
$winR = (float) ($kpis['win_r'] ?? 0.0);
$lossR = (float) ($kpis['loss_r'] ?? 0.0);

$profitFactor = $lossR > 0 ? round($winR / $lossR, 2) : ($winR > 0 ? 99.9 : 0.0);
$expectancyR = $resolvedTrades > 0 ? round($netR / $resolvedTrades, 2) : 0.0;

// 3. Closed Trades for Cumulative Equity Curve & Peak-to-Valley Drawdown
$t1 = microtime(true);
$equityStmt = $pdo->query("
    SELECT 
        id, symbol, direction, outcome, pnl_r, 
        DATE_FORMAT(COALESCE(closed_at, created_at), '%Y-%m-%d %H:%i') AS trade_time
    FROM smc_signals
    WHERE outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT')
      {$andDateCondition}
    ORDER BY id ASC
");
$closedTrades = $equityStmt->fetchAll(PDO::FETCH_ASSOC);
$t_equity = (microtime(true) - $t1) * 1000;

$equityPoints = [];
$runningR = 0.0;
$peak = 0.0;
$maxDrawdown = 0.0;

if (!empty($closedTrades)) {
    $equityPoints[] = [
        't'  => $closedTrades[0]['trade_time'] . ' (Init)',
        'r'  => 0.0,
        's'  => 'BASELINE',
        'o'  => 'START',
        'dr' => 0.0
    ];
}

foreach ($closedTrades as $t) {
    $delta = (float) $t['pnl_r'];
    $runningR += $delta;
    if ($runningR > $peak) {
        $peak = $runningR;
    }
    $dd = $peak - $runningR;
    if ($dd > $maxDrawdown) {
        $maxDrawdown = $dd;
    }
    $equityPoints[] = [
        't'  => $t['trade_time'],
        'r'  => round($runningR, 2),
        's'  => $t['symbol'],
        'o'  => $t['outcome'],
        'dr' => $delta
    ];
}
$maxDrawdown = round($maxDrawdown, 2);

// 4. Section A: Pair-by-Pair Performance Matrix
$t2 = microtime(true);
$pairsStmt = $pdo->query("
    SELECT 
        symbol,
        COUNT(*) AS total_signals,
        COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) AS wins,
        COUNT(CASE WHEN outcome = 'SL_HIT' THEN 1 END) AS losses,
        COUNT(CASE WHEN outcome = 'ACTIVE' THEN 1 END) AS active_trades,
        COALESCE(SUM(pnl_r), 0) AS net_r,
        CASE 
            WHEN COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) > 0 
            THEN ROUND(COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) / COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) * 100, 1)
            ELSE NULL 
        END AS win_rate
    FROM smc_signals
    {$dateCondition}
    GROUP BY symbol
    ORDER BY net_r DESC, total_signals DESC
");
$pairRows = $pairsStmt->fetchAll(PDO::FETCH_ASSOC);
$t_pairs = (microtime(true) - $t2) * 1000;

// 5. Section B: SMC Setup Type & Confluence Breakdown
$t3 = microtime(true);
$setupStmt = $pdo->query("
    SELECT 
        CASE 
            WHEN signal_type LIKE '%IFVG%' THEN 'Inversion FVG (IFVG)'
            WHEN signal_type LIKE '%BPR%' THEN 'Balanced Price Range (BPR)'
            WHEN signal_type LIKE '%VI_%' OR signal_type LIKE 'VI%' THEN 'Volume Imbalance (VI)'
            WHEN signal_type LIKE '%MITIGATION%' THEN 'Mitigation Block'
            WHEN signal_type LIKE '%REJECTION%' THEN 'Rejection Block'
            WHEN signal_type LIKE '%PROPULSION%' THEN 'Propulsion Block'
            WHEN signal_type LIKE '%IDM%' THEN 'Inducement (IDM)'
            WHEN signal_type LIKE '%EQH%' OR signal_type LIKE '%EQL%' THEN 'Equal Highs / Lows (EQH/EQL)'
            WHEN signal_type LIKE '%BREAKER%' THEN 'Breaker Block'
            WHEN signal_type LIKE '%SWEEP%' THEN 'Liquidity Sweep'
            WHEN signal_type LIKE '%FVG%' THEN 'Fair Value Gap (FVG)'
            WHEN signal_type LIKE '%OB%' OR signal_type LIKE '%ORDER_BLOCK%' THEN 'Order Block (OB)'
            WHEN signal_type LIKE '%CHOCH%' THEN 'CHoCH (Reversal)'
            WHEN signal_type LIKE '%BOS%' THEN 'Break of Structure (BOS)'
            ELSE 'Other SMC Pattern'
        END AS setup_type,
        COUNT(*) AS total_signals,
        COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) AS wins,
        COUNT(CASE WHEN outcome = 'SL_HIT' THEN 1 END) AS losses,
        COALESCE(SUM(pnl_r), 0) AS net_r,
        CASE 
            WHEN COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) > 0 
            THEN ROUND(COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) / COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) * 100, 1)
            ELSE NULL 
        END AS win_rate
    FROM smc_signals
    {$dateCondition}
    GROUP BY setup_type
    ORDER BY net_r DESC, total_signals DESC
");
$setupRows = $setupStmt->fetchAll(PDO::FETCH_ASSOC);
$t_setup = (microtime(true) - $t3) * 1000;

// 6. Section C: Session / Killzone Matrix
$t4 = microtime(true);
$sessionStmt = $pdo->query("
    SELECT 
        CASE 
            WHEN MOD(HOUR(created_at) * 60 + MINUTE(created_at) - 330 + 1440, 1440) BETWEEN 420 AND 599 THEN 'London KZ'
            WHEN MOD(HOUR(created_at) * 60 + MINUTE(created_at) - 330 + 1440, 1440) BETWEEN 720 AND 899 THEN 'NY KZ'
            WHEN MOD(HOUR(created_at) * 60 + MINUTE(created_at) - 330 + 1440, 1440) BETWEEN 0 AND 239 THEN 'Asian Range'
            ELSE 'Off-Hours'
        END AS session_name,
        COUNT(*) AS total_signals,
        COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) AS wins,
        COUNT(CASE WHEN outcome = 'SL_HIT' THEN 1 END) AS losses,
        COALESCE(SUM(pnl_r), 0) AS net_r,
        CASE 
            WHEN COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) > 0 
            THEN ROUND(COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) / COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) * 100, 1)
            ELSE NULL 
        END AS win_rate
    FROM smc_signals
    {$dateCondition}
    GROUP BY session_name
    ORDER BY net_r DESC, total_signals DESC
");
$sessionRows = $sessionStmt->fetchAll(PDO::FETCH_ASSOC);
$t_session = (microtime(true) - $t4) * 1000;

// 7. Section D: AI Win Confidence Accuracy Table
$t5 = microtime(true);
$aiStmt = $pdo->query("
    SELECT 
        CASE 
            WHEN ai_confidence_score >= 75 THEN 'Tier 1: High Conviction (≥75%)'
            WHEN ai_confidence_score >= 60 THEN 'Tier 2: Moderate (60–74%)'
            WHEN ai_confidence_score IS NOT NULL THEN 'Tier 3: Low (<60%)'
            ELSE 'Tier 0: Unscored'
        END AS tier_name,
        COUNT(*) AS total_signals,
        COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) AS wins,
        COUNT(CASE WHEN outcome = 'SL_HIT' THEN 1 END) AS losses,
        COALESCE(SUM(pnl_r), 0) AS net_r,
        CASE 
            WHEN COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) > 0 
            THEN ROUND(COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT') THEN 1 END) / COUNT(CASE WHEN outcome IN ('TP1_HIT', 'TP2_HIT', 'SL_HIT') THEN 1 END) * 100, 1)
            ELSE NULL 
        END AS win_rate
    FROM smc_signals
    {$dateCondition}
    GROUP BY tier_name
    ORDER BY MIN(COALESCE(ai_confidence_score, 0)) DESC
");
$aiRows = $aiStmt->fetchAll(PDO::FETCH_ASSOC);
$t_ai = (microtime(true) - $t5) * 1000;

$peakQueryTimeMs = round(max($t_kpi, $t_equity, $t_pairs, $t_setup, $t_session, $t_ai), 1);
$totalQueryTimeMs = round($t_kpi + $t_equity + $t_pairs + $t_setup + $t_session + $t_ai, 1);
$queryExecutionTimeMs = $peakQueryTimeMs;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMC Performance Analytics // Binance Futures Bot</title>
    <link rel="icon" type="image/x-icon" href="favicon.ico">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Chart.js CDN for Cumulative PnL Equity Curve -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

    <style>
        :root {
            --bg-body: #080B11;
            --bg-header: #0B0E14;
            --bg-card: #0D1424;
            --bg-surface: #10192C;
            --border-subtle: rgba(255, 255, 255, 0.08);
            --border-accent: rgba(56, 189, 248, 0.3);
            --text-main: #F8FAFC;
            --text-sub: #94A3B8;
            --text-muted: #64748B;
            --accent-green: #10B981;
            --accent-red: #F43F5E;
            --accent-blue: #38BDF8;
            --accent-cyan: #06B6D4;
            --accent-amber: #F0B90B;
            --accent-purple: #C084FC;
            --font-ui: 'Plus Jakarta Sans', 'Inter', -apple-system, sans-serif;
            --font-mono: 'JetBrains Mono', monospace;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-main);
            font-family: var(--font-ui);
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            padding-bottom: 60px;
        }

        /* Top Sticky Glass Navigation */
        .analytics-navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: rgba(11, 14, 20, 0.88);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-subtle);
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-icon {
            font-size: 20px;
            color: var(--accent-amber);
            filter: drop-shadow(0 0 8px rgba(240, 185, 11, 0.5));
        }

        .brand-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: -0.01em;
            color: #FFF;
        }

        .brand-tag {
            background: rgba(192, 132, 252, 0.15);
            border: 1px solid rgba(192, 132, 252, 0.35);
            color: var(--accent-purple);
            font-size: 11px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            letter-spacing: 0.04em;
        }

        /* Period Filter Pills */
        .period-group {
            display: flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-subtle);
            border-radius: 8px;
            padding: 3px;
            gap: 4px;
        }

        .period-pill {
            text-decoration: none;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
            color: var(--text-sub);
            transition: all 0.2s ease;
            white-space: nowrap;
        }

        .period-pill:hover {
            color: #FFF;
            background: rgba(255, 255, 255, 0.05);
        }

        .period-pill.active {
            background: rgba(56, 189, 248, 0.16);
            border: 1px solid rgba(56, 189, 248, 0.4);
            color: var(--accent-blue);
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.25);
            font-weight: 700;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-nav {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
            text-decoration: none;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .btn-live-dash {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.35);
            color: var(--accent-green);
        }

        .btn-live-dash:hover {
            background: rgba(16, 185, 129, 0.22);
            box-shadow: 0 0 12px rgba(16, 185, 129, 0.25);
            color: #FFF;
        }

        .btn-calc {
            background: rgba(240, 185, 11, 0.12);
            border: 1px solid rgba(240, 185, 11, 0.35);
            color: var(--accent-amber);
        }

        .btn-calc:hover {
            background: rgba(240, 185, 11, 0.22);
            box-shadow: 0 0 12px rgba(240, 185, 11, 0.25);
            color: #FFF;
        }

        /* Container Layout */
        .analytics-container {
            max-width: 1440px;
            margin: 0 auto;
            padding: 24px 20px;
        }

        /* Page Banner */
        .page-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .page-banner h1 {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFF;
        }

        .page-banner-sub {
            color: var(--text-sub);
            font-size: 13px;
        }

        .page-banner-meta {
            font-family: var(--font-mono);
            font-size: 11px;
            color: var(--text-muted);
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-subtle);
            padding: 5px 12px;
            border-radius: 6px;
        }

        /* Executive KPI Summary Grid */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .kpi-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 18px;
            position: relative;
            overflow: hidden;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.3);
            border-color: rgba(255, 255, 255, 0.15);
        }

        .kpi-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: rgba(255, 255, 255, 0.05);
        }

        .kpi-card.kpi-accent-green::before { background: var(--accent-green); }
        .kpi-card.kpi-accent-blue::before  { background: var(--accent-blue); }
        .kpi-card.kpi-accent-cyan::before  { background: var(--accent-cyan); }
        .kpi-card.kpi-accent-amber::before { background: var(--accent-amber); }
        .kpi-card.kpi-accent-purple::before{ background: var(--accent-purple); }
        .kpi-card.kpi-accent-red::before   { background: var(--accent-red); }

        .kpi-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .kpi-val {
            font-family: var(--font-mono);
            font-size: 26px;
            font-weight: 800;
            color: #FFF;
            margin-bottom: 6px;
            line-height: 1.1;
        }

        .kpi-sub {
            font-size: 11px;
            color: var(--text-sub);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .val-positive { color: var(--accent-green) !important; text-shadow: 0 0 14px rgba(16, 185, 129, 0.3); }
        .val-negative { color: var(--accent-red) !important; text-shadow: 0 0 14px rgba(244, 63, 94, 0.3); }
        .val-neutral  { color: var(--text-main); }

        /* Chart Canvas Card */
        .chart-section-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
        }

        .card-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .card-title-box {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-title-text {
            font-size: 16px;
            font-weight: 700;
            color: #FFF;
        }

        .card-badge-pill {
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 4px;
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.3);
            color: var(--accent-blue);
        }

        .chart-canvas-wrap {
            position: relative;
            width: 100%;
            height: 300px;
        }

        /* 2-Column Grid for Data Tables */
        .tables-dual-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }

        @media (max-width: 1024px) {
            .tables-dual-grid {
                grid-template-columns: 1fr;
            }
        }

        .table-card {
            background: var(--bg-card);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.2);
        }

        .table-card-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border-subtle);
            background: rgba(255, 255, 255, 0.015);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .table-card-title {
            font-size: 14px;
            font-weight: 700;
            color: #FFF;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table.fintech-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 12px;
        }

        table.fintech-table th {
            background: rgba(16, 25, 44, 0.6);
            padding: 10px 14px;
            font-size: 11px;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--border-subtle);
            white-space: nowrap;
        }

        table.fintech-table td {
            padding: 11px 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            color: var(--text-sub);
            white-space: nowrap;
            vertical-align: middle;
        }

        table.fintech-table tr:hover td {
            background: rgba(255, 255, 255, 0.02);
            color: var(--text-main);
        }

        .td-mono {
            font-family: var(--font-mono);
            font-weight: 600;
        }

        .td-symbol {
            font-family: var(--font-mono);
            font-weight: 700;
            color: #FFF;
        }

        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        .badge-outperforming {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: var(--accent-green);
        }

        .badge-profitable {
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: var(--accent-blue);
        }

        .badge-drawdown {
            background: rgba(244, 63, 94, 0.12);
            border: 1px solid rgba(244, 63, 94, 0.35);
            color: var(--accent-red);
        }

        .badge-neutral {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border-subtle);
            color: var(--text-muted);
        }

        .symbol-link {
            color: inherit;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: color 0.15s ease;
        }

        .symbol-link:hover {
            color: var(--accent-blue);
        }

        .empty-analytics-box {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
            font-size: 13px;
        }
    </style>
</head>
<body>

    <!-- Top Sticky Glass Navigation -->
    <header class="analytics-navbar">
        <div class="nav-brand">
            <span class="brand-icon">⚡</span>
            <span class="brand-title">SMC INTELLIGENCE</span>
            <span class="brand-tag">PERFORMANCE ANALYTICS</span>
        </div>

        <!-- Period Selector Pills -->
        <div class="period-group">
            <a href="analytics.php?period=24h" class="period-pill <?php echo $period === '24h' ? 'active' : ''; ?>">🕒 24 Hours</a>
            <a href="analytics.php?period=7d" class="period-pill <?php echo $period === '7d' ? 'active' : ''; ?>">📅 7 Days</a>
            <a href="analytics.php?period=30d" class="period-pill <?php echo $period === '30d' ? 'active' : ''; ?>">🗓️ 30 Days</a>
            <a href="analytics.php?period=all" class="period-pill <?php echo $period === 'all' ? 'active' : ''; ?>">🌐 All-Time</a>
        </div>

        <div class="nav-actions">
            <a href="index.php" class="btn-nav btn-live-dash">⚡ Live Dashboard</a>
            <a href="calculator.php" target="_blank" class="btn-nav btn-calc">🧮 Calculator</a>
        </div>
    </header>

    <div class="analytics-container">

        <!-- Page Header -->
        <div class="page-banner">
            <div>
                <h1>Deep Historical Performance Analytics</h1>
                <p class="page-banner-sub">Institutional audit and statistical performance tracking for <?php echo htmlspecialchars($periodLabel); ?>.</p>
            </div>
            <div class="page-banner-meta">
                <span>⏱️ Query Time: <b><?php echo $queryExecutionTimeMs; ?>ms</b> (Total: <?php echo $totalQueryTimeMs; ?>ms)</span> &bull; 
                <span>Active Period: <b><?php echo strtoupper($period); ?></b></span>
            </div>
        </div>

        <!-- Executive KPI Summary Cards -->
        <div class="kpi-grid">
            <!-- 1. Total Setups -->
            <div class="kpi-card kpi-accent-blue">
                <div class="kpi-label">
                    <span>Total SMC Setups</span>
                    <span>📊</span>
                </div>
                <div class="kpi-val"><?php echo number_format($totalSetups); ?></div>
                <div class="kpi-sub">⚡ <b><?php echo number_format($totalTriggered); ?></b> Triggered &bull; ⏳ <?php echo $totalPending; ?> Pending</div>
            </div>

            <!-- 2. Win Rate -->
            <div class="kpi-card <?php echo $winRate >= 60 ? 'kpi-accent-green' : 'kpi-accent-amber'; ?>">
                <div class="kpi-label">
                    <span>Win Rate (Closed)</span>
                    <span>🎯</span>
                </div>
                <div class="kpi-val <?php echo $winRate >= 60 ? 'val-positive' : 'val-neutral'; ?>">
                    <?php echo $resolvedTrades > 0 ? number_format($winRate, 1) . '%' : 'N/A'; ?>
                </div>
                <div class="kpi-sub">
                    <b><?php echo $wins; ?></b> Wins (<?php echo $tp1Wins; ?> TP1, <?php echo $tp2Wins; ?> TP2) / <b><?php echo $losses; ?></b> Losses
                </div>
            </div>

            <!-- 3. Net R Multiple -->
            <div class="kpi-card <?php echo $netR >= 0 ? 'kpi-accent-green' : 'kpi-accent-red'; ?>">
                <div class="kpi-label">
                    <span>Net R-Multiple</span>
                    <span>📈</span>
                </div>
                <div class="kpi-val <?php echo $netR >= 0 ? 'val-positive' : 'val-negative'; ?>">
                    <?php echo ($netR >= 0 ? '+' : '') . number_format($netR, 1); ?>R
                </div>
                <div class="kpi-sub">
                    Gains: <b>+<?php echo number_format($winR, 1); ?>R</b> &bull; Losses: <b>-<?php echo number_format($lossR, 1); ?>R</b>
                </div>
            </div>

            <!-- 4. Profit Factor -->
            <div class="kpi-card kpi-accent-cyan">
                <div class="kpi-label">
                    <span>Profit Factor</span>
                    <span>⚖️</span>
                </div>
                <div class="kpi-val val-positive">
                    <?php echo $profitFactor >= 99 ? '&infin;' : number_format($profitFactor, 2); ?>
                </div>
                <div class="kpi-sub">Gross Wins: +<?php echo number_format($winR, 0); ?>R / Loss: <?php echo number_format($lossR, 0); ?>R</div>
            </div>

            <!-- 5. Max Drawdown in R -->
            <div class="kpi-card kpi-accent-red">
                <div class="kpi-label">
                    <span>Max Drawdown</span>
                    <span>🛡️</span>
                </div>
                <div class="kpi-val <?php echo $maxDrawdown > 0 ? 'val-negative' : 'val-neutral'; ?>">
                    -<?php echo number_format($maxDrawdown, 1); ?>R
                </div>
                <div class="kpi-sub">Peak-to-valley equity retracement</div>
            </div>

            <!-- 6. Expectancy per Trade -->
            <div class="kpi-card kpi-accent-purple">
                <div class="kpi-label">
                    <span>Expectancy / Trade</span>
                    <span>🎲</span>
                </div>
                <div class="kpi-val <?php echo $expectancyR >= 0 ? 'val-positive' : 'val-negative'; ?>">
                    <?php echo ($expectancyR >= 0 ? '+' : '') . number_format($expectancyR, 2); ?>R
                </div>
                <div class="kpi-sub">Average return per resolved setup</div>
            </div>
        </div>

        <!-- Cumulative PnL Equity Curve -->
        <div class="chart-section-card">
            <div class="card-header-row">
                <div class="card-title-box">
                    <span style="font-size: 18px;">📈</span>
                    <div>
                        <div class="card-title-text">Cumulative R Growth (Equity Curve)</div>
                        <div style="font-size: 12px; color: var(--text-muted);">Real-time closed trade R accumulation over <?php echo htmlspecialchars($periodLabel); ?></div>
                    </div>
                </div>
                <div class="card-badge-pill">
                    <?php echo count($closedTrades); ?> Closed Trades
                </div>
            </div>

            <?php if (empty($closedTrades)): ?>
                <div class="empty-analytics-box">
                    No closed trades resolved in this period yet. Check <b>7 Days</b> or <b>All-Time</b> to inspect the full equity trajectory.
                </div>
            <?php else: ?>
                <div class="chart-canvas-wrap">
                    <canvas id="equityChart"></canvas>
                </div>
            <?php endif; ?>
        </div>

        <!-- Section Tables Grid -->
        <div class="tables-dual-grid">

            <!-- Section A: Pair-by-Pair Performance Matrix -->
            <div class="table-card">
                <div class="table-card-header">
                    <div class="table-card-title">
                        <span>⚡</span>
                        <span>Pair-by-Pair Performance Matrix</span>
                    </div>
                    <span class="card-badge-pill"><?php echo count($pairRows); ?> Pairs</span>
                </div>
                <div class="table-responsive">
                    <table class="fintech-table">
                        <thead>
                            <tr>
                                <th>Pair</th>
                                <th style="text-align:right;">Signals</th>
                                <th style="text-align:center;">Win Rate</th>
                                <th style="text-align:center;">W / L</th>
                                <th style="text-align:right;">Net R</th>
                                <th style="text-align:center;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($pairRows)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;">No pair activity recorded for this period.</td></tr>
                            <?php else: ?>
                                <?php foreach ($pairRows as $pr): 
                                    $pNetR = (float) $pr['net_r'];
                                    $pWinRate = $pr['win_rate'] !== null ? (float) $pr['win_rate'] : null;
                                    $pWins = (int) $pr['wins'];
                                    $pLosses = (int) $pr['losses'];
                                    $pResolved = $pWins + $pLosses;
                                    
                                    if ($pResolved >= 5 && $pWinRate !== null && $pWinRate >= 65.0 && $pNetR > 0) {
                                        $statusClass = 'badge-outperforming';
                                        $statusText = '🔥 Outperforming';
                                    } elseif ($pNetR > 0) {
                                        $statusClass = 'badge-profitable';
                                        $statusText = '✅ Profitable';
                                    } elseif ($pNetR < 0) {
                                        $statusClass = 'badge-drawdown';
                                        $statusText = '⚠️ Drawdown';
                                    } else {
                                        $statusClass = 'badge-neutral';
                                        $statusText = '⏸ Neutral';
                                    }
                                ?>
                                    <tr>
                                        <td>
                                            <a href="chart.php?symbol=<?php echo urlencode($pr['symbol']); ?>&interval=15" target="_blank" class="symbol-link td-symbol">
                                                <span>⚡ <?php echo htmlspecialchars($pr['symbol']); ?></span>
                                            </a>
                                        </td>
                                        <td style="text-align:right;" class="td-mono"><?php echo number_format((int)$pr['total_signals']); ?></td>
                                        <td style="text-align:center;" class="td-mono">
                                            <?php if ($pWinRate !== null): ?>
                                                <span style="color:<?php echo $pWinRate >= 60 ? 'var(--accent-green)' : 'var(--text-sub)'; ?>;">
                                                    <?php echo number_format($pWinRate, 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:center;" class="td-mono">
                                            <span style="color:var(--accent-green);"><?php echo $pWins; ?></span> / <span style="color:var(--accent-red);"><?php echo $pLosses; ?></span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono">
                                            <span style="font-weight:700;color:<?php echo $pNetR >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                                <?php echo ($pNetR >= 0 ? '+' : '') . number_format($pNetR, 1); ?>R
                                            </span>
                                        </td>
                                        <td style="text-align:center;">
                                            <span class="badge-status <?php echo $statusClass; ?>"><?php echo $statusText; ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Section B: SMC Setup Type Breakdown -->
            <div class="table-card">
                <div class="table-card-header">
                    <div class="table-card-title">
                        <span>📐</span>
                        <span>SMC Pattern &amp; Confluence Breakdown</span>
                    </div>
                    <span class="card-badge-pill"><?php echo count($setupRows); ?> Patterns</span>
                </div>
                <div class="table-responsive">
                    <table class="fintech-table">
                        <thead>
                            <tr>
                                <th>Pattern Classification</th>
                                <th style="text-align:right;">Signals</th>
                                <th style="text-align:center;">Win Rate</th>
                                <th style="text-align:center;">W / L</th>
                                <th style="text-align:right;">Net R Generated</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($setupRows)): ?>
                                <tr><td colspan="5" style="text-align:center;padding:24px;">No pattern data available for this period.</td></tr>
                            <?php else: ?>
                                <?php foreach ($setupRows as $sr): 
                                    $sNetR = (float) $sr['net_r'];
                                    $sWinRate = $sr['win_rate'] !== null ? (float) $sr['win_rate'] : null;
                                    $sWins = (int) $sr['wins'];
                                    $sLosses = (int) $sr['losses'];
                                ?>
                                    <tr>
                                        <td style="font-weight:600;color:#FFF;">
                                            <code><?php echo htmlspecialchars($sr['setup_type']); ?></code>
                                        </td>
                                        <td style="text-align:right;" class="td-mono"><?php echo number_format((int)$sr['total_signals']); ?></td>
                                        <td style="text-align:center;" class="td-mono">
                                            <?php if ($sWinRate !== null): ?>
                                                <span style="color:<?php echo $sWinRate >= 60 ? 'var(--accent-green)' : 'var(--text-sub)'; ?>;">
                                                    <?php echo number_format($sWinRate, 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:center;" class="td-mono">
                                            <span style="color:var(--accent-green);"><?php echo $sWins; ?></span> / <span style="color:var(--accent-red);"><?php echo $sLosses; ?></span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono">
                                            <span style="font-weight:700;color:<?php echo $sNetR >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                                <?php echo ($sNetR >= 0 ? '+' : '') . number_format($sNetR, 1); ?>R
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Section Tables Grid 2 -->
        <div class="tables-dual-grid">

            <!-- Section C: Session / Killzone Matrix -->
            <div class="table-card">
                <div class="table-card-header">
                    <div class="table-card-title">
                        <span>🌐</span>
                        <span>Session &amp; Killzone Performance</span>
                    </div>
                    <span class="card-badge-pill">UTC Sessions</span>
                </div>
                <div class="table-responsive">
                    <table class="fintech-table">
                        <thead>
                            <tr>
                                <th>Session</th>
                                <th style="text-align:right;">Signals</th>
                                <th style="text-align:center;">Win Rate</th>
                                <th style="text-align:center;">W / L</th>
                                <th style="text-align:right;">Net R</th>
                                <th style="text-align:right;">Avg R / Trade</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sessionRows)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;">No session data available.</td></tr>
                            <?php else: ?>
                                <?php foreach ($sessionRows as $kz): 
                                    $kzNetR = (float) $kz['net_r'];
                                    $kzWinRate = $kz['win_rate'] !== null ? (float) $kz['win_rate'] : null;
                                    $kzWins = (int) $kz['wins'];
                                    $kzLosses = (int) $kz['losses'];
                                    $kzTotalTrades = $kzWins + $kzLosses;
                                    $avgR = $kzTotalTrades > 0 ? round($kzNetR / $kzTotalTrades, 2) : 0.0;
                                    
                                    $icon = '🌙';
                                    if (strpos($kz['session_name'], 'London') !== false) $icon = '🇬🇧';
                                    elseif (strpos($kz['session_name'], 'NY') !== false) $icon = '🇺🇸';
                                    elseif (strpos($kz['session_name'], 'Asian') !== false) $icon = '🇯🇵';
                                ?>
                                    <tr>
                                        <td style="font-weight:700;color:#FFF;">
                                            <span><?php echo $icon; ?> <?php echo htmlspecialchars($kz['session_name']); ?></span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono"><?php echo number_format((int)$kz['total_signals']); ?></td>
                                        <td style="text-align:center;" class="td-mono">
                                            <?php if ($kzWinRate !== null): ?>
                                                <span style="color:<?php echo $kzWinRate >= 60 ? 'var(--accent-green)' : 'var(--text-sub)'; ?>;">
                                                    <?php echo number_format($kzWinRate, 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:center;" class="td-mono">
                                            <span style="color:var(--accent-green);"><?php echo $kzWins; ?></span> / <span style="color:var(--accent-red);"><?php echo $kzLosses; ?></span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono">
                                            <span style="font-weight:700;color:<?php echo $kzNetR >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                                <?php echo ($kzNetR >= 0 ? '+' : '') . number_format($kzNetR, 1); ?>R
                                            </span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono">
                                            <span style="color:<?php echo $avgR >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                                <?php echo ($avgR >= 0 ? '+' : '') . number_format($avgR, 2); ?>R
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Section D: AI Win Confidence Accuracy Table -->
            <div class="table-card">
                <div class="table-card-header">
                    <div class="table-card-title">
                        <span>🤖</span>
                        <span>AI Win Confidence Calibration Matrix</span>
                    </div>
                    <span class="card-badge-pill">Model Calibration</span>
                </div>
                <div class="table-responsive">
                    <table class="fintech-table">
                        <thead>
                            <tr>
                                <th>AI Conviction Tier</th>
                                <th style="text-align:right;">Signals</th>
                                <th style="text-align:center;">Win Rate</th>
                                <th style="text-align:center;">W / L</th>
                                <th style="text-align:right;">Net R Generated</th>
                                <th style="text-align:center;">Calibration Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($aiRows)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;">No AI calibration data available.</td></tr>
                            <?php else: ?>
                                <?php foreach ($aiRows as $ar): 
                                    $aNetR = (float) $ar['net_r'];
                                    $aWinRate = $ar['win_rate'] !== null ? (float) $ar['win_rate'] : null;
                                    $aWins = (int) $ar['wins'];
                                    $aLosses = (int) $ar['losses'];
                                    
                                    $calStatus = 'badge-neutral';
                                    $calText = 'Baseline';
                                    if (strpos($ar['tier_name'], 'High') !== false) {
                                        $calStatus = ($aWinRate !== null && $aWinRate >= 70) ? 'badge-outperforming' : 'badge-profitable';
                                        $calText = '🎯 Calibrated';
                                    } elseif (strpos($ar['tier_name'], 'Moderate') !== false) {
                                        $calStatus = 'badge-profitable';
                                        $calText = '✅ Validated';
                                    } elseif (strpos($ar['tier_name'], 'Low') !== false) {
                                        $calStatus = 'badge-neutral';
                                        $calText = '⚙️ Normal Filter';
                                    }
                                ?>
                                    <tr>
                                        <td style="font-weight:600;color:#FFF;">
                                            <?php echo htmlspecialchars($ar['tier_name']); ?>
                                        </td>
                                        <td style="text-align:right;" class="td-mono"><?php echo number_format((int)$ar['total_signals']); ?></td>
                                        <td style="text-align:center;" class="td-mono">
                                            <?php if ($aWinRate !== null): ?>
                                                <span style="color:<?php echo $aWinRate >= 60 ? 'var(--accent-green)' : 'var(--text-sub)'; ?>;">
                                                    <?php echo number_format($aWinRate, 1); ?>%
                                                </span>
                                            <?php else: ?>
                                                <span style="color:var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:center;" class="td-mono">
                                            <span style="color:var(--accent-green);"><?php echo $aWins; ?></span> / <span style="color:var(--accent-red);"><?php echo $aLosses; ?></span>
                                        </td>
                                        <td style="text-align:right;" class="td-mono">
                                            <span style="font-weight:700;color:<?php echo $aNetR >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                                <?php echo ($aNetR >= 0 ? '+' : '') . number_format($aNetR, 1); ?>R
                                            </span>
                                        </td>
                                        <td style="text-align:center;">
                                            <span class="badge-status <?php echo $calStatus; ?>"><?php echo $calText; ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

    </div>

    <!-- Chart.js Cumulative Equity Curve Initialization -->
    <?php if (!empty($closedTrades)): ?>
    <script>
        (function() {
            const rawData = <?php echo json_encode($equityPoints, JSON_UNESCAPED_SLASHES); ?>;
            const ctx = document.getElementById('equityChart');
            if (!ctx || !Array.isArray(rawData) || rawData.length === 0) return;

            const labels = rawData.map(p => p.t);
            const values = rawData.map(p => p.r);

            // Determine line color based on final trajectory
            const finalR = values[values.length - 1];
            const lineColor = finalR >= 0 ? '#10B981' : '#F43F5E';
            const gradientBg = ctx.getContext('2d').createLinearGradient(0, 0, 0, 300);
            if (finalR >= 0) {
                gradientBg.addColorStop(0, 'rgba(16, 185, 129, 0.28)');
                gradientBg.addColorStop(1, 'rgba(16, 185, 129, 0.00)');
            } else {
                gradientBg.addColorStop(0, 'rgba(244, 63, 94, 0.28)');
                gradientBg.addColorStop(1, 'rgba(244, 63, 94, 0.00)');
            }

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Cumulative PnL (R)',
                        data: values,
                        borderColor: lineColor,
                        borderWidth: 2.2,
                        pointRadius: values.length > 80 ? 0 : 3,
                        pointHoverRadius: 6,
                        pointBackgroundColor: lineColor,
                        fill: true,
                        backgroundColor: gradientBg,
                        tension: 0.15
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(11, 14, 20, 0.95)',
                            titleColor: '#F8FAFC',
                            bodyColor: '#94A3B8',
                            borderColor: 'rgba(255, 255, 255, 0.12)',
                            borderWidth: 1,
                            padding: 12,
                            displayColors: false,
                            callbacks: {
                                title: function(context) {
                                    const idx = context[0].dataIndex;
                                    const pt = rawData[idx];
                                    return (pt.s && pt.s !== 'START') ? `⚡ ${pt.s} // ${pt.t}` : pt.t;
                                },
                                label: function(context) {
                                    const idx = context.dataIndex;
                                    const pt = rawData[idx];
                                    const rVal = (pt.r >= 0 ? '+' : '') + pt.r.toFixed(1) + 'R';
                                    const deltaStr = pt.dr ? ` (${pt.dr >= 0 ? '+' : ''}${pt.dr.toFixed(1)}R)` : '';
                                    const outcomeStr = pt.o && pt.o !== 'START' ? `Outcome: ${pt.o} | ` : '';
                                    return `${outcomeStr}Cumulative: ${rVal}${deltaStr}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                color: 'rgba(255, 255, 255, 0.04)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#64748B',
                                font: { family: "'JetBrains Mono', monospace", size: 10 },
                                maxTicksLimit: 8
                            }
                        },
                        y: {
                            grid: {
                                color: 'rgba(255, 255, 255, 0.05)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#94A3B8',
                                font: { family: "'JetBrains Mono', monospace", size: 11 },
                                callback: function(value) {
                                    return (value >= 0 ? '+' : '') + value + 'R';
                                }
                            }
                        }
                    }
                }
            });
        })();
    </script>
    <?php endif; ?>

</body>
</html>
