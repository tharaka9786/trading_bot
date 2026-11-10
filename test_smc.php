<?php
/**
 * Binance SMC Trading Bot - Smart Money Concepts (SMC) Detection Test
 * Fetches 100 closed candles for BTCUSDT Futures across 15m and 1h,
 * detects active SMC setups, and renders comprehensive diagnostics.
 */

declare(strict_types=1);

require_once __DIR__ . '/engine/binance_api.php';
require_once __DIR__ . '/engine/smc_detector.php';

$isCli = (php_sapi_name() === 'cli');

function cliPrint(string $text, string $color = 'info'): void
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

$symbol = 'BTCUSDT';
$testPassed = true;
$errorMsg = null;
$livePrice = 0.0;
$signals15m = [];
$signals1h = [];
$swings15m = [];
$swings1h = [];

try {
    $api = new BinanceAPI();
    $detector = new SMCDetector();

    // 1. Live Price
    $livePrice = $api->getCurrentPrice($symbol) ?? 0.0;
    cliPrint("Connected to Binance USDT-M Futures. Live {$symbol} Price: \$" . number_format($livePrice, 2), 'success');

    // 2. Fetch 100 closed candles on 15m
    cliPrint("Fetching 100 closed 15m Futures candles for {$symbol}...", 'info');
    $candles15m = $api->getKlines($symbol, '15m', 100);
    $signals15m = $detector->detectAll($candles15m, $symbol, '15m');
    $swings15m = $detector->detectSwings($candles15m, 3, 3);
    cliPrint("15m Analysis: Detected " . count($signals15m) . " SMC setups, " . count($swings15m) . " pivot swings.", 'success');

    // 3. Fetch 100 closed candles on 1h
    cliPrint("Fetching 100 closed 1h Futures candles for {$symbol}...", 'info');
    $candles1h = $api->getKlines($symbol, '1h', 100);
    $signals1h = $detector->detectAll($candles1h, $symbol, '1h');
    $swings1h = $detector->detectSwings($candles1h, 3, 3);
    cliPrint("1h Analysis: Detected " . count($signals1h) . " SMC setups, " . count($swings1h) . " pivot swings.", 'success');

} catch (Throwable $e) {
    $testPassed = false;
    $errorMsg = $e->getMessage();
    cliPrint("SMC Detection Error: " . $errorMsg, 'error');
}

