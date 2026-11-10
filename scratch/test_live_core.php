<?php
$corePath = __DIR__ . '/../assets/js/live_core.js';
$content = file_get_contents($corePath);
echo "live_core.js length: " . strlen($content) . "\n";
echo "Newline type: " . (strpos($content, "\r\n") !== false ? "CRLF" : "LF") . "\n";

