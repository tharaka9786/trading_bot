<?php
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/Trading_bot/index.php';

ob_start();
include __DIR__ . '/../index.php';
$html = ob_get_clean();

if (preg_match('/<tr[^>]*class="compact-main-row[^"]*"[^>]*>/', $html, $matches)) {
    echo "Found row tag: " . $matches[0] . "\n";
} else {
    echo "No row tag found.\n";
}

