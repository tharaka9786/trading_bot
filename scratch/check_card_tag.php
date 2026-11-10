<?php
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/Trading_bot/index.php';

ob_start();
include __DIR__ . '/../index.php';
$html = ob_get_clean();

if (preg_match('/<div[^>]*class="signal-card[^"]*"[^>]*>/', $html, $matches)) {
    echo "Found card tag: " . $matches[0] . "\n";
} else {
    echo "No card tag found.\n";
}

