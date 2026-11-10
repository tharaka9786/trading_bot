<?php
$_GET = [];
ob_start();
require __DIR__ . '/../index.php';
$html = ob_get_clean();

echo "index.php rendered successfully! HTML length: " . strlen($html) . " bytes\n";
echo "Title check: " . (strpos($html, 'SMC') !== false ? 'Found SMC' : 'Not found') . "\n";

