<?php
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/Trading_bot/index.php';

ob_start();
include __DIR__ . '/../index.php';
$html = ob_get_clean();

echo "Rendered HTML length: " . strlen($html) . " bytes\n";

$checks = [
    'signalsFeedSection' => strpos($html, 'id="signalsFeedSection"') !== false,
    'pairFilters' => strpos($html, 'id="pairFilters"') !== false,
    'statusFilters' => strpos($html, 'id="statusFilters"') !== false,
    'outcomeFilters' => strpos($html, 'id="outcomeFilters"') !== false,
    'aiFilters' => strpos($html, 'id="aiFilters"') !== false,
    'empty-cards-placeholder' => strpos($html, 'id="empty-cards-placeholder"') !== false,
    'empty-signals-row' => strpos($html, 'id="empty-signals-row"') !== false,
    'data-filter-type="status"' => strpos($html, 'data-filter-type="status"') !== false,
    'data-filter-type="outcome"' => strpos($html, 'data-filter-type="outcome"') !== false,
    'data-filter-type="ai"' => strpos($html, 'data-filter-type="ai"') !== false,
    'data-filter-type="symbol"' => strpos($html, 'data-filter-type="symbol"') !== false,
    'signal-card data-symbol' => preg_match('/class="signal-card[^"]*"\s+data-id="\d+"\s+data-symbol="[A-Z0-9]+"/i', $html) === 1,
    'compact-main-row data-symbol' => preg_match('/class="compact-main-row[^"]*"\s+data-id="\d+"\s+data-symbol="[A-Z0-9]+"/i', $html) === 1,
    'LiveFilterController' => strpos($html, 'LiveFilterController') !== false
];

foreach ($checks as $name => $passed) {
    echo "$name: " . ($passed ? "PASS" : "FAIL") . "\n";
}

