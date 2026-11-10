<?php
/**
 * Binance SMC Trading Bot - Futures Calculator & Leverage/Liquidation Engine
 * Institutional-grade P&L, ROE, Liquidation, and Risk/Position payoff calculator
 * for Binance USDT-M Perpetual Futures.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/engine/binance_api.php';

$activeSymbols = function_exists('getActiveTradingPairs') ? getActiveTradingPairs() : [
    'BTCUSDT', 'ETHUSDT', 'SOLUSDT',
    'PARTIUSDT', 'JELLYJELLYUSDT', 'NIGHTUSDT', 'HOMEUSDT',
    'TURBOUSDT', 'ANIMEUSDT', 'TAKEUSDT', 'ICNTUSDT',
    'PIPPINUSDT', 'CCUSDT', 'DASHUSDT', 'PUMPUSDT',
    'UAIUSDT', 'JASMYUSDT'
];

$pairMmrMap = function_exists('getPairMmrMap') ? getPairMmrMap() : [
    'BTCUSDT' => 0.40, 'ETHUSDT' => 0.50, 'SOLUSDT' => 0.50,
    'DASHUSDT' => 1.00, 'TURBOUSDT' => 1.00, 'JASMYUSDT' => 1.00,
];

// Fetch Live Futures Prices from local cache or DB fallback (Zero blocking cURL)
$livePrices = [];
foreach ($activeSymbols as $s) {
    $livePrices[$s] = 0.0;
}
$livePrices['BTCUSDT'] = 78000.0;
$livePrices['ETHUSDT'] = 2270.0;
$livePrices['SOLUSDT'] = 95.0;

$liveFeedCacheFile = __DIR__ . '/logs/live_feed_cache.json';
if (file_exists($liveFeedCacheFile)) {
    $cachedFeed = @json_decode((string)@file_get_contents($liveFeedCacheFile), true);
    if (is_array($cachedFeed) && isset($cachedFeed['tickers'])) {
        foreach (array_keys($livePrices) as $sym) {
            if (!empty($cachedFeed['tickers'][$sym]['price'])) {
                $livePrices[$sym] = (float) $cachedFeed['tickers'][$sym]['price'];
            }
        }
    }
}

try {
    $pdo = getDbConnection(true);
    $priceStmt = $pdo->query("
        SELECT symbol, entry_zone_high FROM `smc_signals` 
        WHERE id IN (SELECT MAX(id) FROM `smc_signals` GROUP BY symbol)
    ");
    while ($pRow = $priceStmt->fetch(PDO::FETCH_ASSOC)) {
        $pSym = $pRow['symbol'] ?? '';
        if (isset($livePrices[$pSym]) && (float)$livePrices[$pSym] <= 0 && !empty($pRow['entry_zone_high'])) {
            $livePrices[$pSym] = (float)$pRow['entry_zone_high'];
        }
    }
} catch (Throwable $e) {}

// Extract incoming pre-fill query parameters (e.g. from signals table click)
$paramSymbol = strtoupper(trim($_GET['symbol'] ?? 'BTCUSDT'));
if (!in_array($paramSymbol, $activeSymbols, true)) {
    $paramSymbol = 'BTCUSDT';
}

$paramSide = strtoupper(trim($_GET['side'] ?? 'LONG'));
if (!in_array($paramSide, ['LONG', 'SHORT'], true)) {
    $paramSide = 'LONG';
}
$paramEntry = isset($_GET['entry']) && (float)$_GET['entry'] > 0 ? (float)$_GET['entry'] : ($livePrices[$paramSymbol] ?? 100.0);
$paramExit = isset($_GET['exit']) && (float)$_GET['exit'] > 0 ? (float)$_GET['exit'] : null;
$paramSl = isset($_GET['sl']) && (float)$_GET['sl'] > 0 ? (float)$_GET['sl'] : null;
$paramLeverage = isset($_GET['leverage']) && (int)$_GET['leverage'] >= 1 ? (int)$_GET['leverage'] : 10;
$paramCost = isset($_GET['cost']) && (float)$_GET['cost'] > 0 ? (float)$_GET['cost'] : 100.0;
$paramMode = strtoupper(trim($_GET['mode'] ?? 'ISOLATED'));
if (!in_array($paramMode, ['ISOLATED', 'CROSS'], true)) {
    $paramMode = 'ISOLATED';
}

// Default MMR based on symbol map
$paramMmr = $pairMmrMap[$paramSymbol] ?? 1.00;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Binance Futures Calculator & Leverage Engine - SMC Bot</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, monospace, sans-serif;
            background-color: #0b0e14;
            color: #e6edf3;
            padding: 24px 20px;
        }
        .container { max-width: 1350px; margin: 0 auto; }

        /* Top Header */
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 20px;
            border-bottom: 1px solid #242c3d;
            margin-bottom: 22px;
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-title h1 {
            font-size: 22px;
            font-weight: 700;
            color: #f0b90b;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .header-title p {
            font-size: 13px;
            color: #8b949e;
            margin-top: 4px;
        }
        .header-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        /* Buttons */
        .btn {
            background: #f0b90b;
            color: #0b0e14;
            padding: 9px 16px;
            border-radius: 6px;
            border: none;
            font-weight: 700;
            font-size: 13px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn:hover { opacity: 0.9; }
        .btn-secondary { background: #1f2735; color: #e6edf3; border: 1px solid #2d384e; }
        .btn-secondary:hover { background: #283346; border-color: #38bdf8; }
        .btn-toggle-live {
            background: #1f2735;
            color: #8b949e;
            border: 1px solid #2d384e;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-toggle-live:hover {
            background: #283346;
            color: #f8fafc;
            border-color: #0ecb81;
        }
        .btn-toggle-live.tracking-active {
            background: rgba(14, 203, 129, 0.15) !important;
            border-color: #0ecb81 !important;
            color: #0ecb81 !important;
            box-shadow: 0 0 10px rgba(14, 203, 129, 0.3);
        }
        @keyframes flashGreen {
            0% { background-color: rgba(14, 203, 129, 0.45); }
            100% { background-color: transparent; }
        }
        @keyframes flashRed {
            0% { background-color: rgba(246, 70, 93, 0.45); }
            100% { background-color: transparent; }
        }
        .flash-green { animation: flashGreen 0.9s ease-out; }
        .flash-red { animation: flashRed 0.9s ease-out; }
        .btn-active-tab { background: #f0b90b !important; color: #0b0e14 !important; }

        /* Live Prices Ticker Bar */
        .live-ticker-bar {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 8px;
            padding: 12px 18px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .ticker-pill-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }
        .ticker-pill {
            background: rgba(14, 203, 129, 0.08);
            border: 1px solid rgba(14, 203, 129, 0.3);
            color: #0ecb81;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .ticker-pill:hover {
            background: rgba(14, 203, 129, 0.2);
            border-color: #0ecb81;
            transform: translateY(-1px);
        }

        /* Calculator Dual-Panel Grid */
        .calc-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            margin-bottom: 24px;
        }
        @media (max-width: 960px) {
            .calc-grid { grid-template-columns: 1fr; }
        }

        /* Cards */
        .calc-card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 10px;
            padding: 22px;
        }
        .card-header-title {
            font-size: 15px;
            font-weight: 700;
            color: #f8fafc;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #242c3d;
        }

        /* Input Controls Styles */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 16px;
        }
        @media (max-width: 580px) {
            .form-row { grid-template-columns: 1fr; }
        }
        .form-group {
            margin-bottom: 16px;
        }
        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #8b949e;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .input-wrapper input, .form-group select {
            width: 100%;
            background: #0e131d;
            border: 1px solid #2d384e;
            color: #f8fafc;
            padding: 10px 14px;
            border-radius: 6px;
            font-family: monospace;
            font-size: 14px;
            font-weight: 600;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .input-wrapper input:focus, .form-group select:focus {
            outline: none;
            border-color: #f0b90b;
            box-shadow: 0 0 8px rgba(240, 185, 11, 0.25);
        }
        .input-unit {
            position: absolute;
            right: 12px;
            font-size: 11px;
            font-weight: 700;
            color: #8b949e;
            pointer-events: none;
        }

        /* Segmented Pills (Direction & Margin Mode) */
        .segmented-control {
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #0e131d;
            border: 1px solid #2d384e;
            border-radius: 6px;
            padding: 4px;
            gap: 4px;
            margin-bottom: 16px;
        }
        .segmented-btn {
            background: transparent;
            border: none;
            color: #8b949e;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .segmented-btn.active-long {
            background: rgba(14, 203, 129, 0.2);
            color: #0ecb81;
            border: 1px solid #0ecb81;
            box-shadow: 0 0 10px rgba(14, 203, 129, 0.2);
        }
        .segmented-btn.active-short {
            background: rgba(246, 70, 93, 0.2);
            color: #f6465d;
            border: 1px solid #f6465d;
            box-shadow: 0 0 10px rgba(246, 70, 93, 0.2);
        }
        .segmented-btn.active-mode {
            background: #1f2735;
            color: #f0b90b;
            border: 1px solid #f0b90b;
        }

        /* Quick Offset Chips */
        .chip-group {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 6px;
        }
        .chip-btn {
            background: #1f2735;
            border: 1px solid #2d384e;
            color: #8b949e;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
        }
        .chip-btn:hover {
            background: #283346;
            color: #f8fafc;
            border-color: #38bdf8;
        }

        /* Leverage Slider */
        .leverage-slider-box {
            background: #0e131d;
            border: 1px solid #2d384e;
            border-radius: 6px;
            padding: 12px 14px;
            margin-bottom: 16px;
        }
        .slider-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .slider-header span {
            font-size: 12px;
            font-weight: 600;
            color: #8b949e;
            text-transform: uppercase;
        }
        .slider-val-badge {
            background: #f0b90b;
            color: #0b0e14;
            font-weight: 800;
            font-size: 14px;
            padding: 3px 10px;
            border-radius: 4px;
            font-family: monospace;
        }
        input[type=range] {
            width: 100%;
            height: 6px;
            border-radius: 3px;
            background: #242c3d;
            outline: none;
            -webkit-appearance: none;
        }
        input[type=range]::-webkit-slider-thumb {
            -webkit-appearance: none;
            appearance: none;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #f0b90b;
            cursor: pointer;
            box-shadow: 0 0 10px rgba(240, 185, 11, 0.6);
        }

        /* Hero Results Cards (Right Panel) */
        .hero-metric-card {
            border-radius: 8px;
            padding: 18px 20px;
            margin-bottom: 16px;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .card-liq {
            background: linear-gradient(135deg, rgba(246, 70, 93, 0.12) 0%, rgba(15, 23, 42, 0.8) 100%);
            border: 1px solid rgba(246, 70, 93, 0.4);
            box-shadow: 0 0 18px rgba(246, 70, 93, 0.15);
        }
        .card-pnl {
            background: linear-gradient(135deg, rgba(14, 203, 129, 0.12) 0%, rgba(15, 23, 42, 0.8) 100%);
            border: 1px solid rgba(14, 203, 129, 0.4);
            box-shadow: 0 0 18px rgba(14, 203, 129, 0.15);
        }
        .hero-metric-label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #8b949e;
        }
        .hero-metric-val {
            font-size: 28px;
            font-weight: 800;
            font-family: monospace;
            margin-top: 4px;
        }
        .distance-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            border: 1px solid transparent;
        }
        .distance-safe {
            background: rgba(14, 203, 129, 0.15);
            color: #0ecb81;
            border-color: #0ecb81;
        }
        .distance-warn {
            background: rgba(240, 185, 11, 0.15);
            color: #f0b90b;
            border-color: #f0b90b;
        }
        .distance-danger {
            background: rgba(246, 70, 93, 0.18);
            color: #f6465d;
            border-color: #f6465d;
            animation: pulseGlow 1.8s infinite;
        }
        @keyframes pulseGlow {
            0%, 100% { box-shadow: 0 0 8px rgba(246, 70, 93, 0.3); }
            50% { box-shadow: 0 0 18px rgba(246, 70, 93, 0.7); }
        }

        /* Results Breakdown Table */
        .breakdown-table {
            width: 100%;
            border-collapse: collapse;
            font-family: monospace;
            font-size: 13px;
        }
        .breakdown-table tr {
            border-bottom: 1px solid #1f2735;
        }
        .breakdown-table tr:last-child {
            border-bottom: none;
        }
        .breakdown-table td {
            padding: 11px 8px;
        }
        .breakdown-label {
            color: #8b949e;
            font-weight: 500;
        }
        .breakdown-val {
            text-align: right;
            font-weight: 700;
            color: #f8fafc;
        }

        /* Formula Cheat Sheet Accordion */
        .formula-accordion {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 8px;
            margin-top: 20px;
            overflow: hidden;
        }
        .formula-accordion summary {
            padding: 14px 18px;
            font-size: 13px;
            font-weight: 700;
            color: #38bdf8;
            cursor: pointer;
            user-select: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .formula-body {
            padding: 16px 18px;
            border-top: 1px solid #242c3d;
            font-size: 12px;
            line-height: 1.6;
            color: #8b949e;
        }
        .formula-body code {
            background: #0e131d;
            padding: 2px 6px;
            border-radius: 4px;
            color: #f0b90b;
            font-family: monospace;
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Top Navigation Header -->
    <div class="header">
        <div class="header-title">
            <h1>
                <span>&#x1F9EE; Binance Futures Calculator & Leverage Engine</span>
                <span style="font-size: 11px; background: rgba(240,185,11,0.15); border: 1px solid #f0b90b; color: #f0b90b; padding: 2px 8px; border-radius: 4px;">
                    USDT-M Perpetual Math
                </span>
            </h1>
            <p>Institutional-grade liquidation modeling, P&L payoff, ROE, and dynamic risk/position sizing.</p>
        </div>
        <div class="header-actions">
            <a href="index.php" class="btn btn-secondary">&larr; Live Dashboard</a>
            <a href="test_ai.php" class="btn btn-secondary">&#x1F916; AI Intelligence</a>
            <span style="font-size: 12px; color: #8b949e; margin-left: 6px;" id="colomboClock">
                <?php echo date('Y-m-d H:i:s'); ?>
            </span>
        </div>
    </div>

    <!-- Live Futures Prices Ticker Bar -->
    <div class="live-ticker-bar">
        <div style="font-size: 12px; font-weight: 700; color: #8b949e; display: flex; align-items: center; gap: 6px;">
            <span>⚡ LIVE FUTURES PRICES:</span>
        </div>
        <div class="ticker-pill-group" style="display: flex; gap: 8px; flex-wrap: wrap; overflow-x: auto; padding-bottom: 4px;">
            <?php 
            $quickSymbols = ['BTCUSDT', 'ETHUSDT', 'SOLUSDT', 'TURBOUSDT', 'DASHUSDT', 'JASMYUSDT', 'PUMPUSDT', 'PIPPINUSDT', 'PARTIUSDT', 'HOMEUSDT'];
            foreach ($quickSymbols as $qSym):
                $qPrice = $livePrices[$qSym] ?? 0.0;
                $qMmr = $pairMmrMap[$qSym] ?? 1.00;
                $shortName = str_replace('USDT', '', $qSym);
                $pillId = 'ticker-' . strtolower($shortName);
            ?>
                <button type="button" class="ticker-pill" onclick="autoFillSymbol('<?php echo $qSym; ?>', <?php echo $qPrice; ?>, <?php echo $qMmr; ?>)" title="Quick-fill <?php echo $qSym; ?>">
                    <span>⚡ <?php echo $shortName; ?>:</span> 
                    <b id="<?php echo $pillId; ?>">$<?php echo function_exists('formatCryptoPrice') ? formatCryptoPrice($qPrice) : number_format($qPrice, 2); ?></b>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Dual-Panel Calculator Grid -->
    <div class="calc-grid">
        <!-- LEFT PANEL: INPUT CONTROLS -->
        <div class="calc-card">
            <div class="card-header-title">
                <span>⚙️ Trade Parameters & Leverage</span>
                <span id="active-symbol-badge" style="font-size: 11px; color: #38bdf8;"><?php echo htmlspecialchars($paramSymbol); ?> Perpetual</span>
            </div>

            <!-- 0. Symbol Selection Dropdown -->
            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <label style="margin-bottom: 0;">Contract Symbol (17 Pairs)</label>
                    <span style="font-size: 11px; color: #8b949e;">MMR: <b id="symbol-mmr-badge" style="color: #f0b90b;"><?php echo number_format($paramMmr, 2); ?>%</b></span>
                </div>
                <select id="calc-symbol" onchange="onSymbolSelectChange(this.value)" style="width: 100%; background: #0e131d; border: 1px solid #242c3d; color: #f8fafc; padding: 10px 14px; border-radius: 6px; font-weight: 600; font-size: 13px; cursor: pointer; outline: none;">
                    <?php foreach ($activeSymbols as $s): 
                        $sPrice = $livePrices[$s] ?? 0.0;
                        $sMmr = $pairMmrMap[$s] ?? 1.00;
                        $short = str_replace('USDT', '', $s);
                    ?>
                        <option value="<?php echo $s; ?>" data-price="<?php echo $sPrice; ?>" data-mmr="<?php echo $sMmr; ?>" <?php echo $paramSymbol === $s ? 'selected' : ''; ?>>
                            <?php echo $s; ?> (<?php echo $short; ?>) &bull; MMR: <?php echo number_format($sMmr, 2); ?>%
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 1. Position Direction (LONG / SHORT) -->
            <div class="form-group">
                <label>Position Direction</label>
                <div class="segmented-control">
                    <button type="button" id="btn-dir-long" class="segmented-btn <?php echo $paramSide === 'LONG' ? 'active-long' : ''; ?>" onclick="setDirection('LONG')">
                        🟢 LONG / BUY
                    </button>
                    <button type="button" id="btn-dir-short" class="segmented-btn <?php echo $paramSide === 'SHORT' ? 'active-short' : ''; ?>" onclick="setDirection('SHORT')">
                        🔴 SHORT / SELL
                    </button>
                </div>
            </div>

            <!-- 2. Contract Type & Margin Mode Row -->
            <div class="form-row">
                <div class="form-group">
                    <label>Contract Type</label>
                    <select id="contract-type" onchange="calculate()">
                        <option value="USDT" selected>USDS-M Futures (USDT)</option>
                        <option value="COIN">COIN-M Futures (Inverse)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Margin Mode</label>
                    <div class="segmented-control" style="margin-bottom: 0;">
                        <button type="button" id="btn-mode-isolated" class="segmented-btn <?php echo $paramMode === 'ISOLATED' ? 'active-mode' : ''; ?>" onclick="setMarginMode('ISOLATED')">
                            Isolated
                        </button>
                        <button type="button" id="btn-mode-cross" class="segmented-btn <?php echo $paramMode === 'CROSS' ? 'active-mode' : ''; ?>" onclick="setMarginMode('CROSS')">
                            Cross
                        </button>
                    </div>
                </div>
            </div>

            <!-- Dynamic Wallet Balance (Only visible when Cross is active) -->
            <div class="form-group" id="wallet-balance-group" style="display: <?php echo $paramMode === 'CROSS' ? 'block' : 'none'; ?>;">
                <label>Wallet Balance (USDT) <span style="font-size: 10px; color: #f0b90b;">*Used for Cross Liquidation</span></label>
                <div class="input-wrapper">
                    <input type="number" step="any" id="wallet-balance" value="1000.00" oninput="calculate()">
                    <span class="input-unit">USDT</span>
                </div>
            </div>

            <!-- 3. Initial Margin / Cost (USDT) -->
            <div class="form-group">
                <label>Initial Margin / Cost (USDT)</label>
                <div class="input-wrapper">
                    <input type="number" step="any" id="trade-cost" value="<?php echo number_format($paramCost, 2, '.', ''); ?>" oninput="calculate()">
                    <span class="input-unit">USDT</span>
                </div>
                <div class="chip-group">
                    <button type="button" class="chip-btn" onclick="setCost(50)">$50</button>
                    <button type="button" class="chip-btn" onclick="setCost(100)">$100</button>
                    <button type="button" class="chip-btn" onclick="setCost(250)">$250</button>
                    <button type="button" class="chip-btn" onclick="setCost(500)">$500</button>
                    <button type="button" class="chip-btn" onclick="setCost(1000)">$1,000</button>
                </div>
            </div>

            <!-- 4. Leverage Slider & Quick Presets -->
            <div class="leverage-slider-box">
                <div class="slider-header">
                    <span>Leverage Multiplier</span>
                    <span class="slider-val-badge" id="leverage-display"><?php echo $paramLeverage; ?>x</span>
                </div>
                <input type="range" id="leverage-slider" min="1" max="125" value="<?php echo $paramLeverage; ?>" oninput="syncLeverage(this.value)">
                <div class="chip-group" style="margin-top: 10px;">
                    <button type="button" class="chip-btn" onclick="setLeverage(1)">1x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(5)">5x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(10)">10x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(20)">20x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(50)">50x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(75)">75x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(100)">100x</button>
                    <button type="button" class="chip-btn" onclick="setLeverage(125)">125x</button>
                </div>
            </div>

            <!-- 5. Entry Price & Exit Price -->
            <div class="form-row">
                <div class="form-group">
                    <label>Entry Price ($)</label>
                    <div class="input-wrapper">
                        <input type="number" step="any" id="entry-price" value="<?php echo function_exists('formatCryptoPrice') ? formatCryptoPrice($paramEntry) : number_format($paramEntry, 2, '.', ''); ?>" oninput="calculate()">
                        <span class="input-unit">USD</span>
                    </div>
                </div>
                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label style="margin-bottom: 0;">Exit / Target Price ($)</label>
                        <button type="button" id="btn-track-live" class="btn-toggle-live" onclick="toggleLiveTracking()" title="Bind Exit Price dynamically to live streaming Binance price">
                            <span class="pulse-dot idle" id="track-dot" style="width:6px;height:6px;"></span>
                            <span>Live Market:</span> <b id="track-status">OFF</b>
                        </button>
                    </div>
                    <div class="input-wrapper">
                        <input type="number" step="any" id="exit-price" value="<?php echo $paramExit ? (function_exists('formatCryptoPrice') ? formatCryptoPrice($paramExit) : number_format($paramExit, 2, '.', '')) : ''; ?>" placeholder="Target Close Price" oninput="onExitPriceManualInput()">
                        <span class="input-unit">USD</span>
                    </div>
                    <div class="chip-group">
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(1)">+1%</button>
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(2)">+2%</button>
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(5)">+5%</button>
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(10)">+10%</button>
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(-2)">-2%</button>
                        <button type="button" class="chip-btn" onclick="offsetExitPrice(-5)">-5%</button>
                    </div>
                </div>
            </div>

            <!-- 6. Stop Loss Price & Maintenance Margin Rate (MMR) -->
            <div class="form-row">
                <div class="form-group">
                    <label>Stop Loss Price ($) <span style="font-size: 10px; color: #8b949e;">(Optional)</span></label>
                    <div class="input-wrapper">
                        <input type="number" step="any" id="stop-loss-price" value="<?php echo $paramSl ? (function_exists('formatCryptoPrice') ? formatCryptoPrice($paramSl) : number_format($paramSl, 2, '.', '')) : ''; ?>" placeholder="Stop Loss" oninput="calculate()">
                        <span class="input-unit">USD</span>
                    </div>
                </div>
                <div class="form-group">
                    <label>Maintenance Margin (MMR %)</label>
                    <select id="mmr-select" onchange="onMmrSelectChange()">
                        <option value="0.40" <?php echo $paramMmr == 0.40 ? 'selected' : ''; ?>>0.40% (BTC Tier 1)</option>
                        <option value="0.50" <?php echo $paramMmr == 0.50 ? 'selected' : ''; ?>>0.50% (ETH/SOL Tier 1)</option>
                        <option value="1.00">1.00% (Altcoins Tier 1)</option>
                        <option value="2.50">2.50% (High Volatility Tier)</option>
                        <option value="custom">Custom Rate</option>
                    </select>
                    <div class="input-wrapper" id="custom-mmr-wrapper" style="display: none; margin-top: 6px;">
                        <input type="number" step="0.01" id="custom-mmr-input" value="0.40" oninput="calculate()">
                        <span class="input-unit">%</span>
                    </div>
                </div>
            </div>

            <button type="button" class="btn w-100" style="padding: 12px; font-size: 14px;" onclick="calculate()">
                ⚡ Recalculate Position & Liquidation
            </button>
        </div>

        <!-- RIGHT PANEL: REAL-TIME RESULTS & PAYOFF -->
        <div class="calc-card">
            <div class="card-header-title">
                <span>📊 Payoff & Liquidation Analysis</span>
                <span style="font-size: 11px; background: rgba(56,189,248,0.15); border: 1px solid #38bdf8; color: #38bdf8; padding: 2px 8px; border-radius: 4px;">
                    Real-Time Output
                </span>
            </div>

            <!-- Liquidation Price Hero Card -->
            <div class="hero-metric-card card-liq">
                <div>
                    <div class="hero-metric-label">Estimated Liquidation Price</div>
                    <div class="hero-metric-val" id="liq-price-display" style="color: #f6465d;">$0.00</div>
                </div>
                <div>
                    <span class="distance-pill distance-danger" id="liq-distance-badge">-0.00% away</span>
                </div>
            </div>

            <!-- Realized P&L & ROE Hero Card -->
            <div class="hero-metric-card card-pnl" id="pnl-hero-card">
                <div>
                    <div class="hero-metric-label">Expected Net Profit / Loss</div>
                    <div class="hero-metric-val" id="pnl-amount-display" style="color: #0ecb81;">+$0.00</div>
                </div>
                <div style="text-align: right;">
                    <div class="hero-metric-label">Return on Equity</div>
                    <div class="hero-metric-val" id="roe-amount-display" style="font-size: 22px; color: #0ecb81;">+0.00%</div>
                </div>
            </div>

            <!-- Detailed Breakdown Table -->
            <table class="breakdown-table">
                <tbody>
                    <tr>
                        <td class="breakdown-label">Position Direction:</td>
                        <td class="breakdown-val" id="res-direction">
                            <span class="badge badge-long">LONG</span>
                        </td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Initial Margin (Cost):</td>
                        <td class="breakdown-val" id="res-cost">$100.00 USDT</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Total Notional Exposure:</td>
                        <td class="breakdown-val" id="res-notional">$1,000.00 USDT</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Contract Quantity:</td>
                        <td class="breakdown-val" id="res-quantity">0.0128 Coins</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Effective Leverage:</td>
                        <td class="breakdown-val" id="res-leverage">10x</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Gross Realized P&L:</td>
                        <td class="breakdown-val" id="res-gross-pnl" style="color: #0ecb81;">+$0.00</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Est. Trading Fees (0.05% Taker):</td>
                        <td class="breakdown-val" id="res-fees" style="color: #8b949e;">-$0.00</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Net Realized P&L (after fees):</td>
                        <td class="breakdown-val" id="res-net-pnl" style="color: #0ecb81;">+$0.00</td>
                    </tr>
                    <tr>
                        <td class="breakdown-label">Net ROE %:</td>
                        <td class="breakdown-val" id="res-net-roe" style="color: #0ecb81;">+0.00%</td>
                    </tr>
                    <tr id="rr-row" style="display: none;">
                        <td class="breakdown-label">Risk-to-Reward Ratio (R:R):</td>
                        <td class="breakdown-val" id="res-rr" style="color: #38bdf8;">0.00 : 1</td>
                    </tr>
                    <tr id="max-risk-row" style="display: none;">
                        <td class="breakdown-label">Max Risk if Stop Loss Hit:</td>
                        <td class="breakdown-val" id="res-max-risk" style="color: #f6465d;">-$0.00</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Institutional Formula Reference Accordion -->
    <details class="formula-accordion">
        <summary>
            <span>📖 Binance USDT-M Futures Mathematical Formulas (Institutional Reference)</span>
            <span style="font-size: 12px; color: #8b949e;">Click to Expand</span>
        </summary>
        <div class="formula-body">
            <p>This engine computes exact Binance USDT-M Perpetual Futures contract mathematics:</p>
            <ul style="margin-top: 8px; margin-left: 20px;">
                <li><b>Notional Value:</b> <code>Notional = Cost * Leverage</code></li>
                <li><b>Contract Quantity:</b> <code>Quantity = Notional / Entry_Price</code></li>
                <li><b>Realized PNL (Long):</b> <code>(Exit_Price - Entry_Price) * Quantity</code></li>
                <li><b>Realized PNL (Short):</b> <code>(Entry_Price - Exit_Price) * Quantity</code></li>
                <li><b>Return on Equity (ROE):</b> <code>(PNL / Cost) * 100</code></li>
                <li><b>Isolated Long Liquidation:</b> <code>Entry_Price * (1 - (1 / Leverage) + (MMR / 100)) - (Maintenance_Amount / Quantity)</code></li>
                <li><b>Isolated Short Liquidation:</b> <code>Entry_Price * (1 + (1 / Leverage) - (MMR / 100)) + (Maintenance_Amount / Quantity)</code></li>
                <li><b>Cross Long Liquidation:</b> <code>(Entry_Price * Quantity - Wallet_Balance + Maintenance_Amount) / (Quantity * (1 - (MMR / 100)))</code></li>
                <li><b>Cross Short Liquidation:</b> <code>(Entry_Price * Quantity + Wallet_Balance - Maintenance_Amount) / (Quantity * (1 + (MMR / 100)))</code></li>
                <li><b>Trading Fees (0.05% Taker):</b> <code>(Entry_Notional + Exit_Notional) * 0.0005</code></li>
            </ul>
        </div>
    </details>
</div>

<script>
// State Configuration
let currentDirection = "<?php echo $paramSide; ?>";
let currentMarginMode = "<?php echo $paramMode; ?>";
let currentSymbol = "<?php echo $paramSymbol; ?>";

function setDirection(dir) {
    currentDirection = dir;
    const btnLong = document.getElementById('btn-dir-long');
    const btnShort = document.getElementById('btn-dir-short');
    if (dir === 'LONG') {
        btnLong.className = 'segmented-btn active-long';
        btnShort.className = 'segmented-btn';
    } else {
        btnLong.className = 'segmented-btn';
        btnShort.className = 'segmented-btn active-short';
    }
    calculate();
}

function setMarginMode(mode) {
    currentMarginMode = mode;
    const btnIso = document.getElementById('btn-mode-isolated');
    const btnCross = document.getElementById('btn-mode-cross');
    const walletGroup = document.getElementById('wallet-balance-group');
    if (mode === 'ISOLATED') {
        btnIso.className = 'segmented-btn active-mode';
        btnCross.className = 'segmented-btn';
        walletGroup.style.display = 'none';
    } else {
        btnCross.className = 'segmented-btn active-mode';
        btnIso.className = 'segmented-btn';
        walletGroup.style.display = 'block';
    }
    calculate();
}

function setCost(val) {
    document.getElementById('trade-cost').value = val;
    calculate();
}

function syncLeverage(val) {
    document.getElementById('leverage-display').textContent = val + 'x';
    calculate();
}

function setLeverage(val) {
    document.getElementById('leverage-slider').value = val;
    syncLeverage(val);
}

// Helper: Decimal precision formatter for crypto prices
function formatCryptoPrice(price) {
    if (price === null || price === undefined || isNaN(price) || price === '') return '0.00';
    const num = parseFloat(price);
    const abs = Math.abs(num);
    if (abs === 0) return '0.00';
    if (abs < 0.0001) return num.toFixed(7);
    if (abs < 0.01) return num.toFixed(6);
    if (abs < 1.0) return num.toFixed(4);
    return num.toFixed(2);
}

function formatCryptoPriceDisplay(price) {
    if (price === null || price === undefined || isNaN(price) || price === '') return '$0.00';
    const num = parseFloat(price);
    const abs = Math.abs(num);
    if (abs === 0) return '$0.00';
    if (abs < 0.0001) return '$' + num.toFixed(7);
    if (abs < 0.01) return '$' + num.toFixed(6);
    if (abs < 1.0) return '$' + num.toFixed(4);
    return '$' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function autoFillSymbol(sym, price, mmr) {
    currentSymbol = sym;
    const streamPrice = (livePrices[sym] && livePrices[sym] > 0) ? livePrices[sym] : price;

    const symSelect = document.getElementById('calc-symbol');
    if (symSelect) symSelect.value = sym;

    const badge = document.getElementById('active-symbol-badge');
    if (badge) badge.textContent = sym + ' Perpetual';

    const targetMmr = mmr !== undefined ? mmr : (pairMmrMap[sym] || 1.00);
    const mmrBadge = document.getElementById('symbol-mmr-badge');
    if (mmrBadge) mmrBadge.textContent = targetMmr.toFixed(2) + '%';

    document.getElementById('entry-price').value = formatCryptoPrice(streamPrice);
    
    // Auto set appropriate default exit price (+2% for long, -2% for short)
    const offset = (currentDirection === 'LONG') ? 1.02 : 0.98;
    document.getElementById('exit-price').value = formatCryptoPrice(streamPrice * offset);

    const mmrSelect = document.getElementById('mmr-select');
    if (mmrSelect) {
        let optionFound = false;
        for (let i = 0; i < mmrSelect.options.length; i++) {
            if (parseFloat(mmrSelect.options[i].value) === parseFloat(targetMmr)) {
                mmrSelect.selectedIndex = i;
                optionFound = true;
                break;
            }
        }
        if (!optionFound) {
            mmrSelect.value = 'custom';
            const customInput = document.getElementById('custom-mmr-input');
            if (customInput) customInput.value = targetMmr.toFixed(2);
        }
        onMmrSelectChange();
    }

    if (isTrackingLive) {
        updateTrackingUI();
        applyLivePriceToExit();
    } else {
        calculate();
    }
}

function onSymbolSelectChange(sym) {
    const sel = document.getElementById('calc-symbol');
    const opt = sel.options[sel.selectedIndex];
    const price = parseFloat(opt.getAttribute('data-price')) || livePrices[sym] || 0;
    const mmr = parseFloat(opt.getAttribute('data-mmr')) || pairMmrMap[sym] || 1.00;
    autoFillSymbol(sym, price, mmr);
}

function offsetExitPrice(pct) {
    const entry = parseFloat(document.getElementById('entry-price').value) || 0;
    if (entry <= 0) return;
    const multiplier = 1 + (pct / 100);
    document.getElementById('exit-price').value = formatCryptoPrice(entry * multiplier);
    calculate();
}

function onMmrSelectChange() {
    const sel = document.getElementById('mmr-select');
    const customWrapper = document.getElementById('custom-mmr-wrapper');
    if (sel.value === 'custom') {
        customWrapper.style.display = 'block';
    } else {
        customWrapper.style.display = 'none';
    }
    calculate();
}

function getMmr() {
    const sel = document.getElementById('mmr-select');
    if (sel.value === 'custom') {
        return parseFloat(document.getElementById('custom-mmr-input').value) || 0.40;
    }
    return parseFloat(sel.value) || 0.40;
}

// Institutional Mathematical Calculation Engine
function calculate() {
    const cost = parseFloat(document.getElementById('trade-cost').value) || 0;
    const leverage = parseInt(document.getElementById('leverage-slider').value, 10) || 1;
    const entryPrice = parseFloat(document.getElementById('entry-price').value) || 0;
    let exitPrice = parseFloat(document.getElementById('exit-price').value) || 0;
    const stopLoss = parseFloat(document.getElementById('stop-loss-price').value) || 0;
    const walletBalance = parseFloat(document.getElementById('wallet-balance').value) || 0;
    const mmr = getMmr(); // in %
    const maintenanceAmount = 0.0;

    if (cost <= 0 || entryPrice <= 0 || leverage <= 0) {
        return;
    }

    // Default exit price to entry if not entered
    if (exitPrice <= 0) {
        exitPrice = entryPrice;
    }

    // 1. Notional Position Value
    const notional = cost * leverage;

    // 2. Contract Quantity (Coins)
    const quantity = notional / entryPrice;

    // 3. Realized PNL & ROE
    let pnl = 0;
    if (currentDirection === 'LONG') {
        pnl = (exitPrice - entryPrice) * quantity;
    } else {
        pnl = (entryPrice - exitPrice) * quantity;
    }
    const roe = (pnl / cost) * 100;

    // 4. Trading Fees (0.05% Taker on entry + exit)
    const entryNotional = entryPrice * quantity;
    const exitNotional = exitPrice * quantity;
    const fees = (entryNotional + exitNotional) * 0.0005;
    const netPnl = pnl - fees;
    const netRoe = (netPnl / cost) * 100;

    // 5. Liquidation Price Calculation
    let liqPrice = 0;
    const mmrFraction = mmr / 100;

    if (currentMarginMode === 'ISOLATED') {
        if (currentDirection === 'LONG') {
            liqPrice = entryPrice * (1 - (1 / leverage) + mmrFraction) - (maintenanceAmount / quantity);
        } else {
            liqPrice = entryPrice * (1 + (1 / leverage) - mmrFraction) + (maintenanceAmount / quantity);
        }
    } else {
        // Cross Margin
        if (currentDirection === 'LONG') {
            liqPrice = (entryPrice * quantity - walletBalance + maintenanceAmount) / (quantity * (1 - mmrFraction));
        } else {
            liqPrice = (entryPrice * quantity + walletBalance - maintenanceAmount) / (quantity * (1 + mmrFraction));
        }
    }

    // Guard against negative liquidation price (e.g. at 1x leverage or deep cross margin)
    if (liqPrice < 0) {
        liqPrice = 0;
    }

    // 6. Distance to Liquidation (%)
    let distancePct = 0;
    if (entryPrice > 0 && liqPrice > 0) {
        if (currentDirection === 'LONG') {
            distancePct = ((entryPrice - liqPrice) / entryPrice) * 100;
        } else {
            distancePct = ((liqPrice - entryPrice) / entryPrice) * 100;
        }
    }

    // 7. Update DOM Outputs
    // Liquidation Price Display
    const liqDisplay = document.getElementById('liq-price-display');
    const liqBadge = document.getElementById('liq-distance-badge');

    if (liqPrice <= 0) {
        liqDisplay.textContent = 'None ($0.00)';
        liqBadge.textContent = '🛡️ Zero Liquidation Risk';
        liqBadge.className = 'distance-pill distance-safe';
    } else {
        liqDisplay.textContent = formatCryptoPriceDisplay(liqPrice);
        const distFormatted = distancePct.toFixed(2) + '% away';

        if (distancePct > 15.0) {
            liqBadge.textContent = '🟢 ' + distFormatted;
            liqBadge.className = 'distance-pill distance-safe';
        } else if (distancePct >= 5.0) {
            liqBadge.textContent = '🟡 ' + distFormatted;
            liqBadge.className = 'distance-pill distance-warn';
        } else {
            liqBadge.textContent = '🔴 High Risk: ' + distFormatted;
            liqBadge.className = 'distance-pill distance-danger';
        }
    }

    // P&L and ROE Displays
    const pnlDisplay = document.getElementById('pnl-amount-display');
    const roeDisplay = document.getElementById('roe-amount-display');
    const pnlHeroCard = document.getElementById('pnl-hero-card');

    const sign = netPnl >= 0 ? '+' : '';
    const pnlFmt = sign + '$' + netPnl.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const roeFmt = sign + netRoe.toFixed(2) + '%';

    pnlDisplay.textContent = pnlFmt;
    roeDisplay.textContent = roeFmt;

    if (netPnl >= 0) {
        pnlDisplay.style.color = '#0ecb81';
        roeDisplay.style.color = '#0ecb81';
        pnlHeroCard.className = 'hero-metric-card card-pnl';
    } else {
        pnlDisplay.style.color = '#f6465d';
        roeDisplay.style.color = '#f6465d';
        pnlHeroCard.className = 'hero-metric-card card-liq';
    }

    // Breakdown Table Elements
    const resDir = document.getElementById('res-direction');
    resDir.innerHTML = currentDirection === 'LONG'
        ? '<span class="badge badge-long">LONG 🟢</span>'
        : '<span class="badge badge-short">SHORT 🔴</span>';

    document.getElementById('res-cost').textContent = '$' + cost.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' USDT';
    document.getElementById('res-notional').textContent = '$' + notional.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' USDT';
    const resQty = quantity >= 1000 ? Math.round(quantity).toLocaleString('en-US') : (quantity >= 1 ? quantity.toFixed(3) : quantity.toFixed(6));
    document.getElementById('res-quantity').textContent = resQty + ' Coins';
    document.getElementById('res-leverage').textContent = leverage + 'x (' + currentMarginMode + ')';

    const grossEl = document.getElementById('res-gross-pnl');
    grossEl.textContent = (pnl >= 0 ? '+' : '') + '$' + pnl.toFixed(2);
    grossEl.style.color = pnl >= 0 ? '#0ecb81' : '#f6465d';

    document.getElementById('res-fees').textContent = '-$' + fees.toFixed(2);

    const netPnlEl = document.getElementById('res-net-pnl');
    netPnlEl.textContent = pnlFmt;
    netPnlEl.style.color = netPnl >= 0 ? '#0ecb81' : '#f6465d';

    const netRoeEl = document.getElementById('res-net-roe');
    netRoeEl.textContent = roeFmt;
    netRoeEl.style.color = netPnl >= 0 ? '#0ecb81' : '#f6465d';

    // Risk-to-Reward and Max Risk Calculation if Stop Loss is provided
    const rrRow = document.getElementById('rr-row');
    const maxRiskRow = document.getElementById('max-risk-row');

    if (stopLoss > 0 && Math.abs(entryPrice - stopLoss) > 0.0001) {
        let priceRisk = 0;
        let priceReward = 0;

        if (currentDirection === 'LONG') {
            priceRisk = entryPrice - stopLoss;
            priceReward = exitPrice - entryPrice;
        } else {
            priceRisk = stopLoss - entryPrice;
            priceReward = entryPrice - exitPrice;
        }

        if (priceRisk > 0) {
            const rrRatio = priceReward / priceRisk;
            const maxRiskUsd = priceRisk * quantity;

            rrRow.style.display = 'table-row';
            maxRiskRow.style.display = 'table-row';

            const rrEl = document.getElementById('res-rr');
            rrEl.textContent = rrRatio.toFixed(2) + ' : 1';
            rrEl.style.color = rrRatio >= 2.0 ? '#0ecb81' : (rrRatio >= 1.0 ? '#f0b90b' : '#f6465d');

            document.getElementById('res-max-risk').textContent = '-$' + maxRiskUsd.toFixed(2) + ' USD (' + ((maxRiskUsd / cost) * 100).toFixed(1) + '% Margin Risk)';
        } else {
            rrRow.style.display = 'none';
            maxRiskRow.style.display = 'none';
        }
    } else {
        rrRow.style.display = 'none';
        maxRiskRow.style.display = 'none';
    }
}

// Initial calculation on DOM ready
document.addEventListener('DOMContentLoaded', function() {
    calculate();
});

// Live Poller to refresh Ticker Prices in real-time
async function refreshLivePrices() {
    try {
        const resp = await fetch('api/live_feed.php?t=' + Date.now());
        if (!resp.ok) return;
        const data = await resp.json();
        if (data.tickers) {
            if (data.tickers.BTCUSDT && data.tickers.BTCUSDT.price) {
                document.getElementById('ticker-btc').textContent = '$' + parseFloat(data.tickers.BTCUSDT.price).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            if (data.tickers.ETHUSDT && data.tickers.ETHUSDT.price) {
                document.getElementById('ticker-eth').textContent = '$' + parseFloat(data.tickers.ETHUSDT.price).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            if (data.tickers.SOLUSDT && data.tickers.SOLUSDT.price) {
                document.getElementById('ticker-sol').textContent = '$' + parseFloat(data.tickers.SOLUSDT.price).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }
    } catch (e) {}
}

// Live Binance Direct Stream Integration (2s Poll) & Real-Time Tracking
const TARGET_PAIRS = {
    'BTCUSDT': 1, 'ETHUSDT': 1, 'SOLUSDT': 1,
    'PARTIUSDT': 1, 'JELLYJELLYUSDT': 1, 'NIGHTUSDT': 1, 'HOMEUSDT': 1,
    'TURBOUSDT': 1, 'ANIMEUSDT': 1, 'TAKEUSDT': 1, 'ICNTUSDT': 1,
    'PIPPINUSDT': 1, 'CCUSDT': 1, 'DASHUSDT': 1, 'PUMPUSDT': 1,
    'UAIUSDT': 1, 'JASMYUSDT': 1
};
const livePrices = <?php echo json_encode($livePrices); ?>;
const pairMmrMap = <?php echo json_encode($pairMmrMap); ?>;

let isTrackingLive = false;

function toggleLiveTracking() {
    isTrackingLive = !isTrackingLive;
    updateTrackingUI();
    if (isTrackingLive) {
        applyLivePriceToExit();
    }
}

function updateTrackingUI() {
    const btn = document.getElementById('btn-track-live');
    const dot = document.getElementById('track-dot');
    const status = document.getElementById('track-status');
    if (!btn || !dot || !status) return;

    if (isTrackingLive) {
        btn.classList.add('tracking-active');
        dot.className = 'pulse-dot active';
        status.textContent = 'ON (' + currentSymbol + ')';
        status.style.color = '#0ecb81';
    } else {
        btn.classList.remove('tracking-active');
        dot.className = 'pulse-dot idle';
        status.textContent = 'OFF';
        status.style.color = '#8b949e';
    }
}

function onExitPriceManualInput() {
    if (isTrackingLive) {
        isTrackingLive = false;
        updateTrackingUI();
    }
    calculate();
}

function applyLivePriceToExit() {
    const p = livePrices[currentSymbol];
    if (p && p > 0) {
        const exitInput = document.getElementById('exit-price');
        if (exitInput) {
            exitInput.value = formatCryptoPrice(p);
            calculate();
        }
    }
}

// Override autoFillSymbol to use latest streaming price and update tracking
const originalAutoFillSymbol = window.autoFillSymbol;
window.autoFillSymbol = function(symbol, fallbackPrice, mmr) {
    currentSymbol = symbol;
    const streamPrice = livePrices[symbol] || fallbackPrice;
    document.getElementById('entry-price').value = streamPrice.toFixed(2);

    const activeBadge = document.getElementById('active-symbol-badge');
    if (activeBadge) {
        activeBadge.textContent = symbol + ' Perpetual';
    }

    const mmrSelect = document.getElementById('mmr-select');
    if (mmrSelect) {
        mmrSelect.value = mmr.toFixed(2);
    }

    if (isTrackingLive) {
        updateTrackingUI();
        applyLivePriceToExit();
    } else {
        calculate();
    }
};

let isDirectPolling = false;
async function pollBinancePricesDirectly() {
    if (isDirectPolling) return;
    isDirectPolling = true;

    try {
        const [tickerRes] = await Promise.allSettled([
            fetch('https://fapi.binance.com/fapi/v1/ticker/24hr', { mode: 'cors', cache: 'no-store' })
        ]);

        if (tickerRes.status === 'fulfilled' && tickerRes.value.ok) {
            const list = await tickerRes.value.json();
            if (Array.isArray(list)) {
                list.forEach(t => {
                    if (t && TARGET_PAIRS[t.symbol] && t.lastPrice) {
                        const newP = parseFloat(t.lastPrice);
                        const sym = t.symbol;
                        const prevP = livePrices[sym];
                        livePrices[sym] = newP;

                        // Update Live Ticker Bar pill with flashing tick animation
                        const pillId = 'ticker-' + sym.replace('USDT', '').toLowerCase();
                        const pillEl = document.getElementById(pillId);
                        if (pillEl) {
                            if (prevP && prevP !== newP) {
                                pillEl.classList.remove('flash-green', 'flash-red');
                                void pillEl.offsetWidth;
                                pillEl.classList.add(newP > prevP ? 'flash-green' : 'flash-red');
                            }
                            pillEl.textContent = formatCryptoPriceDisplay(newP);
                        }
                    }
                });

                if (isTrackingLive) {
                    applyLivePriceToExit();
                }
            }
        }
    } catch (e) {
        // Fallback to local live_feed poller
    } finally {
        isDirectPolling = false;
    }
}

// Subscribe to LiveCore telemetry feed fallback
window.onLiveFeedUpdate = function(data) {
    if (data && data.tickers) {
        for (const sym in data.tickers) {
            if (TARGET_PAIRS[sym] && data.tickers[sym].price) {
                const sPrice = parseFloat(data.tickers[sym].price);
                if (!livePrices[sym] || livePrices[sym] === 0) {
                    livePrices[sym] = sPrice;
                    const pillEl = document.getElementById('ticker-' + sym.replace('USDT', '').toLowerCase());
                    if (pillEl) {
                        pillEl.textContent = '$' + sPrice.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    }
                }
            }
        }
        if (isTrackingLive) {
            applyLivePriceToExit();
        }
    }
};

// Immediate direct Binance CDN poll (250ms), recurring every 2s
setTimeout(pollBinancePricesDirectly, 250);
setInterval(pollBinancePricesDirectly, 2000);
</script>
<script src="assets/js/live_core.js"></script>
</body>
</html>

