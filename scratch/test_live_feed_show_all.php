<?php
$_GET = ['show_all' => '1'];
ob_start();
require __DIR__ . '/../api/live_feed.php';
$json = ob_get_clean();

$data = json_decode($json, true);
echo "Show all latest signals count: " . count($data['latest_signals'] ?? []) . "\n";
if (!empty($data['latest_signals'])) {
    echo "First signal in show_all stream:\n";
    $s = $data['latest_signals'][0];
    echo "  #{$s['id']} | {$s['symbol']} | {$s['direction']} | {$s['status']} | AI: {$s['ai_confidence_score']}%\n";
}

