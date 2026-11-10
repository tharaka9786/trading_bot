<?php
$file = 'c:/wamp64/www/Trading_bot/engine/trade_evaluator.php';
$content = file_get_contents($file);

$target = <<<'PHP'
        $summary = [
            'timestamp'    => date('Y-m-d H:i:s'),
            'tickers_read' => 0,
            'pending'      => 0,
            'in_trade'     => 0,
            'triggered'    => 0,
            'tp1_hits'     => 0,
            'tp2_hits'     => 0,
            'sl_hits'      => 0,
            'invalidated'  => 0,
            'duration_ms'  => 0.0,
            'events'       => [],
        ];
PHP;

$replacement = <<<'PHP'
        $summary = [
            'timestamp'    => date('Y-m-d H:i:s'),
            'evaluated'    => 0,
            'resolved'     => 0,
            'net_pnl_r'    => 0.0,
            'tickers_read' => 0,
            'pending'      => 0,
            'in_trade'     => 0,
            'triggered'    => 0,
            'tp1_hits'     => 0,
            'tp2_hits'     => 0,
            'sl_hits'      => 0,
            'invalidated'  => 0,
            'duration_ms'  => 0.0,
            'duration_sec' => 0.0,
            'events'       => [],
        ];
PHP;

if (strpos($content, "\r\n") !== false) {
    $target = str_replace("\n", "\r\n", $target);
    $replacement = str_replace("\n", "\r\n", $replacement);
}

$newContent = str_replace($target, $replacement, $content);
file_put_contents($file, $newContent);
echo "trade_evaluator.php patched!\n";

