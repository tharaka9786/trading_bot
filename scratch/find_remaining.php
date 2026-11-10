<?php
$src = file_get_contents('C:/wamp64/www/Trading_bot/engine/smc_detector.php');
$lines = explode("\n", str_replace("\r\n", "\n", $src));
$found = [];
foreach ($lines as $i => $line) {
    if (strpos($line, '$tp1 = round($entryPrice') !== false) {
        // Get context: show 10 lines before for entry_zone info
        $ctx = [];
        for ($k = max(0, $i - 15); $k <= $i + 2; $k++) {
            if (strpos($lines[$k], 'entry_zone') !== false || strpos($lines[$k], 'signal_type') !== false ||
                strpos($lines[$k], 'entryZone') !== false) {
                $ctx[] = "  L" . ($k+1) . ": " . trim($lines[$k]);
            }
        }
        echo "=== Line " . ($i+1) . " ===\n";
        echo implode("\n", $ctx) . "\n";
        echo "  >>> " . trim($line) . "\n\n";
    }
}

