<?php
/**
 * Binance SMC Trading Bot - Standalone Live TradingView Advanced Chart Page
 * Dual-Mode Architecture:
 * - Mode A (Default): Official TradingView Lightweight Charts Engine (v4.1.3) with Auto-Marked SMC Trade Boundaries (Entry, SL, TP1, TP2).
 * - Mode B: Standard TradingView Embed Widget (BINANCE:USDT.P) for comprehensive full-feature analysis.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

// 1. Strict Binance Perpetual Symbol Resolution
$rawSymbol = strtoupper(trim((string) ($_GET['symbol'] ?? 'BTCUSDT')));
// Remove existing exchange prefix or .P if passed
$cleanSymbol = preg_replace('/^(BINANCE:)?(.*?)(\.P)?$/i', '$2', $rawSymbol);
$cleanSymbol = preg_replace('/[^A-Z0-9]/', '', $cleanSymbol) ?: 'BTCUSDT';
$symbol = $cleanSymbol;
$tvSymbol = 'BINANCE:' . $cleanSymbol . '.P';

// 2. Interval resolution & strict bi-directional normalization mapping
$rawInterval = strtolower(trim((string) ($_GET['interval'] ?? '15m')));

// Map to Binance Futures Kline Interval
$binanceIntervalMap = [
    '1'     => '1m',
    '1m'    => '1m',
    '3'     => '3m',
    '3m'    => '3m',
    '5'     => '5m',
    '5m'    => '5m',
    '15'    => '15m',
    '15m'   => '15m',
    '30'    => '30m',
    '30m'   => '30m',
    '45'    => '45m',
    '45m'   => '45m',
    '1h'    => '1h',
    '60'    => '1h',
    '60m'   => '1h',
    '2h'    => '2h',
    '120'   => '2h',
    '3h'    => '3h',
    '180'   => '3h',
    '4h'    => '4h',
    '240'   => '4h',
    '1d'    => '1d',
    'd'     => '1d',
    'daily' => '1d',
    '1w'    => '1w',
    'w'     => '1w',
];

// Map to TradingView Standard Widget Resolution
$tvResolutionMap = [
    '1m'  => '1',
    '3m'  => '3',
    '5m'  => '5',
    '15m' => '15',
    '30m' => '30',
    '45m' => '45',
    '1h'  => '60',
    '2h'  => '120',
    '3h'  => '180',
    '4h'  => '240',
    '1d'  => 'D',
    '1w'  => 'W',
];

$binanceInterval = $binanceIntervalMap[$rawInterval] ?? '15m';
$tvResolution    = $tvResolutionMap[$binanceInterval] ?? '15';
$intervalNumeric = $tvResolution;

// 3. Trade parameters
$dir = strtoupper(trim((string) ($_GET['direction'] ?? $_GET['dir'] ?? 'LONG')));
if ($dir !== 'SHORT') {
    $dir = 'LONG';
}

$entryLow = isset($_GET['entry_low']) ? (float) $_GET['entry_low'] : (isset($_GET['entry']) ? (float) $_GET['entry'] : 0.0);
$entryHigh = isset($_GET['entry_high']) ? (float) $_GET['entry_high'] : $entryLow;
if ($entryHigh <= 0.0) {
    $entryHigh = $entryLow;
}
$sl = isset($_GET['sl']) ? (float) $_GET['sl'] : (isset($_GET['stop_loss']) ? (float) $_GET['stop_loss'] : 0.0);
$tp1 = isset($_GET['tp1']) ? (float) $_GET['tp1'] : (isset($_GET['tp']) ? (float) $_GET['tp'] : (isset($_GET['target_price']) ? (float) $_GET['target_price'] : 0.0));
$tp2 = (isset($_GET['tp2']) && $_GET['tp2'] !== '') ? (float) $_GET['tp2'] : ((isset($_GET['target_price_2']) && $_GET['target_price_2'] !== '') ? (float) $_GET['target_price_2'] : null);

$pnlR = (isset($_GET['pnl_r']) && $_GET['pnl_r'] !== '') ? (float) $_GET['pnl_r'] : ((isset($_GET['pnl']) && $_GET['pnl'] !== '') ? (float) $_GET['pnl'] : null);
$ai = (isset($_GET['ai']) && $_GET['ai'] !== '') ? (float) $_GET['ai'] : ((isset($_GET['ai_confidence_score']) && $_GET['ai_confidence_score'] !== '') ? (float) $_GET['ai_confidence_score'] : null);
$rr = (isset($_GET['rr']) && $_GET['rr'] !== '') ? trim((string) $_GET['rr']) : '1:2.0';

// Confluence tags resolution
$rawConf = trim((string) ($_GET['confluences'] ?? $_GET['conf'] ?? ''));
$confluencesList = [];
if (!empty($rawConf)) {
    $decoded = json_decode($rawConf, true);
    if (is_array($decoded)) {
        $confluencesList = $decoded;
    } else {
        $confluencesList = array_filter(array_map('trim', explode(',', $rawConf)));
    }
}

// 4. Dynamic Decimal Precision Calculation
$allPositivePrices = array_values(array_filter([$entryLow, $entryHigh, $sl, $tp1, (float)$tp2], fn($v) => $v > 0));
$refPrice = !empty($allPositivePrices) ? min($allPositivePrices) : 100.0;

function computeDecimalPrecision(float $val): int {
    if ($val >= 500) return 2;
    if ($val >= 10) return 2;
    if ($val >= 1) return 4;
    if ($val >= 0.01) return 5;
    if ($val >= 0.0001) return 6;
    return 8;
}

$chartPrecision = computeDecimalPrecision($refPrice);

function formatHUDPrice(?float $val, int $precision = 2): string {
    if ($val === null || $val <= 0) return '-';
    if ($val >= 1000) {
        return number_format($val, 2);
    }
    return number_format($val, $precision);
}

// 5. Calculate SL distance %
$entryMid = ($entryLow > 0 && $entryHigh > 0) ? ($entryLow + $entryHigh) / 2 : max($entryLow, $entryHigh);
$slDistPct = ($entryMid > 0 && $sl > 0) ? abs(($entryMid - $sl) / $entryMid * 100) : 0.0;

// 6. Format HUD Labels
if ($entryLow > 0 && $entryHigh > 0) {
    $entryFormatted = ($entryLow === $entryHigh) 
        ? '$' . formatHUDPrice($entryLow, $chartPrecision) 
        : '$' . formatHUDPrice($entryLow, $chartPrecision) . ' &ndash; $' . formatHUDPrice($entryHigh, $chartPrecision);
} else {
    $entryFormatted = '-';
}

$slFormatted = $sl > 0 ? '$' . formatHUDPrice($sl, $chartPrecision) : '-';
$tp1Formatted = $tp1 > 0 ? '$' . formatHUDPrice($tp1, $chartPrecision) : '-';
$tp2Formatted = ($tp2 !== null && $tp2 > 0) ? '$' . formatHUDPrice($tp2, $chartPrecision) : '-';

// 7. Futures Calculator deep-link URL
$calcUrl = "calculator.php?symbol=" . urlencode($symbol) . "&direction=" . urlencode($dir);
if ($entryLow > 0) $calcUrl .= "&entry=" . $entryLow;
if ($sl > 0) $calcUrl .= "&sl=" . $sl;
if ($tp1 > 0) $calcUrl .= "&tp=" . $tp1 . "&exit=" . $tp1;
$calcUrl .= "&side=" . urlencode($dir) . "&leverage=10";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($symbol); ?> [<?php echo $dir; ?>] // Live SMC Visual Execution Chart</title>
    <link rel="icon" type="image/x-icon" href="favicon.ico">
    <!-- Google Fonts: Plus Jakarta Sans & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-hud: #080B11;
            --bg-chart: #0B0E14;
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
            --font-ui: 'Plus Jakarta Sans', 'Inter', -apple-system, sans-serif;
            --font-mono: 'JetBrains Mono', monospace;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            width: 100%;
            height: 100%;
            background-color: var(--bg-chart);
            color: var(--text-main);
            font-family: var(--font-ui);
            overflow: hidden;
            -webkit-font-smoothing: antialiased;
        }

        /* Header & HUD Ribbon (height: 64px) */
        .hud-ribbon {
            height: 64px;
            min-height: 64px;
            background: var(--bg-hud);
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 16px;
            gap: 14px;
            z-index: 100;
            position: relative;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
        }

        .hud-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        /* Brand Badge */
        .hud-brand {
            display: flex;
            align-items: center;
            gap: 6px;
            padding-right: 12px;
            border-right: 1px solid var(--border-subtle);
        }

        .hud-brand-text {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #94A3B8;
            white-space: nowrap;
        }

        .hud-brand-text span {
            color: var(--accent-amber);
        }

        /* Coin Identifier */
        .hud-coin {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .hud-symbol {
            font-family: var(--font-mono);
            font-size: 16px;
            font-weight: 800;
            color: #FFF;
            letter-spacing: -0.01em;
        }

        .hud-dir-badge {
            font-size: 11px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .hud-dir-long {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: var(--accent-green);
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.2);
        }

        .hud-dir-short {
            background: rgba(244, 63, 94, 0.15);
            border: 1px solid rgba(244, 63, 94, 0.4);
            color: var(--accent-red);
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.2);
        }

        .hud-ai-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: var(--accent-blue);
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 4px;
            white-space: nowrap;
        }

        .hud-ai-pill.high {
            background: rgba(16, 185, 129, 0.15);
            border-color: rgba(16, 185, 129, 0.4);
            color: var(--accent-green);
        }

        .hud-confluences {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
        }

        .hud-conf-pill {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .hud-conf-pill.ote {
            background: rgba(245, 158, 11, 0.15);
            border: 1px solid rgba(245, 158, 11, 0.4);
            color: #F59E0B;
        }

        .hud-conf-pill.disc {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #10B981;
        }

        .hud-conf-pill.prem {
            background: rgba(244, 63, 94, 0.15);
            border: 1px solid rgba(244, 63, 94, 0.4);
            color: #F43F5E;
        }

        .hud-conf-pill.kz {
            background: rgba(56, 189, 248, 0.15);
            border: 1px solid rgba(56, 189, 248, 0.4);
            color: #38BDF8;
        }

        .hud-conf-pill.smt {
            background: rgba(168, 85, 247, 0.15);
            border: 1px solid rgba(168, 85, 247, 0.4);
            color: #C084FC;
            box-shadow: 0 0 8px rgba(168, 85, 247, 0.25);
        }

        .hud-conf-pill.judas {
            background: rgba(236, 72, 153, 0.15);
            border: 1px solid rgba(236, 72, 153, 0.4);
            color: #F472B6;
            box-shadow: 0 0 8px rgba(236, 72, 153, 0.25);
        }

        .hud-conf-pill.idm, .hud-conf-pill.eq {
            background: rgba(14, 165, 233, 0.15);
            border: 1px solid rgba(14, 165, 233, 0.4);
            color: #38BDF8;
        }

        /* Center HUD: Mode Toggle & SMC Matrix */
        .hud-center {
            display: flex;
            align-items: center;
            gap: 14px;
            overflow-x: auto;
        }

        /* Sleek Segmented Switcher */
        .hud-view-toggle {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border-subtle);
            border-radius: 8px;
            padding: 3px;
            gap: 3px;
            flex-shrink: 0;
        }

        .view-toggle-btn {
            background: transparent;
            border: 1px solid transparent;
            color: var(--text-sub);
            font-family: var(--font-ui);
            font-size: 11px;
            font-weight: 700;
            padding: 5px 12px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s ease;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .view-toggle-btn:hover {
            color: #FFF;
            background: rgba(255, 255, 255, 0.06);
        }

        .view-toggle-btn.active {
            background: rgba(56, 189, 248, 0.16);
            color: var(--accent-blue);
            border-color: rgba(56, 189, 248, 0.4);
            box-shadow: 0 0 12px rgba(56, 189, 248, 0.2);
        }

        /* Live SMC Reference Matrix */
        .hud-matrix {
            display: flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .hud-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border-subtle);
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 11px;
        }

        .hud-label {
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            font-size: 10px;
        }

        .hud-val {
            font-family: var(--font-mono);
            font-weight: 700;
            font-size: 12px;
        }

        .hud-val-entry { color: var(--accent-blue); }
        .hud-val-sl { color: var(--accent-red); }
        .hud-val-tp1 { color: var(--accent-green); }
        .hud-val-tp2 { color: var(--accent-cyan); }
        .hud-val-rr { color: var(--accent-amber); }

        .hud-sub {
            font-size: 10px;
            font-weight: 500;
            opacity: 0.85;
            margin-left: 2px;
        }

        /* Action Buttons (Right HUD) */
        .hud-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .hud-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .hud-btn-calc {
            background: rgba(240, 185, 11, 0.12);
            border: 1px solid rgba(240, 185, 11, 0.4);
            color: var(--accent-amber);
        }

        .hud-btn-calc:hover {
            background: rgba(240, 185, 11, 0.22);
            box-shadow: 0 0 12px rgba(240, 185, 11, 0.25);
            color: #FFF;
        }

        .hud-btn-back {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border-subtle);
            color: var(--text-sub);
        }

        .hud-btn-back:hover {
            background: rgba(244, 63, 94, 0.15);
            border-color: rgba(244, 63, 94, 0.4);
            color: #FFF;
        }

        /* Full-Screen Chart Viewport (height: calc(100vh - 64px)) */
        .chart-viewport {
            width: 100%;
            height: calc(100vh - 64px);
            position: relative;
            background: var(--bg-chart);
        }

        /* Mode A: Lightweight Charts Container */
        #lightweight_chart_container {
            width: 100%;
            height: 100%;
            position: relative;
            background-color: var(--bg-chart);
        }

        #lw_chart {
            width: 100%;
            height: 100%;
        }

        .lw-loading-overlay {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            color: #94A3B8;
            font-family: var(--font-mono);
            font-size: 13px;
            z-index: 50;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }

        .lw-spinner {
            width: 36px;
            height: 36px;
            border: 3px solid rgba(56, 189, 248, 0.15);
            border-top-color: #38BDF8;
            border-radius: 50%;
            animation: lwSpin 0.8s linear infinite;
        }

        @keyframes lwSpin {
            to { transform: rotate(360deg); }
        }

        .lw-legend {
            position: absolute;
            top: 14px;
            left: 16px;
            z-index: 20;
            display: flex;
            flex-direction: column;
            gap: 4px;
            background: rgba(8, 11, 17, 0.82);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 8px;
            padding: 8px 12px;
            pointer-events: none;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.3);
        }

        .lw-legend-row {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .lw-legend-title {
            font-weight: 800;
            font-size: 13px;
            color: #F8FAFC;
            letter-spacing: -0.01em;
        }

        .lw-legend-price {
            font-size: 14px;
            font-weight: 800;
            color: #FFF;
        }

        .lw-legend-change {
            font-size: 11px;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 4px;
            display: none;
        }

        .lw-legend-change.up {
            display: inline-block;
            background: rgba(16, 185, 129, 0.15);
            color: var(--accent-green);
        }

        .lw-legend-change.down {
            display: inline-block;
            background: rgba(244, 63, 94, 0.15);
            color: var(--accent-red);
        }

        .lw-legend-sub {
            display: flex;
            gap: 10px;
            font-size: 11px;
            color: #94A3B8;
        }

        .lw-legend-sub b {
            color: #F8FAFC;
        }

        /* Mode B: TradingView Advanced Widget Container */
        #tradingview_widget_container {
            width: 100%;
            height: 100%;
        }

        #tradingview_chart {
            width: 100%;
            height: 100%;
        }

        @media (max-width: 1200px) {
            .hud-matrix {
                display: none;
            }
        }

        @media (max-width: 800px) {
            .hud-brand {
                display: none;
            }
        }
    </style>
