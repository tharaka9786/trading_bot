<?php
/**
 * Binance SMC Trading Bot - Binance USDT-M Futures API Ingestion Verification Script
 * Validates Futures endpoints, multi-pair price tickers, and 15m/1h candlestick ingestion.
 */

declare(strict_types=1);

require_once __DIR__ . '/engine/binance_api.php';

$isCli = (php_sapi_name() === 'cli');

function printLine(string $text, string $color = 'info'): void
{
    global $isCli;
    if ($isCli) {
        $colors = [
            'success' => "\033[32m[SUCCESS]\033[0m",
            'error'   => "\033[31m[ERROR]\033[0m",
            'warning' => "\033[33m[WARNING]\033[0m",
            'info'    => "\033[36m[INFO]\033[0m",
            'header'  => "\033[1;33m",
        ];
        if ($color === 'header') {
            echo PHP_EOL . "=== " . $text . " ===" . PHP_EOL;
        } else {
            $prefix = $colors[$color] ?? '[LOG]';
            echo $prefix . " " . $text . PHP_EOL;
        }
    }
}

function formatCandleTime(int $timestampMs): string
{
    return date('Y-m-d H:i:s', (int) ($timestampMs / 1000));
}

// Target Pairs for Futures
$testPairs = ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'];
$testPassed = true;
$errorMessage = null;
$errorDetails = [];
$api = null;
$activeEndpoint = null;
$isSslFallback = false;
$pairPrices = [];
$candles15m = [];
$candles1h = [];

try {
    $api = new BinanceAPI();

    // 1. Cluster Ping
    $pingOk = $api->ping();
    if (!$pingOk) {
        $diag = $api->getLastDiagnostics();
        throw new BinanceAPIException("Binance Futures API ping failed across all candidate endpoints.", 0, null, $diag);
    }

    $activeEndpoint = $api->getActiveBaseUrl();
    $isSslFallback = $api->isUsingSslFallback();

    printLine("Binance USDT-M Futures API cluster ping successful via {$activeEndpoint}", 'success');
    if ($isSslFallback) {
        printLine("Notice: SSL verification auto-fallback applied for local WAMP environment.", 'warning');
    }

    // 2. Fetch Live Futures Prices for All Active Pairs
    printLine("Fetching USDT-M Futures live prices for pairs: " . implode(', ', $testPairs), 'info');
    foreach ($testPairs as $pair) {
        $price = $api->getCurrentPrice($pair);
        if ($price === null || $price <= 0) {
            throw new BinanceAPIException("Failed to fetch live Futures price for {$pair}");
        }
        $pairPrices[$pair] = $price;
        printLine("Futures Price {$pair}: \$" . number_format($price, 2), 'success');
    }

    // 3. Fetch 15m & 1h Klines for Primary Contract (BTCUSDT)
    $primarySymbol = 'BTCUSDT';
    $candles15m = $api->getKlines($primarySymbol, '15m', 5);
    if (count($candles15m) !== 5) {
        throw new BinanceAPIException("Expected 5 candles for {$primarySymbol} 15m, got " . count($candles15m));
    }
    printLine("Fetched " . count($candles15m) . " Futures candles for {$primarySymbol} [15m interval].", 'success');

    $candles1h = $api->getKlines($primarySymbol, '1h', 5);
    if (count($candles1h) !== 5) {
        throw new BinanceAPIException("Expected 5 candles for {$primarySymbol} 1h, got " . count($candles1h));
    }
    printLine("Fetched " . count($candles1h) . " Futures candles for {$primarySymbol} [1h interval].", 'success');

    // Chronological validation
    if ($candles15m[0]['open_time'] >= $candles15m[count($candles15m) - 1]['open_time']) {
        throw new BinanceAPIException("15m Futures candles not chronologically ordered.");
    }
    if ($candles1h[0]['open_time'] >= $candles1h[count($candles1h) - 1]['open_time']) {
        throw new BinanceAPIException("1h Futures candles not chronologically ordered.");
    }
    printLine("Chronological sequencing verified (oldest -> newest).", 'success');

} catch (BinanceAPIException $e) {
    $testPassed = false;
    $errorMessage = $e->getMessage();
    $errorDetails = $e->getDiagnosticDetails();
    printLine("Verification Error: " . $errorMessage, 'error');
} catch (Throwable $e) {
    $testPassed = false;
    $errorMessage = $e->getMessage();
    printLine("Verification Error: " . $errorMessage, 'error');
}

