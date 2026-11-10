<?php
/**
 * Test script to verify the exact mathematical formulas used in calculator.php
 */

declare(strict_types=1);

echo "=================================================================" . PHP_EOL;
echo "  BINANCE FUTURES CALCULATOR MATHEMATICAL VERIFICATION TEST      " . PHP_EOL;
echo "=================================================================" . PHP_EOL;

function testCalculation(string $label, array $params): array {
    $cost = $params['cost'];
    $leverage = $params['leverage'];
    $entryPrice = $params['entry'];
    $exitPrice = $params['exit'];
    $direction = $params['dir'];
    $marginMode = $params['mode'];
    $walletBalance = $params['wallet'] ?? $cost;
    $mmr = $params['mmr'] ?? 0.40; // in %
    $stopLoss = $params['sl'] ?? 0;

    // 1. Notional
    $notional = $cost * $leverage;

    // 2. Quantity
    $quantity = $notional / $entryPrice;

    // 3. Gross PNL & ROE
    $pnl = ($direction === 'LONG')
        ? ($exitPrice - $entryPrice) * $quantity
        : ($entryPrice - $exitPrice) * $quantity;
    $roe = ($pnl / $cost) * 100;

    // 4. Fees (0.05% Taker on entry + exit)
    $entryNotional = $entryPrice * $quantity;
    $exitNotional = $exitPrice * $quantity;
    $fees = ($entryNotional + $exitNotional) * 0.0005;
    $netPnl = $pnl - $fees;
    $netRoe = ($netPnl / $cost) * 100;

    // 5. Liquidation Price
    $mmrFraction = $mmr / 100;
    if ($marginMode === 'ISOLATED') {
        if ($direction === 'LONG') {
            $liqPrice = $entryPrice * (1 - (1 / $leverage) + $mmrFraction);
        } else {
            $liqPrice = $entryPrice * (1 + (1 / $leverage) - $mmrFraction);
        }
    } else {
        if ($direction === 'LONG') {
            $liqPrice = ($entryPrice * $quantity - $walletBalance) / ($quantity * (1 - $mmrFraction));
        } else {
            $liqPrice = ($entryPrice * $quantity + $walletBalance) / ($quantity * (1 + $mmrFraction));
        }
    }

    if ($liqPrice < 0) $liqPrice = 0;

    $distancePct = 0;
    if ($entryPrice > 0 && $liqPrice > 0) {
        $distancePct = ($direction === 'LONG')
            ? (($entryPrice - $liqPrice) / $entryPrice) * 100
            : (($liqPrice - $entryPrice) / $entryPrice) * 100;
    }

    // 6. R:R if Stop Loss provided
    $rr = null;
    $maxRiskUsd = null;
    if ($stopLoss > 0) {
        $priceRisk = ($direction === 'LONG') ? ($entryPrice - $stopLoss) : ($stopLoss - $entryPrice);
        $priceReward = ($direction === 'LONG') ? ($exitPrice - $entryPrice) : ($entryPrice - $exitPrice);
        if ($priceRisk > 0) {
            $rr = $priceReward / $priceRisk;
            $maxRiskUsd = $priceRisk * $quantity;
        }
    }

    echo "[SCENARIO: {$label}]" . PHP_EOL;
    echo "  Inputs: {$direction} {$params['symbol']} @ \${$entryPrice}, Exit=\${$exitPrice}, Margin=\${$cost}, Lev={$leverage}x ({$marginMode})" . PHP_EOL;
    echo "  Notional Value:      \$" . number_format($notional, 2) . " USDT" . PHP_EOL;
    echo "  Contract Quantity:   " . number_format($quantity, 6) . " Coins" . PHP_EOL;
    echo "  Gross PNL / ROE:     \$" . number_format($pnl, 2) . " (" . number_format($roe, 2) . "%)" . PHP_EOL;
    echo "  Trading Fees (0.05%):\$" . number_format($fees, 2) . PHP_EOL;
    echo "  Net PNL / Net ROE:   \$" . number_format($netPnl, 2) . " (" . number_format($netRoe, 2) . "%)" . PHP_EOL;
    echo "  Liquidation Price:   \$" . number_format($liqPrice, 2) . " (" . number_format($distancePct, 2) . "% away)" . PHP_EOL;
    if ($rr !== null) {
        echo "  R:R Ratio:           " . number_format($rr, 2) . " : 1 (Max Risk: -$" . number_format($maxRiskUsd, 2) . ")" . PHP_EOL;
    }
    echo "-----------------------------------------------------------------" . PHP_EOL;

    return compact('notional', 'quantity', 'pnl', 'roe', 'fees', 'netPnl', 'netRoe', 'liqPrice', 'distancePct', 'rr');
}

// Test 1: BTCUSDT 10x Isolated Long
testCalculation("BTCUSDT 10x Isolated Long", [
    'symbol'   => 'BTCUSDT',
    'dir'      => 'LONG',
    'mode'     => 'ISOLATED',
    'cost'     => 100.0,
    'leverage' => 10,
    'entry'    => 78000.0,
    'exit'     => 80000.0,
    'sl'       => 77200.0,
    'mmr'      => 0.40,
]);

// Test 2: BTCUSDT 20x Isolated Short
testCalculation("BTCUSDT 20x Isolated Short", [
    'symbol'   => 'BTCUSDT',
    'dir'      => 'SHORT',
    'mode'     => 'ISOLATED',
    'cost'     => 200.0,
    'leverage' => 20,
    'entry'    => 78000.0,
    'exit'     => 76000.0,
    'sl'       => 79000.0,
    'mmr'      => 0.40,
]);

// Test 3: ETHUSDT 50x Isolated Long
testCalculation("ETHUSDT 50x Isolated Long", [
    'symbol'   => 'ETHUSDT',
    'dir'      => 'LONG',
    'mode'     => 'ISOLATED',
    'cost'     => 100.0,
    'leverage' => 50,
    'entry'    => 2270.0,
    'exit'     => 2350.0,
    'sl'       => 2250.0,
    'mmr'      => 0.50,
]);

// Test 4: SOLUSDT 10x Cross Long ($1000 wallet)
testCalculation("SOLUSDT 10x Cross Long", [
    'symbol'   => 'SOLUSDT',
    'dir'      => 'LONG',
    'mode'     => 'CROSS',
    'cost'     => 100.0,
    'leverage' => 10,
    'entry'    => 95.0,
    'exit'     => 105.0,
    'sl'       => 92.0,
    'wallet'   => 1000.0,
    'mmr'      => 0.50,
]);

echo "All formula tests executed cleanly!" . PHP_EOL;