// CLI Table Output
if ($isCli) {
    if ($testPassed) {
        cliPrint("BTCUSDT 15m SMC FUTURES SIGNALS (Latest 10)", 'header');
        printf(
            "%-19s | %-6s | %-16s | %-21s | %-10s | %-10s | %-10s | %-11s\n",
            "Time", "Dir", "Signal Type", "Entry Zone (Low-High)", "Stop Loss", "TP1 (1:2)", "TP2 (1:3)", "Status"
        );
        echo str_repeat("-", 125) . PHP_EOL;

        $top15m = array_slice($signals15m, 0, 10);
        foreach ($top15m as $s) {
            $zone = number_format($s['entry_zone_low'], 2) . " - " . number_format($s['entry_zone_high'], 2);
            printf(
                "%-19s | %-6s | %-16s | %-21s | %-10.2f | %-10.2f | %-10.2f | %-11s\n",
                $s['created_at'],
                $s['direction'],
                $s['signal_type'],
                $zone,
                $s['stop_loss'],
                $s['target_price'],
                $s['target_price_2'],
                $s['status']
            );
        }

        cliPrint("BTCUSDT 1h SMC FUTURES SIGNALS (Latest 10)", 'header');
        printf(
            "%-19s | %-6s | %-16s | %-21s | %-10s | %-10s | %-10s | %-11s\n",
            "Time", "Dir", "Signal Type", "Entry Zone (Low-High)", "Stop Loss", "TP1 (1:2)", "TP2 (1:3)", "Status"
        );
        echo str_repeat("-", 125) . PHP_EOL;

        $top1h = array_slice($signals1h, 0, 10);
        foreach ($top1h as $s) {
            $zone = number_format($s['entry_zone_low'], 2) . " - " . number_format($s['entry_zone_high'], 2);
            printf(
                "%-19s | %-6s | %-16s | %-21s | %-10.2f | %-10.2f | %-10.2f | %-11s\n",
                $s['created_at'],
                $s['direction'],
                $s['signal_type'],
                $zone,
                $s['stop_loss'],
                $s['target_price'],
                $s['target_price_2'],
                $s['status']
            );
        }

        echo PHP_EOL;
        cliPrint("STEP 4 SMC DETECTION ENGINE TEST COMPLETED SUCCESSFULLY!", 'success');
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
    <title>SMC Detection Engine - Binance USDT-M Futures</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, monospace, sans-serif;
            background-color: #0b0e14;
            color: #e6edf3;
            padding: 30px 20px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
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
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .summary-card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 8px;
            padding: 16px;
        }
        .summary-card .title {
            color: #8b949e;
            font-size: 12px;
            text-transform: uppercase;
        }
        .summary-card .val {
            font-size: 22px;
            font-weight: 700;
            margin-top: 6px;
            font-family: monospace;
        }

        .card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 24px;
        }
        .card h2 {
            font-size: 16px;
            color: #8b949e;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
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

        .tag-long {
            color: #0ecb81;
            background: rgba(14, 203, 129, 0.15);
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: 700;
        }
        .tag-short {
            color: #f6465d;
            background: rgba(246, 70, 93, 0.15);
            padding: 3px 8px;
            border-radius: 4px;
            font-weight: 700;
        }
        .tag-pending {
            color: #f0b90b;
            background: rgba(240, 185, 11, 0.15);
            padding: 2px 6px;
            border-radius: 4px;
        }
        .tag-triggered {
            color: #38bdf8;
            background: rgba(56, 189, 248, 0.15);
            padding: 2px 6px;
            border-radius: 4px;
        }
        .tag-invalidated {
            color: #8b949e;
            background: rgba(139, 148, 158, 0.15);
            padding: 2px 6px;
            border-radius: 4px;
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
            <h1>SMC Detection Engine - Futures Setups</h1>
            <p style="font-size: 13px; color: #8b949e; margin-top: 4px;">Algorithmic Identification of FVGs, Order Blocks, BOS & CHoCH</p>
        </div>
        <div>
            <?php if ($testPassed): ?>
                <span class="badge badge-success">&#x2713; SMC Engine Active</span>
            <?php else: ?>
                <span class="badge badge-danger">&#x2717; Detection Error</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$testPassed): ?>
        <div style="background: rgba(246,70,93,0.12); border: 1px solid #f6465d; padding: 18px; border-radius: 8px; color: #f6465d; margin-bottom: 24px;">
            <strong>Error:</strong> <?php echo htmlspecialchars((string) $errorMsg); ?>
        </div>
    <?php else: ?>
        <!-- Summary Grid -->
        <div class="summary-grid">
            <div class="summary-card">
                <div class="title"><?php echo htmlspecialchars($symbol); ?> Futures Price</div>
                <div class="val" style="color: #0ecb81;">$<?php echo number_format($livePrice, 2); ?></div>
            </div>
            <div class="summary-card">
                <div class="title">15m Setups Detected</div>
                <div class="val"><?php echo count($signals15m); ?></div>
            </div>
            <div class="summary-card">
                <div class="title">1h Setups Detected</div>
                <div class="val"><?php echo count($signals1h); ?></div>
            </div>
            <div class="summary-card">
                <div class="title">Market Mode</div>
                <div class="val" style="color: #f0b90b; font-size: 16px;">USDT-M Perpetual</div>
            </div>
        </div>

        <!-- 15m Setups Table -->
        <div class="card">
            <h2>
                <span>BTCUSDT 15m SMC Setups (Latest 15)</span>
                <span style="font-size: 12px; color: #38bdf8;"><?php echo count($swings15m); ?> Confirmed Swings Analyzed</span>
            </h2>
            <?php if (empty($signals15m)): ?>
                <p style="color: #8b949e; font-size: 14px;">No active SMC signals detected on 15m timeframe.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Signal Time</th>
                            <th style="text-align: center;">Dir</th>
                            <th style="text-align: left;">SMC Type</th>
                            <th>Entry Zone (Low - High)</th>
                            <th>Stop Loss</th>
                            <th>TP1 (1:2 RR)</th>
                            <th>TP2 (1:3 RR)</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($signals15m, 0, 15) as $s): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($s['created_at']); ?></td>
                                <td style="text-align: center;">
                                    <span class="<?php echo $s['direction'] === 'LONG' ? 'tag-long' : 'tag-short'; ?>">
                                        <?php echo $s['direction']; ?>
                                    </span>
                                </td>
                                <td style="text-align: left; font-weight: 600; color: #f8fafc;">
                                    <?php echo htmlspecialchars($s['signal_type']); ?>
                                </td>
                                <td>
                                    $<?php echo number_format($s['entry_zone_low'], 2); ?> - $<?php echo number_format($s['entry_zone_high'], 2); ?>
                                </td>
                                <td style="color: #f6465d;">$<?php echo number_format($s['stop_loss'], 2); ?></td>
                                <td style="color: #0ecb81;">$<?php echo number_format($s['target_price'], 2); ?></td>
                                <td style="color: #38bdf8;">$<?php echo number_format($s['target_price_2'], 2); ?></td>
                                <td style="text-align: center;">
                                    <?php if ($s['status'] === 'PENDING'): ?>
                                        <span class="tag-pending">PENDING</span>
                                    <?php elseif ($s['status'] === 'TRIGGERED'): ?>
                                        <span class="tag-triggered">TRIGGERED</span>
                                    <?php else: ?>
                                        <span class="tag-invalidated">INVALIDATED</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- 1h Setups Table -->
        <div class="card">
            <h2>
                <span>BTCUSDT 1h SMC Setups (Latest 15)</span>
                <span style="font-size: 12px; color: #38bdf8;"><?php echo count($swings1h); ?> Confirmed Swings Analyzed</span>
            </h2>
            <?php if (empty($signals1h)): ?>
                <p style="color: #8b949e; font-size: 14px;">No active SMC signals detected on 1h timeframe.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Signal Time</th>
                            <th style="text-align: center;">Dir</th>
                            <th style="text-align: left;">SMC Type</th>
                            <th>Entry Zone (Low - High)</th>
                            <th>Stop Loss</th>
                            <th>TP1 (1:2 RR)</th>
                            <th>TP2 (1:3 RR)</th>
                            <th style="text-align: center;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($signals1h, 0, 15) as $s): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($s['created_at']); ?></td>
                                <td style="text-align: center;">
                                    <span class="<?php echo $s['direction'] === 'LONG' ? 'tag-long' : 'tag-short'; ?>">
                                        <?php echo $s['direction']; ?>
                                    </span>
                                </td>
                                <td style="text-align: left; font-weight: 600; color: #f8fafc;">
                                    <?php echo htmlspecialchars($s['signal_type']); ?>
                                </td>
                                <td>
                                    $<?php echo number_format($s['entry_zone_low'], 2); ?> - $<?php echo number_format($s['entry_zone_high'], 2); ?>
                                </td>
                                <td style="color: #f6465d;">$<?php echo number_format($s['stop_loss'], 2); ?></td>
                                <td style="color: #0ecb81;">$<?php echo number_format($s['target_price'], 2); ?></td>
                                <td style="color: #38bdf8;">$<?php echo number_format($s['target_price_2'], 2); ?></td>
                                <td style="text-align: center;">
                                    <?php if ($s['status'] === 'PENDING'): ?>
                                        <span class="tag-pending">PENDING</span>
                                    <?php elseif ($s['status'] === 'TRIGGERED'): ?>
                                        <span class="tag-triggered">TRIGGERED</span>
                                    <?php else: ?>
                                        <span class="tag-invalidated">INVALIDATED</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="nav-links">
        <a href="index.php" class="btn">&larr; Dashboard</a>
        <a href="test_binance.php" class="btn">Futures Feed</a>
        <a href="test_smc.php" class="btn">&#x21BB; Refresh SMC Detector</a>
    </div>
</div>
</body>
</html>