// CLI Mode Output
if ($isCli) {
    if ($testPassed) {
        printLine("ACTIVE FUTURES ENDPOINT: " . ($activeEndpoint ?? 'N/A'), 'info');
        printLine("SSL SECURITY STATUS: " . ($isSslFallback ? 'Local Development Fallback (Bypassed for WAMP)' : 'Strict CA Verified'), 'info');

        printLine("LATEST 5 FUTURES CANDLES (BTCUSDT 15m)", 'header');
        printf(
            "%-20s | %-12s | %-12s | %-12s | %-12s | %-10s | %-10s\n",
            "Open Time", "Open", "High", "Low", "Close", "Volume", "Status"
        );
        echo str_repeat("-", 94) . PHP_EOL;
        foreach ($candles15m as $c) {
            printf(
                "%-20s | %-12.2f | %-12.2f | %-12.2f | %-12.2f | %-10.4f | %-10s\n",
                formatCandleTime($c['open_time']),
                $c['open'],
                $c['high'],
                $c['low'],
                $c['close'],
                $c['volume'],
                $c['is_closed'] ? "CLOSED" : "FORMING"
            );
        }

        printLine("LATEST 5 FUTURES CANDLES (BTCUSDT 1h)", 'header');
        printf(
            "%-20s | %-12s | %-12s | %-12s | %-12s | %-10s | %-10s\n",
            "Open Time", "Open", "High", "Low", "Close", "Volume", "Status"
        );
        echo str_repeat("-", 94) . PHP_EOL;
        foreach ($candles1h as $c) {
            printf(
                "%-20s | %-12.2f | %-12.2f | %-12.2f | %-12.2f | %-10.4f | %-10s\n",
                formatCandleTime($c['open_time']),
                $c['open'],
                $c['high'],
                $c['low'],
                $c['close'],
                $c['volume'],
                $c['is_closed'] ? "CLOSED" : "FORMING"
            );
        }

        echo PHP_EOL;
        printLine("ALL BINANCE USDT-M FUTURES CHECKS PASSED!", 'success');
    } else {
        if (!empty($errorDetails)) {
            echo PHP_EOL . "--- DIAGNOSTIC DETAILS ---" . PHP_EOL;
            print_r($errorDetails);
        }
    }
    exit($testPassed ? 0 : 1);
}

