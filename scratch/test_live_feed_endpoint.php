<?php
$_GET = []; // default clean view
ob_start();
require __DIR__ . '/../api/live_feed.php';
$json = ob_get_clean();

$data = json_decode($json, true);
echo "Status: " . ($data['status'] ?? 'err') . "\n";
echo "Response time: " . ($data['response_time_ms'] ?? '0') . "ms\n";
echo "Latest signals count: " . count($data['latest_signals'] ?? []) . "\n";

if (!empty($data['latest_signals'])) {
    echo "Sample signals in clean stream:\n";
    foreach (array_slice($data['latest_signals'], 0, 5) as $s) {
        echo "  #{$s['id']} | {$s['symbol']} | {$s['direction']} | {$s['status']} | {$s['outcome']} | AI: {$s['ai_confidence_score']}%\n";
    }
}

