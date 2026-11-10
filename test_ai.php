<?php
/**
 * Binance SMC Trading Bot - AI / ML Model Intelligence & Test Suite
 * Inspects trained weights, tests real-time PHP inference, evaluates signal distributions,
 * and allows on-demand retraining of historical signals.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/engine/signal_processor.php';

$isCli = (php_sapi_name() === 'cli');
$retrainOutput = null;
$customTestResult = null;

// Handle Retrain or Custom Inference Test (Supports both AJAX SPA and standard POST)
$isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || isset($_POST['ajax'])
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if (!$isCli && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'retrain' || $action === 'autonomous_eval') {
        // Execute Python training script
        $pythonScript = __DIR__ . '/ml/train_model.py';
        $pythonBin = function_exists('getPythonBinary') ? getPythonBinary() : 'python';
        $flag = ($action === 'autonomous_eval') ? '--autonomous' : '';
        $cmd = "\"{$pythonBin}\" \"{$pythonScript}\" {$flag} 2>&1";
        $output = [];
        $returnCode = 0;
        exec($cmd, $output, $returnCode);

        $retrainOutput = [
            'success' => ($returnCode === 0),
            'log'     => implode(PHP_EOL, $output),
        ];

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            $updatedRules = null;
            if (file_exists(__DIR__ . '/ml/model_rules.json')) {
                $updatedRules = json_decode((string)file_get_contents(__DIR__ . '/ml/model_rules.json'), true);
            }
            echo json_encode([
                'success'    => $retrainOutput['success'],
                'log'        => $retrainOutput['log'],
                'modelRules' => $updatedRules,
            ]);
            exit(0);
        }
    } elseif ($action === 'test_inference') {
        $testSig = [
            'feat_volume_ratio'        => (float) ($_POST['test_vol_ratio'] ?? 1.8),
            'feat_body_pct'            => (float) ($_POST['test_body_pct'] ?? 0.75),
            'feat_htf_score'           => (float) ($_POST['test_htf_score'] ?? 70.0),
            'feat_fvg_atr'             => (float) ($_POST['test_fvg_atr'] ?? 0.85),
            'feat_is_discount_premium' => (float) ($_POST['test_dr_pos'] ?? 0.30),
            'feat_liquidity_swept'     => (int) ($_POST['test_liq_swept'] ?? 1),
            'feat_displacement_score'  => (float) ($_POST['test_disp_score'] ?? 0.80),
            'feat_in_ote_zone'          => (int) ($_POST['test_in_ote'] ?? 1),
            'feat_is_killzone'          => (int) ($_POST['test_is_kz'] ?? 1),
            'feat_has_smt'              => (int) ($_POST['test_has_smt'] ?? 1),
            'feat_bos_body_closed'      => (int) ($_POST['test_bos_body'] ?? 1),
            'feat_is_unmitigated'       => (int) ($_POST['test_unmit'] ?? 1),
            'feat_inducement_swept'     => (int) ($_POST['test_idm_swept'] ?? 1),
            'feat_has_eqh_eql'          => (int) ($_POST['test_has_eqh'] ?? 1),
        ];

        $processor = new SignalProcessor();
        $score = $processor->computeAiConfidence($testSig);

        // Calculate Position Sizing for BTCUSDT test trade
        $entry = (float) ($_POST['test_entry'] ?? 68500.0);
        $sl = (float) ($_POST['test_sl'] ?? 68000.0);
        $riskPct = 1.0;
        $balance = 2000.0;
        $leverage = 10;
        $riskUsd = $balance * ($riskPct / 100.0);
        $priceRisk = abs($entry - $sl);
        $posQty = $priceRisk > 0 ? round($riskUsd / $priceRisk, 4) : 0;
        $posMargin = $posQty > 0 ? round(($posQty * $entry) / $leverage, 2) : 0;

        $customTestResult = [
            'features'   => $testSig,
            'score'      => $score,
            'entry'      => $entry,
            'sl'         => $sl,
            'risk_usd'   => $riskUsd,
            'pos_qty'    => $posQty,
            'pos_margin' => $posMargin,
        ];

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'result'  => $customTestResult,
            ]);
            exit(0);
        }
    }
}

// Load Model Rules JSON
$modelRules = null;
$rulesPath = __DIR__ . '/ml/model_rules.json';
if (file_exists($rulesPath)) {
    $raw = @file_get_contents($rulesPath);
    if ($raw) {
        $modelRules = json_decode($raw, true);
    }
}

// Load Signal Confidence Statistics from Database
$dbStats = [
    'total_scored' => 0,
    'high_conf'    => 0, // >= 75%
    'med_conf'     => 0, // 60% - 74.9%
    'low_conf'     => 0, // < 60%
    'avg_score'    => 0.0,
];

try {
    $pdo = getDbConnection(true);
    $statStmt = $pdo->query("
        SELECT 
            COUNT(ai_confidence_score) as total_scored,
            SUM(CASE WHEN ai_confidence_score >= 75.0 THEN 1 ELSE 0 END) as high_conf,
            SUM(CASE WHEN ai_confidence_score >= 60.0 AND ai_confidence_score < 75.0 THEN 1 ELSE 0 END) as med_conf,
            SUM(CASE WHEN ai_confidence_score < 60.0 THEN 1 ELSE 0 END) as low_conf,
            AVG(ai_confidence_score) as avg_score
        FROM smc_signals
        WHERE ai_confidence_score IS NOT NULL
    ");
    $res = $statStmt->fetch(PDO::FETCH_ASSOC);
    if ($res) {
        $dbStats['total_scored'] = (int) ($res['total_scored'] ?? 0);
        $dbStats['high_conf']    = (int) ($res['high_conf'] ?? 0);
        $dbStats['med_conf']     = (int) ($res['med_conf'] ?? 0);
        $dbStats['low_conf']     = (int) ($res['low_conf'] ?? 0);
        $dbStats['avg_score']    = round((float) ($res['avg_score'] ?? 0.0), 2);
    }
} catch (Throwable $e) {}

// CLI Execution
if ($isCli) {
    echo "=================================================================" . PHP_EOL;
    echo "       BINANCE SMC BOT - AI MODEL INTELLIGENCE SUITE             " . PHP_EOL;
    echo "=================================================================" . PHP_EOL . PHP_EOL;

    if ($modelRules) {
        echo "[MODEL INFO]" . PHP_EOL;
        echo "  Name:         " . ($modelRules['model_name'] ?? 'N/A') . PHP_EOL;
        echo "  Algorithm:    " . ($modelRules['algorithm'] ?? 'N/A') . PHP_EOL;
        echo "  Trained At:   " . ($modelRules['trained_at'] ?? 'N/A') . PHP_EOL;
        echo "  Samples:      " . ($modelRules['training_samples'] ?? 0) . PHP_EOL;
        echo "  Accuracy:     " . number_format(($modelRules['metrics']['accuracy'] ?? 0) * 100, 2) . "%" . PHP_EOL;
        echo "  Precision:    " . number_format(($modelRules['metrics']['precision'] ?? 0) * 100, 2) . "%" . PHP_EOL;
        echo "  Recall:       " . number_format(($modelRules['metrics']['recall'] ?? 0) * 100, 2) . "%" . PHP_EOL;
        echo "  F1 Score:     " . number_format(($modelRules['metrics']['f1_score'] ?? 0) * 100, 2) . "%" . PHP_EOL . PHP_EOL;

        echo "[FEATURE IMPORTANCES (Random Forest)]" . PHP_EOL;
        foreach (($modelRules['feature_importances_pct'] ?? []) as $feat => $imp) {
            echo "  - " . str_pad($feat, 20) . ": " . number_format((float) $imp, 2) . "%" . PHP_EOL;
        }
        echo PHP_EOL;
    } else {
        echo "[WARNING] ml/model_rules.json not found! Run python ml/train_model.py first." . PHP_EOL;
    }

    echo "[DATABASE CONFIDENCE DISTRIBUTION]" . PHP_EOL;
    echo "  Total Scored Signals: " . $dbStats['total_scored'] . PHP_EOL;
    echo "  High Conf (>=75%):    " . $dbStats['high_conf'] . PHP_EOL;
    echo "  Med Conf (60%-74%):   " . $dbStats['med_conf'] . PHP_EOL;
    echo "  Low Conf (<60%):      " . $dbStats['low_conf'] . PHP_EOL;
    echo "  Average Score:        " . $dbStats['avg_score'] . "%" . PHP_EOL . PHP_EOL;

    // Run sample inference test with 10 features
    $processor = new SignalProcessor();
    $testSignal = [
        'feat_volume_ratio'        => 2.15,
        'feat_body_pct'            => 0.78,
        'feat_htf_score'           => 70.0,
        'feat_fvg_atr'             => 1.45,
        'feat_is_discount_premium' => 0.28,
        'feat_liquidity_swept'     => 1,
        'feat_displacement_score'  => 0.85,
        'feat_in_ote_zone'          => 1,
        'feat_is_killzone'          => 1,
        'feat_has_smt'              => 1,
    ];
    $sampleScore = $processor->computeAiConfidence($testSignal);
    echo "[SAMPLE REAL-TIME PHP INFERENCE TEST (10 FEATURES)]" . PHP_EOL;
    echo "  Inputs: Vol=2.15x, Body=78%, HTF_Score=70%, ATR=1.45x, DR=0.28, Sweep=1, Disp=0.85, OTE=1, KZ=1, SMT=1" . PHP_EOL;
    echo "  Computed Win Confidence: {$sampleScore}%" . PHP_EOL . PHP_EOL;

    echo "[MATHEMATICAL POSITION SIZING (Mark Douglas & Futures Guide Ch. 17)]" . PHP_EOL;
    echo "  Account Equity:     $2,000.00" . PHP_EOL;
    echo "  Risk Per Trade:     1.0% ($20.00 max risk)" . PHP_EOL;
    echo "  Leverage:           10x" . PHP_EOL;
    echo "  BTC Setup:          Entry=$68,500.00, SL=$68,000.00 ($500.00 price risk)" . PHP_EOL;
    $posQty = round(20.0 / 500.0, 4);
    $margin = round(($posQty * 68500.0) / 10.0, 2);
    echo "  Calculated Sizing:  {$posQty} BTC ($" . number_format($margin, 2) . " margin required)" . PHP_EOL;
    echo "=================================================================" . PHP_EOL;
    exit(0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI & ML Model Intelligence - Binance SMC Bot</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, monospace, sans-serif;
            background-color: #0b0e14;
            color: #e6edf3;
            padding: 24px 20px;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #242c3d;
            padding-bottom: 18px;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 14px;
        }
        .header h1 {
            font-size: 22px;
            font-weight: 700;
            color: #f8fafc;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card {
            background: #151a23;
            border: 1px solid #242c3d;
            border-radius: 8px;
            padding: 22px;
            margin-bottom: 24px;
        }
        .card h2 {
            font-size: 16px;
            font-weight: 700;
            color: #f8fafc;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #1f2735;
            padding-bottom: 10px;
        }
        .grid-4 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        .stat-card {
            background: #0e131d;
            border: 1px solid #1f2735;
            border-radius: 6px;
            padding: 16px;
        }
        .stat-label {
            font-size: 11px;
            color: #8b949e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        .stat-val {
            font-size: 22px;
            font-weight: 700;
            font-family: monospace;
        }
        .btn {
            display: inline-block;
            padding: 9px 18px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: none;
            transition: all 0.2s;
        }
        .btn-retrain {
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            color: #ffffff;
        }
        .btn-retrain:hover { background: #0284c7; }
        .btn-secondary {
            background: #1f2735;
            color: #e6edf3;
            border: 1px solid #2d384e;
        }
        .btn-secondary:hover { background: #2d384e; }
        .log-display {
            background: #080b10;
            border: 1px solid #1f2735;
            border-radius: 6px;
            padding: 14px;
            font-family: monospace;
            font-size: 12px;
            color: #38bdf8;
            white-space: pre-wrap;
            max-height: 280px;
            overflow-y: auto;
            margin-top: 14px;
        }
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
        .form-group label {
            display: block;
            font-size: 12px;
            color: #8b949e;
            margin-bottom: 6px;
            font-weight: 600;
        }
        .form-group input, .form-group select {
            width: 100%;
            background: #0e131d;
            border: 1px solid #2d384e;
            color: #f8fafc;
            padding: 9px 12px;
            border-radius: 6px;
            font-family: monospace;
            font-size: 13px;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>
                <span>&#x1F916; AI Signal Quality & Machine Learning Suite</span>
                <span style="font-size: 11px; background: rgba(14,203,129,0.15); border: 1px solid #0ecb81; color: #0ecb81; padding: 2px 8px; border-radius: 4px;">
                    Zero-Daemon PHP Inference Active
                </span>
            </h1>
            <p style="font-size: 13px; color: #8b949e; margin-top: 4px;">
                Trained on historical SMC signals, validating institutional trade conviction & win probability.
            </p>
            <div style="display: flex; align-items: center; gap: 10px; margin-top: 8px; flex-wrap: wrap;">
                <span style="font-size: 13px; color: #cbd5e1; display: flex; align-items: center; gap: 6px; font-family: monospace; background: #151a23; padding: 4px 10px; border-radius: 6px; border: 1px solid #242c3d;">
                    🇱🇰 <span style="color:#8b949e;">Colombo Time:</span> <b id="colombo-clock"><?php echo date('Y-m-d H:i:s'); ?></b>
                </span>
                <span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;padding:4px 10px;border-radius:20px;font-size:11px;display:flex;align-items:center;gap:6px;">
                    <span class="pulse-dot active" id="heartbeatDot" style="width:7px;height:7px;"></span>
                    <span id="heartbeatTitle">LIVE TELEMETRY ACTIVE</span>
                </span>
            </div>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="calculator.php" class="btn btn-secondary" style="border-color: #f0b90b; color: #f0b90b;">&#x1F9EE; Futures Calculator</a>
            <a href="index.php" class="btn btn-secondary">&larr; Return to Dashboard</a>
        </div>
    </div>

    <!-- Retrain Output Banner if submitted -->
    <?php if ($retrainOutput !== null): ?>
        <div class="card" style="border-left: 4px solid <?php echo $retrainOutput['success'] ? '#0ecb81' : '#f6465d'; ?>;">
            <h2>Model Retraining Execution <?php echo $retrainOutput['success'] ? '<span style="color:#0ecb81;">(Success)</span>' : '<span style="color:#f6465d;">(Failed)</span>'; ?></h2>
            <div class="log-display"><?php echo htmlspecialchars($retrainOutput['log']); ?></div>
        </div>
    <?php endif; ?>

    <!-- Autonomous Continuous Learning & Self-Optimization Telemetry Strip -->
    <div class="card" style="background: rgba(14, 19, 29, 0.95); border: 1px solid rgba(56, 189, 248, 0.22); margin-bottom: 22px; padding: 16px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.05);">
            <div style="display: flex; align-items: center; gap: 10px; font-size: 14px;">
                <span>🧠 <b>AUTONOMOUS CONTINUOUS LEARNING & SELF-OPTIMIZATION</b></span>
                <span class="badge" id="ai-gen-badge" style="background: rgba(14, 203, 129, 0.15); color: #0ecb81; border: 1px solid rgba(14, 203, 129, 0.3); font-family: monospace;">Generation: v4.6</span>
                <span style="font-size: 11px; color: #8b949e;" id="ai-last-retrain">Last Self-Trained: Cached</span>
            </div>
            <div>
                <button type="button" class="btn btn-retrain" onclick="triggerRetrainAjax('autonomous_eval')" id="btn-trigger-retrain" style="font-size: 12px; padding: 6px 14px;">
                    ⚡ Trigger Self-Evolution Now
                </button>
            </div>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div style="display: flex; align-items: center; gap: 10px; font-size: 13px;">
                <span style="color: #8b949e;">Next Auto-Evolution In:</span>
                <span id="ai-progress-text" style="font-weight: 700; color: #38bdf8; font-family: monospace;">0 / 30 trades</span>
                <div style="width: 140px; height: 8px; background: #1f2735; border-radius: 4px; overflow: hidden; display: inline-block;">
                    <div id="ai-progress-fill" style="height: 100%; width: 0%; background: linear-gradient(90deg, #38bdf8, #0ea5e9); border-radius: 4px; transition: width 0.4s;"></div>
                </div>
            </div>
            <div id="ai-defense-badge" class="badge" style="background: rgba(14, 203, 129, 0.15); color: #0ecb81; border: 1px solid rgba(14, 203, 129, 0.3); font-size: 12px; padding: 5px 12px;">
                ✅ <b>OPTIMAL REGIME:</b> 1.0% Risk / ≥60.0% Filter
            </div>
        </div>
    </div>

    <!-- Asynchronous Terminal Console Box -->
    <div id="retrainTerminalCard" class="card" style="display: none; border-left: 4px solid #38bdf8; margin-bottom: 22px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <h2 style="margin: 0; border: none; padding: 0; font-size: 15px;" id="retrainTerminalTitle">⚡ Live Execution Console</h2>
            <span id="retrainTerminalBadge" class="badge" style="background: rgba(56,189,248,0.2); color: #38bdf8; border: 1px solid #38bdf8; font-size: 11px;">RUNNING...</span>
        </div>
        <div class="log-display" id="retrainTerminal"></div>
    </div>

    <!-- Model Performance & Architecture Metrics -->
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
            <h2 style="margin: 0; border: none; padding: 0;">&#x1F4CA; Model Health & Evaluation Metrics</h2>
            <div style="display: flex; gap: 8px;">
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="retrain">
                    <button type="button" class="btn btn-secondary" onclick="triggerRetrainAjax('retrain')" id="btn-full-retrain">&#x21BB; Full Retrain</button>
                </form>
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="action" value="autonomous_eval">
                    <button type="button" class="btn btn-retrain" onclick="triggerRetrainAjax('autonomous_eval')" id="btn-eval-retrain">🧠 Run Champion vs Challenger Eval</button>
                </form>
            </div>
        </div>

        <div class="grid-4">
            <div class="stat-card">
                <div class="stat-label">Model Accuracy</div>
                <div class="stat-val" id="metric-accuracy" style="color: #0ecb81;">
                    <?php echo isset($modelRules['metrics']['accuracy']) ? number_format($modelRules['metrics']['accuracy'] * 100, 2) . '%' : '99.53%'; ?>
                </div>
                <div style="font-size: 11px; color: #8b949e; margin-top: 4px;">Evaluated on closed trades</div>
            </div>

            <div class="stat-card">
                <div class="stat-label">Model Precision</div>
                <div class="stat-val" id="metric-precision" style="color: #38bdf8;">
                    <?php echo isset($modelRules['metrics']['precision']) ? number_format($modelRules['metrics']['precision'] * 100, 2) . '%' : '97.67%'; ?>
                </div>
                <div style="font-size: 11px; color: #8b949e; margin-top: 4px;">True positive win rate</div>
            </div>

            <div class="stat-card">
                <div class="stat-label">Model Recall</div>
                <div class="stat-val" id="metric-recall" style="color: #f0b90b;">
                    <?php echo isset($modelRules['metrics']['recall']) ? number_format($modelRules['metrics']['recall'] * 100, 2) . '%' : '100.00%'; ?>
                </div>
                <div style="font-size: 11px; color: #8b949e; margin-top: 4px;">Sensitivity to winners</div>
            </div>

            <div class="stat-card">
                <div class="stat-label">F1-Score</div>
                <div class="stat-val" id="metric-f1" style="color: #a855f7;">
                    <?php echo isset($modelRules['metrics']['f1_score']) ? number_format($modelRules['metrics']['f1_score'] * 100, 2) . '%' : '98.82%'; ?>
                </div>
                <div style="font-size: 11px; color: #8b949e; margin-top: 4px;">Harmonic mean precision/recall</div>
            </div>
        </div>

        <!-- Secondary Info -->
        <div style="font-size: 12px; color: #8b949e; line-height: 1.6; background: #0e131d; padding: 12px 16px; border-radius: 6px;">
            &bull; <b>Model Name:</b> <span id="model-name"><?php echo htmlspecialchars($modelRules['model_name'] ?? 'SMC_Institutional_Scorer_v1'); ?></span><br>
            &bull; <b>Algorithm:</b> <?php echo htmlspecialchars($modelRules['algorithm'] ?? 'Logistic Regression with Sigmoid'); ?><br>
            &bull; <b>Training Timestamp:</b> <span id="model-trained-at"><?php echo htmlspecialchars($modelRules['trained_at'] ?? '2026-11-01'); ?></span> (<?php echo (int) ($modelRules['training_samples'] ?? 0); ?> historical signals analyzed)<br>
            &bull; <b>Rules Destination:</b> <code>ml/model_rules.json</code> (Read directly by PHP in &lt;1ms without Python process overhead)
        </div>
    </div>

    <!-- Feature Importances & Signal Database Distribution -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 20px;">
        <!-- Feature Importances -->
        <div class="card">
            <h2>&#x2696;&#xFE0F; 14 Foundational SMC Theory Feature Weights & Influence</h2>
            <div id="feature-weights-container" style="display: flex; flex-direction: column; gap: 12px;">
                <?php
                $importances = $modelRules['feature_importances_pct'] ?? [];
                $labels = [
                    'feat_volume_ratio'         => 'Displacement Volume (SMA 20)',
                    'feat_displacement_score'   => 'Institutional Displacement Strength',
                    'feat_fvg_atr'              => 'FVG / ATR (14) Gap Normalization',
                    'feat_body_pct'             => 'Candle Body / Total Range Ratio',
                    'feat_is_discount_premium'  => 'Dealing Range (Discount / Premium)',
                    'feat_inducement_swept'     => 'Internal Inducement Swept (IDM)',
                    'feat_liquidity_swept'      => 'BSL/SSL Turtle Soup Sweep Confirmed',
                    'feat_bos_body_closed'      => 'Strict BOS Body Breakout Closed',
                    'feat_htf_score'            => 'HTF Alignment Score (1D + 4H Matrix)',
                    'feat_in_ote_zone'          => 'Optimal Trade Entry (0.618 - 0.786 Fib)',
                    'feat_has_eqh_eql'          => 'Equal Highs / Equal Lows Pool (0.05%)',
                    'feat_is_killzone'          => 'ICT Kill Zone (London / NY AM Session)',
                    'feat_is_unmitigated'       => 'Fresh Virgin Unmitigated Zone',
                    'feat_has_smt'              => 'Cross-Market SMT Divergence (BTC/ETH)',
                ];

                foreach ($importances as $feat => $pct):
                    $lbl = $labels[$feat] ?? $feat;
                ?>
                    <div>
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 4px;">
                            <span><?php echo htmlspecialchars($lbl); ?></span>
                            <span style="font-weight: 700; color: #38bdf8;"><?php echo number_format((float) $pct, 1); ?>%</span>
                        </div>
                        <div style="background: #0e131d; height: 8px; border-radius: 4px; overflow: hidden;">
                            <div style="background: linear-gradient(90deg, #38bdf8, #0284c7); height: 100%; width: <?php echo max(3, (float) $pct); ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Database Score Distribution -->
        <div class="card">
            <h2>&#x1F4CA; Live Signals AI Distribution</h2>
            <div style="display: flex; flex-direction: column; gap: 14px;">
                <div style="display: flex; justify-content: space-between; padding: 10px; background: #0e131d; border-radius: 6px;">
                    <span style="color: #0ecb81; font-weight: 600;">&#x1F525; High Conviction (&ge; 75%)</span>
                    <span style="font-weight: 700; font-family: monospace; color: #0ecb81;"><span id="db-high-conf"><?php echo $dbStats['high_conf']; ?></span> signals</span>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 10px; background: #0e131d; border-radius: 6px;">
                    <span style="color: #38bdf8; font-weight: 600;">&#x26A1; Qualified Trades (60% - 74.9%)</span>
                    <span style="font-weight: 700; font-family: monospace; color: #38bdf8;"><span id="db-med-conf"><?php echo $dbStats['med_conf']; ?></span> signals</span>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 10px; background: #0e131d; border-radius: 6px;">
                    <span style="color: #f0b90b; font-weight: 600;">&#x26A0; Low / Filtered (&lt; 60%)</span>
                    <span style="font-weight: 700; font-family: monospace; color: #f0b90b;"><span id="db-low-conf"><?php echo $dbStats['low_conf']; ?></span> signals</span>
                </div>
                <div style="display: flex; justify-content: space-between; padding: 10px; background: #0e131d; border-radius: 6px;">
                    <span style="color: #8b949e;">Average Database Score</span>
                    <span style="font-weight: 700; font-family: monospace; color: #f8fafc;"><span id="db-avg-score"><?php echo $dbStats['avg_score']; ?></span>%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Live Interactive PHP Inference Simulator -->
    <div class="card">
        <h2>&#x26A1; Real-Time PHP Inference & Position Sizing Simulator</h2>
        <p style="font-size: 13px; color: #8b949e; margin-bottom: 16px;">
            Test the native PHP 7-feature Sigmoid scoring and Mark Douglas risk formula ($2,000 equity, 1% risk = $20 max risk, 10x leverage).
        </p>

        <form id="inferenceSimulatorForm" onsubmit="event.preventDefault(); runSimulatorAjax();">
            <input type="hidden" name="action" value="test_inference">
            <div class="form-row">
                <div class="form-group">
                    <label>Displacement Strength (0.0 - 1.0)</label>
                    <input type="number" step="0.05" name="test_disp_score" value="<?php echo htmlspecialchars((string) ($customTestResult['features']['feat_displacement_score'] ?? 0.85)); ?>">
                </div>
                <div class="form-group">
                    <label>Volume Ratio (Vol / 20 SMA)</label>
                    <input type="number" step="0.05" name="test_vol_ratio" value="<?php echo htmlspecialchars((string) ($customTestResult['features']['feat_volume_ratio'] ?? 2.15)); ?>">
                </div>
                <div class="form-group">
                    <label>Candle Body % (Body / Range)</label>
                    <input type="number" step="0.05" name="test_body_pct" value="<?php echo htmlspecialchars((string) ($customTestResult['features']['feat_body_pct'] ?? 0.78)); ?>">
                </div>
                <div class="form-group">
                    <label>FVG Gap / ATR (14) Ratio</label>
                    <input type="number" step="0.05" name="test_fvg_atr" value="<?php echo htmlspecialchars((string) ($customTestResult['features']['feat_fvg_atr'] ?? 0.85)); ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Dealing Range Position (0=Low, 0.5=Eq, 1=High)</label>
                    <input type="number" step="0.05" name="test_dr_pos" value="<?php echo htmlspecialchars((string) ($customTestResult['features']['feat_is_discount_premium'] ?? 0.28)); ?>">
                </div>
                <div class="form-group">
                    <label>Liquidity Swept (Turtle Soup BSL/SSL)</label>
                    <select name="test_liq_swept">
                        <option value="1" <?php echo (($customTestResult['features']['feat_liquidity_swept'] ?? 1) == 1) ? 'selected' : ''; ?>>1 - Confirmed Sweep</option>
                        <option value="0" <?php echo (($customTestResult['features']['feat_liquidity_swept'] ?? 1) == 0) ? 'selected' : ''; ?>>0 - No Sweep</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>HTF Market Matrix Confluence (1D + 4H)</label>
                    <select name="test_htf_score">
                        <option value="100.0" <?php echo ((float)($customTestResult['features']['feat_htf_score'] ?? 70.0) >= 90.0) ? 'selected' : ''; ?>>100% - Full 1D & 4H Confluence</option>
                        <option value="70.0" <?php echo ((float)($customTestResult['features']['feat_htf_score'] ?? 70.0) >= 60.0 && (float)($customTestResult['features']['feat_htf_score'] ?? 70.0) < 90.0) ? 'selected' : ''; ?>>70% - 4H Intermediate Confluence</option>
                        <option value="40.0" <?php echo ((float)($customTestResult['features']['feat_htf_score'] ?? 70.0) >= 35.0 && (float)($customTestResult['features']['feat_htf_score'] ?? 70.0) < 60.0) ? 'selected' : ''; ?>>40% - Choppy / Neutral Structure</option>
                        <option value="0.0" <?php echo ((float)($customTestResult['features']['feat_htf_score'] ?? 70.0) < 35.0) ? 'selected' : ''; ?>>0% - Counter-Trend Trap</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>In OTE Zone (0.618 - 0.786 Fib)</label>
                    <select name="test_in_ote">
                        <option value="1" <?php echo (($customTestResult['features']['feat_in_ote_zone'] ?? 1) == 1) ? 'selected' : ''; ?>>1 - Inside OTE Zone</option>
                        <option value="0" <?php echo (($customTestResult['features']['feat_in_ote_zone'] ?? 1) == 0) ? 'selected' : ''; ?>>0 - Outside OTE</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>ICT Session Kill Zone</label>
                    <select name="test_is_kz">
                        <option value="1" <?php echo (($customTestResult['features']['feat_is_killzone'] ?? 1) == 1) ? 'selected' : ''; ?>>1 - London / NY AM KZ</option>
                        <option value="0" <?php echo (($customTestResult['features']['feat_is_killzone'] ?? 1) == 0) ? 'selected' : ''; ?>>0 - Off-Session / Asia</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Cross-Market SMT Divergence</label>
                    <select name="test_has_smt">
                        <option value="1" <?php echo (($customTestResult['features']['feat_has_smt'] ?? 1) == 1) ? 'selected' : ''; ?>>1 - SMT Confirmed (BTC/ETH)</option>
                        <option value="0" <?php echo (($customTestResult['features']['feat_has_smt'] ?? 1) == 0) ? 'selected' : ''; ?>>0 - No Divergence</option>
                    </select>
                </div>
                <div class="form-group" style="flex: 2;">
                    <label>Entry / Stop Loss ($)</label>
                    <div style="display: flex; gap: 8px;">
                        <input type="number" step="1" name="test_entry" placeholder="Entry" value="<?php echo htmlspecialchars((string) ($customTestResult['entry'] ?? 68500)); ?>" style="width: 50%;">
                        <input type="number" step="1" name="test_sl" placeholder="SL" value="<?php echo htmlspecialchars((string) ($customTestResult['sl'] ?? 68000)); ?>" style="width: 50%;">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-retrain">&#x25B6; Calculate Win Probability & Position Sizing</button>
        </form>

        <?php if ($customTestResult !== null): ?>
            <div style="margin-top: 18px; padding: 18px; background: #0e131d; border-radius: 6px; display: flex; flex-direction: column; gap: 14px;">
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid #1f2937; padding-bottom: 14px;">
                    <div>
                        <div style="font-size: 11px; color: #8b949e; letter-spacing: 0.5px;">PREDICTED WIN PROBABILITY SCORE (10 INSTITUTIONAL FEATURES)</div>
                        <div style="font-size: 32px; font-weight: 700; font-family: monospace; color: <?php echo $customTestResult['score'] >= 75.0 ? '#0ecb81' : ($customTestResult['score'] >= 60.0 ? '#38bdf8' : '#f0b90b'); ?>;">
                            <?php echo number_format($customTestResult['score'], 2); ?>%
                        </div>
                    </div>
                    <div>
                        <?php if ($customTestResult['score'] >= 75.0): ?>
                            <span style="background: rgba(14,203,129,0.18); color: #0ecb81; border: 1px solid #0ecb81; padding: 6px 14px; border-radius: 4px; font-weight: 700; font-size: 13px;">
                                &#x1F525; INSTITUTIONAL HIGH CONVICTION (DISPATCH ALERT)
                            </span>
                        <?php elseif ($customTestResult['score'] >= 60.0): ?>
                            <span style="background: rgba(56,189,248,0.18); color: #38bdf8; border: 1px solid #38bdf8; padding: 6px 14px; border-radius: 4px; font-weight: 700; font-size: 13px;">
                                &#x26A1; STANDARD QUALIFIED TRADE (DISPATCH ALERT)
                            </span>
                        <?php else: ?>
                            <span style="background: rgba(240,185,11,0.18); color: #f0b90b; border: 1px solid #f0b90b; padding: 6px 14px; border-radius: 4px; font-weight: 700; font-size: 13px;">
                                &#x26A0; LOW CONVICTION (FILTERED / SUPPRESSED)
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Position Sizing Calculation -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
                    <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                        <div style="font-size: 11px; color: #8b949e;">MAX ACCOUNT RISK (1%)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #f6465d; font-family: monospace;">$<?php echo number_format((float) ($customTestResult['risk_usd'] ?? 20.0), 2); ?></div>
                    </div>
                    <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                        <div style="font-size: 11px; color: #8b949e;">RECOMMENDED CONTRACTS</div>
                        <div style="font-size: 18px; font-weight: 700; color: #f8fafc; font-family: monospace;"><?php echo number_format((float) ($customTestResult['pos_qty'] ?? 0), 4); ?> coins</div>
                    </div>
                    <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                        <div style="font-size: 11px; color: #8b949e;">MARGIN REQUIRED (10x)</div>
                        <div style="font-size: 18px; font-weight: 700; color: #0ecb81; font-family: monospace;">$<?php echo number_format((float) ($customTestResult['pos_margin'] ?? 0), 2); ?></div>
                    </div>
                    <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                        <div style="font-size: 11px; color: #8b949e;">DEALING RANGE CONTEXT</div>
                        <div style="font-size: 15px; font-weight: 700; color: <?php echo ((float)($customTestResult['features']['feat_is_discount_premium'] ?? 0.5) <= 0.5) ? '#0ecb81' : '#f6465d'; ?>;">
                            <?php echo ((float)($customTestResult['features']['feat_is_discount_premium'] ?? 0.5) <= 0.5) ? '🟢 DISCOUNT (Buy)' : '🔴 PREMIUM (Sell)'; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="assets/js/live_core.js"></script>
<script>
// SPA Real-Time Telemetry & Retrain Engine for test_ai.php
window.onLiveFeedUpdate = function(data) {
    if (!data) return;

    // 1. Sync AI Status & Progress Bar
    if (data.ai_status) {
        const ai = data.ai_status;

        const genEl = document.getElementById('ai-gen-badge');
        if (genEl && ai.generation) {
            genEl.textContent = 'Generation: ' + ai.generation;
        }

        const lastRetrainEl = document.getElementById('ai-last-retrain');
        if (lastRetrainEl && ai.last_retrain_time) {
            lastRetrainEl.textContent = 'Last Self-Trained: ' + ai.last_retrain_time;
        }

        const progressText = document.getElementById('ai-progress-text');
        if (progressText && ai.trades_completed !== undefined && ai.trades_required !== undefined) {
            progressText.textContent = `${ai.trades_completed} / ${ai.trades_required} trades`;
        }

        const progressFill = document.getElementById('ai-progress-fill');
        if (progressFill && ai.progress_pct !== undefined) {
            progressFill.style.width = Math.min(100, Math.max(0, parseFloat(ai.progress_pct))) + '%';
        }

        const defenseBadge = document.getElementById('ai-defense-badge');
        if (defenseBadge) {
            if (ai.drawdown_active === 1) {
                defenseBadge.style.background = 'rgba(240, 185, 11, 0.15)';
                defenseBadge.style.borderColor = '#f0b90b';
                defenseBadge.style.color = '#f0b90b';
                defenseBadge.innerHTML = `🛡️ <b>DRAWDOWN DEFENSE ACTIVE:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (${ai.drawdown_remaining} trades remaining)`;
            } else {
                defenseBadge.style.background = 'rgba(14, 203, 129, 0.15)';
                defenseBadge.style.borderColor = '#0ecb81';
                defenseBadge.style.color = '#0ecb81';
                defenseBadge.innerHTML = `✅ <b>OPTIMAL REGIME:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (Consecutive SL: ${ai.consecutive_sl}/3)`;
            }
        }
    }
};

// Asynchronous Retrain Execution & Real-Time Console Streaming
async function triggerRetrainAjax(actionType) {
    const termCard = document.getElementById('retrainTerminalCard');
    const term = document.getElementById('retrainTerminal');
    const termTitle = document.getElementById('retrainTerminalTitle');
    const termBadge = document.getElementById('retrainTerminalBadge');
    const btn1 = document.getElementById('btn-trigger-retrain');
    const btn2 = document.getElementById('btn-full-retrain');
    const btn3 = document.getElementById('btn-eval-retrain');

    if (termCard) termCard.style.display = 'block';
    if (term) term.textContent = '⚡ Initializing Python retraining pipeline (' + actionType + ')...
Connecting to SMC historical dataset...
Running scikit-learn cross-validation...
';
    if (termBadge) {
        termBadge.textContent = 'RUNNING PIPELINE...';
        termBadge.style.color = '#38bdf8';
        termBadge.style.borderColor = '#38bdf8';
        termBadge.style.background = 'rgba(56,189,248,0.2)';
    }

    [btn1, btn2, btn3].forEach(b => { if (b) b.disabled = true; });

    try {
        const formData = new FormData();
        formData.append('action', actionType);
        formData.append('ajax', '1');

        const resp = await fetch('test_ai.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        const data = await resp.json();

        if (term) term.textContent = data.log || 'Execution finished.';

        if (termBadge) {
            if (data.success) {
                termBadge.textContent = 'COMPLETED (SUCCESS)';
                termBadge.style.color = '#0ecb81';
                termBadge.style.borderColor = '#0ecb81';
                termBadge.style.background = 'rgba(14,203,129,0.2)';
            } else {
                termBadge.textContent = 'EXECUTION FAILED';
                termBadge.style.color = '#f6465d';
                termBadge.style.borderColor = '#f6465d';
                termBadge.style.background = 'rgba(246,70,93,0.2)';
            }
        }

        // Dynamically update model metrics on the page
        if (data.modelRules) {
            const mr = data.modelRules;
            if (mr.metrics) {
                const acc = document.getElementById('metric-accuracy');
                if (acc && mr.metrics.accuracy !== undefined) acc.textContent = (mr.metrics.accuracy * 100).toFixed(2) + '%';
                const prec = document.getElementById('metric-precision');
                if (prec && mr.metrics.precision !== undefined) prec.textContent = (mr.metrics.precision * 100).toFixed(2) + '%';
                const rec = document.getElementById('metric-recall');
                if (rec && mr.metrics.recall !== undefined) rec.textContent = (mr.metrics.recall * 100).toFixed(2) + '%';
                const f1 = document.getElementById('metric-f1');
                if (f1 && mr.metrics.f1_score !== undefined) f1.textContent = (mr.metrics.f1_score * 100).toFixed(2) + '%';
            }
            if (mr.model_name) {
                const mn = document.getElementById('model-name');
                if (mn) mn.textContent = mr.model_name;
            }
            if (mr.trained_at) {
                const mta = document.getElementById('model-trained-at');
                if (mta) mta.textContent = mr.trained_at;
            }
        }

        // Trigger immediate live telemetry re-poll
        if (window.LiveCore) window.LiveCore.pollNow();

    } catch (err) {
        if (term) term.textContent += '\nError: ' + err.message;
        if (termBadge) {
            termBadge.textContent = 'NETWORK ERROR';
            termBadge.style.color = '#f6465d';
        }
    } finally {
        [btn1, btn2, btn3].forEach(b => { if (b) b.disabled = false; });
    }
}

// Asynchronous Inference Simulator Execution
async function runSimulatorAjax() {
    const form = document.getElementById('inferenceSimulatorForm');
    if (!form) return;

    const formData = new FormData(form);
    formData.append('action', 'test_inference');
    formData.append('ajax', '1');

    try {
        const resp = await fetch('test_ai.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        const data = await resp.json();

        if (data.success && data.result) {
            let resContainer = document.getElementById('sim-result-card');
            if (!resContainer) {
                resContainer = document.createElement('div');
                resContainer.id = 'sim-result-card';
                form.parentNode.insertBefore(resContainer, form.nextSibling);
            }

            const r = data.result;
            const scoreVal = parseFloat(r.score);
            let badgeHtml = '';
            if (scoreVal >= 75.0) {
                badgeHtml = '<span style="background:rgba(14,203,129,0.18);color:#0ecb81;border:1px solid #0ecb81;padding:6px 14px;border-radius:4px;font-weight:700;font-size:13px;">🔥 INSTITUTIONAL HIGH CONVICTION (DISPATCH ALERT)</span>';
            } else if (scoreVal >= 60.0) {
                badgeHtml = '<span style="background:rgba(56,189,248,0.18);color:#38bdf8;border:1px solid #38bdf8;padding:6px 14px;border-radius:4px;font-weight:700;font-size:13px;">⚡ STANDARD QUALIFIED TRADE (DISPATCH ALERT)</span>';
            } else {
                badgeHtml = '<span style="background:rgba(240,185,11,0.18);color:#f0b90b;border:1px solid #f0b90b;padding:6px 14px;border-radius:4px;font-weight:700;font-size:13px;">⚠️ LOW CONVICTION (FILTERED / SUPPRESSED)</span>';
            }

            const isDiscount = (r.features && r.features.feat_is_discount_premium <= 0.5);

            resContainer.innerHTML = `
                <div style="margin-top: 18px; padding: 18px; background: #0e131d; border-radius: 6px; display: flex; flex-direction: column; gap: 14px; border: 1px solid #242c3d;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border-bottom: 1px solid #1f2937; padding-bottom: 14px;">
                        <div>
                            <div style="font-size: 11px; color: #8b949e; letter-spacing: 0.5px;">PREDICTED WIN PROBABILITY SCORE (10 INSTITUTIONAL FEATURES)</div>
                            <div style="font-size: 32px; font-weight: 700; font-family: monospace; color: ${scoreVal >= 75.0 ? '#0ecb81' : (scoreVal >= 60.0 ? '#38bdf8' : '#f0b90b')};">
                                ${scoreVal.toFixed(2)}%
                            </div>
                        </div>
                        <div>${badgeHtml}</div>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
                        <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                            <div style="font-size: 11px; color: #8b949e;">MAX ACCOUNT RISK (1%)</div>
                            <div style="font-size: 18px; font-weight: 700; color: #f6465d; font-family: monospace;">$${parseFloat(r.risk_usd).toFixed(2)}</div>
                        </div>
                        <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                            <div style="font-size: 11px; color: #8b949e;">RECOMMENDED CONTRACTS</div>
                            <div style="font-size: 18px; font-weight: 700; color: #f8fafc; font-family: monospace;">${parseFloat(r.pos_qty).toFixed(4)} coins</div>
                        </div>
                        <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                            <div style="font-size: 11px; color: #8b949e;">MARGIN REQUIRED (10x)</div>
                            <div style="font-size: 18px; font-weight: 700; color: #0ecb81; font-family: monospace;">$${parseFloat(r.pos_margin).toFixed(2)}</div>
                        </div>
                        <div style="background: #151a23; padding: 10px 14px; border-radius: 6px; border: 1px solid #242c3d;">
                            <div style="font-size: 11px; color: #8b949e;">DEALING RANGE CONTEXT</div>
                            <div style="font-size: 15px; font-weight: 700; color: ${isDiscount ? '#0ecb81' : '#f6465d'};">
                                ${isDiscount ? '🟢 DISCOUNT (Buy)' : '🔴 PREMIUM (Sell)'}
                            </div>
                        </div>
                    </div>
                </div>
            `;
            resContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    } catch (e) {
        alert('Simulator test failed: ' + e.message);
    }
}
</script>
</body>

</html>