// Browser View Output
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Binance USDT-M Futures API Feed - Binance SMC Bot</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, monospace, sans-serif;
            background-color: #0b0e14;
            color: #e6edf3;
            padding: 30px 20px;
        }
        .container { max-width: 1040px; margin: 0 auto; }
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
        .badge-danger { background: rgba(246, 70, 93, 0.15); color: #f6465d; border: 1px solid #f6465d; }
        
        .cluster-banner {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 10px;
            padding: 16px 20px;
            margin-bottom: 20px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }
        .cluster-banner .col-title {
            color: #8b949e;
            font-size: 12px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .cluster-banner .col-val {
            font-size: 16px;
            font-weight: 600;
            font-family: monospace;
        }

        .price-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .price-card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 8px;
            padding: 16px;
        }
        .price-card .pair-title {
            color: #8b949e;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .price-card .pair-price {
            font-size: 22px;
            font-weight: 700;
            color: #0ecb81;
            font-family: monospace;
            margin-top: 6px;
        }
        
        .card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 24px;
        }
        .card h2 {
            font-size: 15px;
            color: #8b949e;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            font-family: monospace;
        }
        th, td {
            padding: 10px 12px;
            text-align: right;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }
        th:first-child, td:first-child { text-align: left; }
        th { color: #8b949e; font-weight: 600; text-transform: uppercase; }
        tr:hover { background-color: rgba(255, 255, 255, 0.02); }
        .tag-closed {
            color: #8b949e;
            background: rgba(139, 148, 158, 0.15);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 11px;
        }
        .tag-forming {
            color: #f0b90b;
            background: rgba(240, 185, 11, 0.15);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 11px;
        }
        .nav-links {
            margin-top: 20px;
            display: flex;
            gap: 12px;
        }
        .btn {
            background: #242c3d;
            color: #e6edf3;
            text-decoration: none;
            padding: 10px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
        }
        .btn:hover { background: #30363d; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>Binance USDT-M Futures API Feed</h1>
            <p style="font-size: 13px; color: #8b949e; margin-top: 4px;">Futures Market Data & Multi-Pair Real-Time Klines</p>
        </div>
        <div>
            <?php if ($testPassed): ?>
                <span class="badge badge-success">&#x2713; Futures Feed Active</span>
            <?php else: ?>
                <span class="badge badge-danger">&#x2717; Futures Feed Failed</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$testPassed): ?>
        <div style="background: rgba(246,70,93,0.12); border: 1px solid #f6465d; padding: 18px; border-radius: 8px; margin-bottom: 24px;">
            <div style="color: #f6465d; font-size: 16px; font-weight: 700; margin-bottom: 8px;">
                &#x26A0; Futures Ingestion Error
            </div>
            <p style="color: #f8fafc; font-size: 14px; font-family: monospace; margin-bottom: 12px;">
                <?php echo nl2br(htmlspecialchars((string) $errorMessage)); ?>
            </p>
            <?php if (!empty($errorDetails)): ?>
                <div style="margin-top: 10px; background: #0b0e14; padding: 12px; border-radius: 6px;">
                    <div style="color: #8b949e; font-size: 12px; margin-bottom: 6px; text-transform: uppercase;">Diagnostic Breakdown:</div>
                    <pre style="font-size: 12px; color: #e6edf3; overflow-x: auto;"><?php echo htmlspecialchars(print_r($errorDetails, true)); ?></pre>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Futures Cluster Status -->
        <div class="cluster-banner">
            <div>
                <div class="col-title">Active Endpoint</div>
                <div class="col-val" style="color: #38bdf8;"><?php echo htmlspecialchars((string) $activeEndpoint); ?></div>
            </div>
            <div>
                <div class="col-title">Market Type</div>
                <div class="col-val" style="color: #f0b90b;">USDT-M Perpetual Futures</div>
            </div>
            <div>
                <div class="col-title">SSL Mode</div>
                <div class="col-val">
                    <?php if ($isSslFallback): ?>
                        <span style="color: #f59e0b;">Local WAMP Bypass (Active)</span>
                    <?php else: ?>
                        <span style="color: #0ecb81;">Strict Verified (TLS)</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Live Futures Prices -->
        <div class="price-cards">
            <?php foreach ($pairPrices as $pair => $price): ?>
                <div class="price-card">
                    <div class="pair-title"><?php echo htmlspecialchars($pair); ?> Perpetual</div>
                    <div class="pair-price">$<?php echo number_format($price, 2); ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- 15m Candles Card -->
        <div class="card">
            <h2>BTCUSDT Futures - 15m Timeframe (Latest 5 Candles)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Open Time (UTC Local)</th>
                        <th>Open</th>
                        <th>High</th>
                        <th>Low</th>
                        <th>Close</th>
                        <th>Volume</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($candles15m as $c): ?>
                        <tr>
                            <td><?php echo formatCandleTime($c['open_time']); ?></td>
                            <td>$<?php echo number_format($c['open'], 2); ?></td>
                            <td>$<?php echo number_format($c['high'], 2); ?></td>
                            <td>$<?php echo number_format($c['low'], 2); ?></td>
                            <td style="color: <?php echo $c['close'] >= $c['open'] ? '#0ecb81' : '#f6465d'; ?>;">
                                $<?php echo number_format($c['close'], 2); ?>
                            </td>
                            <td><?php echo number_format($c['volume'], 4); ?></td>
                            <td>
                                <?php if ($c['is_closed']): ?>
                                    <span class="tag-closed">CLOSED</span>
                                <?php else: ?>
                                    <span class="tag-forming">FORMING</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- 1h Candles Card -->
        <div class="card">
            <h2>BTCUSDT Futures - 1h Timeframe (Latest 5 Candles)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Open Time (UTC Local)</th>
                        <th>Open</th>
                        <th>High</th>
                        <th>Low</th>
                        <th>Close</th>
                        <th>Volume</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($candles1h as $c): ?>
                        <tr>
                            <td><?php echo formatCandleTime($c['open_time']); ?></td>
                            <td>$<?php echo number_format($c['open'], 2); ?></td>
                            <td>$<?php echo number_format($c['high'], 2); ?></td>
                            <td>$<?php echo number_format($c['low'], 2); ?></td>
                            <td style="color: <?php echo $c['close'] >= $c['open'] ? '#0ecb81' : '#f6465d'; ?>;">
                                $<?php echo number_format($c['close'], 2); ?>
                            </td>
                            <td><?php echo number_format($c['volume'], 4); ?></td>
                            <td>
                                <?php if ($c['is_closed']): ?>
                                    <span class="tag-closed">CLOSED</span>
                                <?php else: ?>
                                    <span class="tag-forming">FORMING</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="nav-links">
        <a href="index.php" class="btn">&larr; Dashboard</a>
        <a href="test_binance.php" class="btn">&#x21BB; Refresh Live Futures Data</a>
    </div>
</div>
</body>
</html>