</head>
<body>

    <!-- Header & HUD Ribbon (height: 64px) -->
    <header class="hud-ribbon">
        <div class="hud-left">
            <!-- Brand Badge -->
            <div class="hud-brand">
                <span class="hud-brand-text"><span>⚡</span> SMC INTELLIGENCE // LIVE CHART</span>
            </div>

            <!-- Coin Identifier -->
            <div class="hud-coin">
                <span class="hud-symbol"><?php echo htmlspecialchars($symbol); ?></span><span class="hud-tf-pill" style="background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.35);color:#38bdf8;padding:2px 7px;border-radius:4px;font-size:11px;font-weight:700;font-family:'JetBrains Mono',monospace;letter-spacing:0.5px;">⚡ <?php echo htmlspecialchars($binanceInterval); ?></span>
                <span class="hud-dir-badge <?php echo $dir === 'LONG' ? 'hud-dir-long' : 'hud-dir-short'; ?>"><?php echo $dir; ?></span>
                <?php if ($ai !== null): ?>
                    <span class="hud-ai-pill <?php echo $ai >= 70 ? 'high' : ''; ?>">🎯 <?php echo number_format($ai, 1); ?>% AI Win Conf.</span>
                <?php endif; ?>
                <?php if (!empty($confluencesList)): ?>
                    <div class="hud-confluences">
                        <?php foreach ($confluencesList as $cTag):
                            $cleanTag = strtoupper(trim((string)$cTag));
                            $pillClass = 'kz';
                            $label = $cleanTag;
                            if ($cleanTag === 'OTE_FIB') { $pillClass = 'ote'; $label = '🎯 OTE Fib'; }
                            elseif ($cleanTag === 'DEEP_DISCOUNT') { $pillClass = 'disc'; $label = '💎 Deep Disc.'; }
                            elseif ($cleanTag === 'DISCOUNT') { $pillClass = 'disc'; $label = 'Discount'; }
                            elseif ($cleanTag === 'DEEP_PREMIUM') { $pillClass = 'prem'; $label = '💎 Deep Prem.'; }
                            elseif ($cleanTag === 'PREMIUM') { $pillClass = 'prem'; $label = 'Premium'; }
                            elseif ($cleanTag === 'LONDON_KZ') { $pillClass = 'kz'; $label = '🇬🇧 London KZ'; }
                            elseif ($cleanTag === 'NY_KZ') { $pillClass = 'kz'; $label = '🇺🇸 NY KZ'; }
                            elseif ($cleanTag === 'SMT_DIVERGENCE') { $pillClass = 'smt'; $label = '⚡ SMT Div'; }
                            elseif ($cleanTag === 'JUDAS_SWING') { $pillClass = 'judas'; $label = '🗡️ Judas Swing'; }
                            elseif ($cleanTag === 'IDM_SWEPT') { $pillClass = 'idm'; $label = '🎯 IDM Swept'; }
                            elseif ($cleanTag === 'EQH_EQL_POOL') { $pillClass = 'eq'; $label = '⚡ EQ Pool'; }
                            elseif ($cleanTag === 'HTF_ALIGNED') { $pillClass = 'disc'; $label = '🌐 HTF Aligned'; }
                        ?>
                            <span class="hud-conf-pill <?php echo $pillClass; ?>"><?php echo htmlspecialchars($label); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Center: Segmented Toggle Switch & Live Matrix -->
        <div class="hud-center">
            <!-- Sleek Segmented Switcher -->
            <div class="hud-view-toggle">
                <button type="button" id="btnModeA" class="view-toggle-btn active" onclick="switchChartMode('lightweight')" title="Auto-marked visual Entry, SL, and TP levels">
                    ⚡ Auto-Marked SMC View
                </button>
                <button type="button" id="btnModeB" class="view-toggle-btn" onclick="switchChartMode('tradingview')" title="Official interactive TradingView widget">
                    🌐 Standard TV Widget
                </button>
            </div>

            <!-- Live SMC Reference Matrix -->
            <div class="hud-matrix">
                <div class="hud-chip">
                    <span class="hud-label">Entry:</span>
                    <span class="hud-val hud-val-entry"><?php echo $entryFormatted; ?></span>
                </div>

                <div class="hud-chip">
                    <span class="hud-label">SL:</span>
                    <span class="hud-val hud-val-sl"><?php echo $slFormatted; ?>
                        <?php if ($slDistPct > 0): ?>
                            <span class="hud-sub">(-<?php echo number_format($slDistPct, 2); ?>%)</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="hud-chip">
                    <span class="hud-label">TP1:</span>
                    <span class="hud-val hud-val-tp1"><?php echo $tp1Formatted; ?>
                        <?php if ($tp1 > 0): ?>
                            <span class="hud-sub">(+2.0R)</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="hud-chip">
                    <span class="hud-label">TP2:</span>
                    <span class="hud-val hud-val-tp2"><?php echo $tp2Formatted; ?>
                        <?php if ($tp2 !== null && $tp2 > 0): ?>
                            <span class="hud-sub">(+3.0R)</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="hud-chip">
                    <span class="hud-label">R:R:</span>
                    <span class="hud-val hud-val-rr"><?php echo htmlspecialchars($rr); ?></span>
                </div>

                <?php if ($pnlR !== null): ?>
                <div class="hud-chip">
                    <span class="hud-label">PnL:</span>
                    <span class="hud-val <?php echo $pnlR >= 0 ? 'hud-val-tp1' : 'hud-val-sl'; ?>"><?php echo ($pnlR > 0 ? '+' : '') . number_format($pnlR, 1); ?>R</span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="hud-right">
            <a href="<?php echo htmlspecialchars($calcUrl); ?>" target="_blank" class="hud-btn hud-btn-calc" title="Open in Futures Calculator">🧮 Calculator</a>
            <a href="index.php" onclick="if(window.opener){window.close();return false;}" class="hud-btn hud-btn-back" title="Return to Dashboard">✕ Back to Dashboard</a>
        </div>
    </header>

    <!-- Full-Screen Chart Viewport (height: calc(100vh - 64px)) -->
    <main class="chart-viewport">
        <!-- Mode A: Lightweight Charts Container (Active by Default) -->
        <div id="lightweight_chart_container">
            <div id="lw_chart"></div>

            <!-- Loading Spinner & Error Overlay -->
            <div id="lw_loading" class="lw-loading-overlay">
                <div class="lw-spinner"></div>
                <div id="lw_loading_text" class="lw-loading-text">Loading <?php echo htmlspecialchars($symbol); ?> Candlesticks...</div>
            </div>

            <!-- High-Contrast Dark Fintech Interactive Legend -->
            <div id="lw_legend" class="lw-legend">
                <div class="lw-legend-row">
                    <span class="lw-legend-title">⚡ <?php echo htmlspecialchars($symbol); ?> &bull; <?php echo htmlspecialchars($binanceInterval); ?></span>
                    <span id="lw_legend_price" class="lw-legend-price mono">-</span>
                    <span id="lw_legend_change" class="lw-legend-change mono">-</span>
                </div>
                <div id="lw_legend_ohlc" class="lw-legend-sub mono">
                    <span>O: <b id="lw_ohlc_o">-</b></span>
                    <span>H: <b id="lw_ohlc_h">-</b></span>
                    <span>L: <b id="lw_ohlc_l">-</b></span>
                    <span>C: <b id="lw_ohlc_c">-</b></span>
                    <span>Vol: <b id="lw_ohlc_v">-</b></span>
                </div>
            </div>
        </div>

        <!-- Mode B: Standard TradingView Advanced Widget Container (Lazy Loaded on Toggle) -->
        <div id="tradingview_widget_container" style="display: none;">
            <div id="tradingview_chart"></div>
        </div>
    </main>

    <!-- Mode A Library: Official TradingView Lightweight Charts (v4.1.3) -->
    <script src="https://unpkg.com/lightweight-charts@4.1.3/dist/lightweight-charts.standalone.production.js"></script>
    <!-- Mode B Library: Official TradingView Embed Widget -->
    <script type="text/javascript" src="https://s3.tradingview.com/tv.js"></script>

    <script type="text/javascript">
        (function() {
            // Configuration injected from PHP
            const CONFIG = {
                symbol: "<?php echo htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8'); ?>",
                tvSymbol: "<?php echo htmlspecialchars($tvSymbol, ENT_QUOTES, 'UTF-8'); ?>",
                binanceInterval: "<?php echo htmlspecialchars($binanceInterval, ENT_QUOTES, 'UTF-8'); ?>",
                tvResolution: "<?php echo htmlspecialchars($tvResolution, ENT_QUOTES, 'UTF-8'); ?>",
                intervalNumeric: "<?php echo htmlspecialchars($tvResolution, ENT_QUOTES, 'UTF-8'); ?>",
                direction: "<?php echo htmlspecialchars($dir, ENT_QUOTES, 'UTF-8'); ?>",
                entryLow: <?php echo (float) $entryLow; ?>,
                entryHigh: <?php echo (float) $entryHigh; ?>,
                sl: <?php echo (float) $sl; ?>,
                tp1: <?php echo (float) $tp1; ?>,
                tp2: <?php echo ($tp2 !== null ? (float) $tp2 : 'null'); ?>,
                pnlR: <?php echo ($pnlR !== null ? (float) $pnlR : 'null'); ?>,
                precision: <?php echo (int) $chartPrecision; ?>
            };

            let currentMode = 'lightweight';
            let lwChartInstance = null;
            let candleSeries = null;
            let volumeSeries = null;
            let tvWidgetInstance = null;
            let latestCandleData = null;

            // Helper: dynamic numeric formatter
            function formatPrice(val, decimals) {
                if (val === null || val === undefined || isNaN(val)) return '-';
                const dec = (decimals !== undefined) ? decimals : CONFIG.precision;
                return Number(val).toLocaleString('en-US', {
                    minimumFractionDigits: dec,
                    maximumFractionDigits: dec
                });
            }

            function formatVolume(vol) {
                if (!vol || isNaN(vol)) return '-';
                const num = parseFloat(vol);
                if (num >= 1e9) return (num / 1e9).toFixed(2) + 'B';
                if (num >= 1e6) return (num / 1e6).toFixed(2) + 'M';
                if (num >= 1e3) return (num / 1e3).toFixed(1) + 'K';
                return num.toFixed(0);
            }

            function updateLegend(c, vol) {
                if (!c) return;
                const priceEl = document.getElementById('lw_legend_price');
                const changeEl = document.getElementById('lw_legend_change');
                const oEl = document.getElementById('lw_ohlc_o');
                const hEl = document.getElementById('lw_ohlc_h');
                const lEl = document.getElementById('lw_ohlc_l');
                const cEl = document.getElementById('lw_ohlc_c');
                const vEl = document.getElementById('lw_ohlc_v');

                if (priceEl) priceEl.textContent = '$' + formatPrice(c.close);
                if (oEl) oEl.textContent = formatPrice(c.open);
                if (hEl) hEl.textContent = formatPrice(c.high);
                if (lEl) lEl.textContent = formatPrice(c.low);
                if (cEl) cEl.textContent = formatPrice(c.close);
                if (vEl && vol !== undefined && vol !== null) vEl.textContent = formatVolume(vol);

                if (changeEl && c.open > 0) {
                    const diff = c.close - c.open;
                    const pct = (diff / c.open) * 100;
                    const sign = diff >= 0 ? '+' : '';
                    changeEl.textContent = `${sign}${pct.toFixed(2)}%`;
                    changeEl.className = 'lw-legend-change mono ' + (diff >= 0 ? 'up' : 'down');
                }
            }

            // Dual-source Kline fetcher: Direct Binance Futures CDN + Local Proxy Fallback
            async function fetchCandles(symbol, interval, limit) {
                // 1. Direct Binance Futures API
                const binanceUrl = `https://fapi.binance.com/fapi/v1/klines?symbol=${encodeURIComponent(symbol)}&interval=${encodeURIComponent(interval)}&limit=${limit}`;
                try {
                    const resp = await fetch(binanceUrl, { mode: 'cors', cache: 'no-store' });
                    if (resp.ok) {
                        const raw = await resp.json();
                        if (Array.isArray(raw) && raw.length > 0) {
                            const candleData = [];
                            const volumeData = [];
                            raw.forEach(c => {
                                const time = Math.floor(c[0] / 1000);
                                const open = parseFloat(c[1]);
                                const high = parseFloat(c[2]);
                                const low = parseFloat(c[3]);
                                const close = parseFloat(c[4]);
                                const vol = parseFloat(c[5]) || 0;
                                candleData.push({ time, open, high, low, close });
                                volumeData.push({
                                    time,
                                    value: vol,
                                    color: close >= open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                                });
                            });
                            return { candleData, volumeData };
                        }
                    }
                } catch (err) {
                    console.warn('Direct Binance Futures kline request failed; using local proxy fallback:', err);
                }

                // 2. Local Proxy Fallback
                const proxyUrl = `api/get_chart_klines.php?symbol=${encodeURIComponent(symbol)}&interval=${encodeURIComponent(interval)}&limit=${limit}`;
                const pResp = await fetch(proxyUrl, { cache: 'no-store' });
                const pData = await pResp.json();
                if (pData && pData.candles && Array.isArray(pData.candles) && pData.candles.length > 0) {
                    const candleData = [];
                    const volumeData = [];
                    pData.candles.forEach(c => {
                        candleData.push({
                            time: c.time,
                            open: c.open,
                            high: c.high,
                            low: c.low,
                            close: c.close
                        });
                        volumeData.push({
                            time: c.time,
                            value: c.volume || 0,
                            color: c.close >= c.open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                        });
                    });
                    return { candleData, volumeData };
                }

                throw new Error('Unable to retrieve candlestick telemetry from live endpoints.');
            }

            // Mode A: Initialize TradingView Lightweight Charts Engine
            async function initLightweightChart() {
                const container = document.getElementById('lw_chart');
                const loadingEl = document.getElementById('lw_loading');
                if (!container || typeof LightweightCharts === 'undefined') return;

                const minMove = 1 / Math.pow(10, CONFIG.precision);

                lwChartInstance = LightweightCharts.createChart(container, {
                    layout: {
                        background: { type: 'solid', color: '#0B0E14' },
                        textColor: '#94A3B8',
                        fontSize: 11,
                        fontFamily: "'JetBrains Mono', 'Plus Jakarta Sans', monospace"
                    },
                    grid: {
                        vertLines: { color: 'rgba(255, 255, 255, 0.04)', style: 1 },
                        horzLines: { color: 'rgba(255, 255, 255, 0.04)', style: 1 }
                    },
                    crosshair: {
                        mode: LightweightCharts.CrosshairMode.Normal,
                        vertLine: {
                            color: 'rgba(56, 189, 248, 0.4)',
                            width: 1,
                            style: 2,
                            labelBackgroundColor: '#0B0E14'
                        },
                        horzLine: {
                            color: 'rgba(56, 189, 248, 0.4)',
                            width: 1,
                            style: 2,
                            labelBackgroundColor: '#0B0E14'
                        }
                    },
                    rightPriceScale: {
                        borderColor: 'rgba(255, 255, 255, 0.08)',
                        visible: true,
                        autoScale: true,
                        scaleMargins: {
                            top: 0.1,
                            bottom: 0.18
                        }
                    },
                    timeScale: {
                        borderColor: 'rgba(255, 255, 255, 0.08)',
                        timeVisible: true,
                        secondsVisible: false
                    },
                    watermark: {
                        visible: true,
                        fontSize: 44,
                        horzAlign: 'center',
                        vertAlign: 'center',
                        color: 'rgba(255, 255, 255, 0.025)',
                        text: `${CONFIG.symbol} ${CONFIG.binanceInterval.toUpperCase()}`
                    }
                });

                // Candlestick Series
                candleSeries = lwChartInstance.addCandlestickSeries({
                    upColor: '#10B981',
                    downColor: '#F43F5E',
                    borderVisible: false,
                    wickUpColor: '#10B981',
                    wickDownColor: '#F43F5E',
                    priceFormat: {
                        type: 'price',
                        precision: CONFIG.precision,
                        minMove: minMove
                    }
                });

                // Volume Overlay Series
                volumeSeries = lwChartInstance.addHistogramSeries({
                    priceFormat: { type: 'volume' },
                    priceScaleId: '', // overlay on same canvas
                    scaleMargins: {
                        top: 0.85,
                        bottom: 0
                    }
                });

                try {
                    const { candleData, volumeData } = await fetchCandles(CONFIG.symbol, CONFIG.binanceInterval, 150);

                    candleSeries.setData(candleData);
                    volumeSeries.setData(volumeData);

                    // =========================================================
                    // Programmatically Draw Exact SMC Trade Boundaries
                    // =========================================================

                    // 1. Stop Loss Line (Red #F43F5E - Solid)
                    if (CONFIG.sl > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.sl,
                            color: '#F43F5E',
                            lineWidth: 2,
                            lineStyle: 0, // Solid
                            axisLabelVisible: true,
                            title: '🛑 STOP LOSS (-1.0R)'
                        });
                    }

                    // 2. Take Profit 1 Line (Green #10B981 - Dashed)
                    if (CONFIG.tp1 > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.tp1,
                            color: '#10B981',
                            lineWidth: 2,
                            lineStyle: 2, // Dashed
                            axisLabelVisible: true,
                            title: '🎯 TARGET 1 (+2.0R)'
                        });
                    }

                    // 3. Take Profit 2 Line (Cyan #06B6D4 - Solid)
                    if (CONFIG.tp2 !== null && CONFIG.tp2 > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.tp2,
                            color: '#06B6D4',
                            lineWidth: 2,
                            lineStyle: 0, // Solid
                            axisLabelVisible: true,
                            title: '🎯 TARGET 2 (+3.0R)'
                        });
                    }

                    // 4. Entry Zone Boundaries (Sky Blue #38BDF8)
                    if (CONFIG.entryLow > 0 && CONFIG.entryHigh > 0) {
                        if (CONFIG.entryLow === CONFIG.entryHigh) {
                            candleSeries.createPriceLine({
                                price: CONFIG.entryLow,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 0, // Solid
                                axisLabelVisible: true,
                                title: '⚡ ENTRY'
                            });
                        } else {
                            candleSeries.createPriceLine({
                                price: CONFIG.entryHigh,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 2, // Dashed
                                axisLabelVisible: true,
                                title: '⚡ ENTRY HIGH'
                            });
                            candleSeries.createPriceLine({
                                price: CONFIG.entryLow,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 2, // Dashed
                                axisLabelVisible: true,
                                title: '⚡ ENTRY LOW'
                            });

                            // Mid-entry reference guide
                            const mid = (CONFIG.entryLow + CONFIG.entryHigh) / 2;
                            candleSeries.createPriceLine({
                                price: mid,
                                color: 'rgba(56, 189, 248, 0.65)',
                                lineWidth: 1,
                                lineStyle: 1, // Dotted
                                axisLabelVisible: true,
                                title: '⚡ ENTRY MID'
                            });
                        }
                    }

                    // 5. Position Direction Markers (🔼 LONG or 🔽 SHORT)
                    const markers = [];
                    let entryCandle = null;

                    // Locate bar that tapped entry zone
                    if (CONFIG.entryLow > 0) {
                        const eMin = Math.min(CONFIG.entryLow, CONFIG.entryHigh);
                        const eMax = Math.max(CONFIG.entryLow, CONFIG.entryHigh);
                        for (let i = candleData.length - 1; i >= 0; i--) {
                            const c = candleData[i];
                            if (c.low <= eMax && c.high >= eMin) {
                                entryCandle = c;
                                break;
                            }
                        }
                    }

                    if (!entryCandle && candleData.length > 0) {
                        const fallbackIdx = Math.max(0, candleData.length - 8);
                        entryCandle = candleData[fallbackIdx];
                    }

                    if (entryCandle) {
                        markers.push({
                            time: entryCandle.time,
                            position: CONFIG.direction === 'LONG' ? 'belowBar' : 'aboveBar',
                            color: CONFIG.direction === 'LONG' ? '#10B981' : '#F43F5E',
                            shape: CONFIG.direction === 'LONG' ? 'arrowUp' : 'arrowDown',
                            text: CONFIG.direction === 'LONG' ? '🔼 LONG ENTRY' : '🔽 SHORT ENTRY',
                            size: 2
                        });
                    }

                    // PnL outcome marker if trade completed
                    if (CONFIG.pnlR !== null && candleData.length > 0) {
                        const latest = candleData[candleData.length - 1];
                        if (CONFIG.pnlR > 0) {
                            markers.push({
                                time: latest.time,
                                position: 'aboveBar',
                                color: '#10B981',
                                shape: 'circle',
                                text: `🎯 WINNER (+${CONFIG.pnlR.toFixed(1)}R)`,
                                size: 2
                            });
                        } else if (CONFIG.pnlR < 0) {
                            markers.push({
                                time: latest.time,
                                position: 'belowBar',
                                color: '#F43F5E',
                                shape: 'circle',
                                text: `🛑 STOPPED OUT (${CONFIG.pnlR.toFixed(1)}R)`,
                                size: 2
                            });
                        }
                    }

                    if (markers.length > 0) {
                        markers.sort((a, b) => a.time - b.time);
                        candleSeries.setMarkers(markers);
                    }

                    // Fit chart into view
                    lwChartInstance.timeScale().fitContent();

                    // Initial Legend setup with latest candle
                    if (candleData.length > 0) {
                        latestCandleData = candleData[candleData.length - 1];
                        const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                        updateLegend(latestCandleData, lastVol);
                    }

                    // Crosshair Legend synchronization
                    lwChartInstance.subscribeCrosshairMove(param => {
                        if (!param || !param.time || !param.seriesData) {
                            const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                            updateLegend(latestCandleData, lastVol);
                            return;
                        }
                        const cData = param.seriesData.get(candleSeries);
                        const vData = param.seriesData.get(volumeSeries);
                        if (cData) {
                            updateLegend(cData, vData ? vData.value : null);
                        } else {
                            const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                            updateLegend(latestCandleData, lastVol);
                        }
                    });

                    // Hide loading indicator
                    if (loadingEl) {
                        loadingEl.style.opacity = '0';
                        setTimeout(() => { loadingEl.style.display = 'none'; }, 300);
                    }

                } catch (loadErr) {
                    console.error('Failed to initialize Mode A candlesticks:', loadErr);
                    const textEl = document.getElementById('lw_loading_text');
                    if (textEl) {
                        textEl.innerHTML = `<span style="color:#F43F5E;">⚠️ Telemetry Error:</span> ${loadErr.message}<br><button onclick="location.reload()" style="margin-top:8px;padding:4px 10px;background:#1e293b;border:1px solid #334155;color:#fff;border-radius:4px;cursor:pointer;">Retry</button>`;
                    }
                }

                // Handle Responsive Resizing
                const resizeHandler = () => {
                    if (lwChartInstance && container) {
                        lwChartInstance.resize(container.clientWidth, container.clientHeight);
                    }
                };
                window.addEventListener('resize', resizeHandler);

                if (window.ResizeObserver) {
                    const ro = new ResizeObserver(resizeHandler);
                    ro.observe(container);
                }
            }

            // Mode B: Initialize Standard TradingView Embed Widget
            function initTradingViewWidget() {
                if (tvWidgetInstance) return;
                if (typeof TradingView === 'undefined' || !TradingView.widget) return;
                tvWidgetInstance = new TradingView.widget({
                    "autosize": true,
                    "symbol": CONFIG.tvSymbol,
                    "interval": CONFIG.tvResolution || CONFIG.intervalNumeric,
                    "timezone": "Asia/Colombo",
                    "theme": "dark",
                    "style": "1", // 1 = Candlesticks
                    "locale": "en",
                    "toolbar_bg": "#0B0E14",
                    "enable_publishing": false,
                    "allow_symbol_change": true,
                    "hide_top_toolbar": false,
                    "hide_side_toolbar": false,
                    "hide_legend": false,
                    "save_image": true,
                    "withdateranges": true,
                    "details": true,
                    "hotlist": false,
                    "calendar": false,
                    "container_id": "tradingview_chart"
                });
            }

            // Global Dual-Mode Switcher Controller
            window.switchChartMode = function(mode) {
                const btnA = document.getElementById('btnModeA');
                const btnB = document.getElementById('btnModeB');
                const contA = document.getElementById('lightweight_chart_container');
                const contB = document.getElementById('tradingview_widget_container');

                currentMode = mode;

                if (mode === 'tradingview') {
                    if (btnA) btnA.classList.remove('active');
                    if (btnB) btnB.classList.add('active');
                    if (contA) contA.style.display = 'none';
                    if (contB) contB.style.display = 'block';

                    // Lazy load TV widget on first switch
                    initTradingViewWidget();
                } else {
                    if (btnB) btnB.classList.remove('active');
                    if (btnA) btnA.classList.add('active');
                    if (contB) contB.style.display = 'none';
                    if (contA) contA.style.display = 'block';

                    if (lwChartInstance && contA) {
                        lwChartInstance.resize(contA.clientWidth, contA.clientHeight);
                        lwChartInstance.timeScale().fitContent();
                    }
                }
            };

            // Real-time Candle Tick Polling (Every 4 seconds for Mode A)
            setInterval(async function() {
                if (currentMode !== 'lightweight' || !candleSeries) return;
                try {
                    const tickUrl = `https://fapi.binance.com/fapi/v1/klines?symbol=${encodeURIComponent(CONFIG.symbol)}&interval=${encodeURIComponent(CONFIG.binanceInterval)}&limit=2`;
                    const res = await fetch(tickUrl, { mode: 'cors', cache: 'no-store' });
                    if (res.ok) {
                        const raw = await res.json();
                        if (Array.isArray(raw) && raw.length > 0) {
                            const latest = raw[raw.length - 1];
                            const time = Math.floor(latest[0] / 1000);
                            const open = parseFloat(latest[1]);
                            const high = parseFloat(latest[2]);
                            const low = parseFloat(latest[3]);
                            const close = parseFloat(latest[4]);
                            const vol = parseFloat(latest[5]) || 0;

                            const cObj = { time, open, high, low, close };
                            candleSeries.update(cObj);
                            if (volumeSeries) {
                                volumeSeries.update({
                                    time,
                                    value: vol,
                                    color: close >= open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                                });
                            }
                            latestCandleData = cObj;
                            updateLegend(cObj, vol);
                        }
                    }
                } catch (e) {
                    // Ignore live tick polling jitter
                }
            }, 4000);

            // Default execution: Mode A (Lightweight Charts)
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initLightweightChart);
            } else {
                initLightweightChart();
            }

            // Expose globally for console inspection or external controls
            window.SMCChart = {
                config: CONFIG,
                getMode: () => currentMode,
                switchMode: window.switchChartMode,
                getChartInstance: () => lwChartInstance
            };
        })();
    </script>
</body>
</html>
