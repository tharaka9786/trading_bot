<?php
$indexPath = __DIR__ . '/../index.php';
$content = file_get_contents($indexPath);

$checks = [
    'signal-card-accent' => '<div class="signal-card \' . ($dir === \'LONG\' ? \'card-long-accent\' : \'card-short-accent\') . \' \' . $cardHiddenClass . \'" data-id="\' . $id . \'" id="card-\' . $id . \'">',
    'compact-main-row' => '<tr data-id="\' . $id . \'" class="compact-main-row \' . $rowHiddenClass . \'" onclick="toggleCompactRowDetails(\' . $id . \', event)">',
    'card-search-hidden' => ".signal-card.signal-card-hidden,\r\n        .signal-card.signal-card-search-hidden {",
    'row-search-hidden' => ".signal-row-hidden,\r\n        .signal-row-search-hidden {",
    'signals-main-card' => '    <!-- Active Signals Card -->' . "\r\n" . '    <div class="card signals-main-card">',
    'toolbar-pairs-group' => '<div class="toolbar-pairs-group">',
    'pairFilterSelect' => '<select id="pairFilterSelect" class="filter-select"',
    'status-group' => '<div class="filter-group">' . "\r\n" . '                    <span class="filter-group-label">Status:</span>',
    'outcome-group' => '<div class="filter-group">' . "\r\n" . '                    <span class="filter-group-label">Outcome:</span>',
    'ai-group' => '<div class="filter-group">' . "\r\n" . '                    <span class="filter-group-label">AI Score:</span>',
];

foreach ($checks as $name => $needle) {
    $pos = strpos($content, $needle);
    echo "$name: " . ($pos !== false ? "FOUND at pos $pos" : "NOT FOUND") . "\n";
}

