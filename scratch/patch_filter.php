<?php
// Scratch inspector
$indexPath = __DIR__ . '/../index.php';
$content = file_get_contents($indexPath);
echo "index.php length: " . strlen($content) . "\n";
echo "Newline type: " . (strpos($content, "\r\n") !== false ? "CRLF" : "LF") . "\n";

