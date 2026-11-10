<?php
$indexPath = __DIR__ . '/../index.php';
$content = file_get_contents($indexPath);

// 1. Anchor on signals card
$needle1 = "    <!-- Active Signals Card -->\r\n    <div class=\"card signals-main-card\">";
$replace1 = "    <!-- Active Signals Card -->\r\n    <div class=\"card signals-main-card\" id=\"signalsFeedSection\">";

// 2. CSS classes for hidden elements
$needle2a = ".signal-card.signal-card-hidden,\r\n        .signal-card.signal-card-search-hidden {";
$replace2a = ".signal-card.signal-card-hidden,\r\n        .signal-card.signal-card-search-hidden,\r\n        .signal-card.signal-card-filter-hidden {";

$needle2b = ".signal-row-hidden,\r\n        .signal-row-search-hidden {";
$replace2b = ".signal-row-hidden,\r\n        .signal-row-search-hidden,\r\n        .signal-row-filter-hidden {";

// 3. Attributes in renderSignalCardHtml
$needle3 = "        return '<div class=\"signal-card ' . (\$dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . \$cardHiddenClass . '\" data-id=\"' . \$id . '\" id=\"card-' . \$id . '\"><a id=\"signal-card-' . \$id . '\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>'";
$replace3 = "        \$pnlVal = isset(\$s['pnl_r']) ? (float)\$s['pnl_r'] : '';\r\n        return '<div class=\"signal-card ' . (\$dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . \$cardHiddenClass . '\" data-id=\"' . \$id . '\" data-symbol=\"' . htmlspecialchars(\$sym) . '\" data-direction=\"' . htmlspecialchars(\$dir) . '\" data-status=\"' . htmlspecialchars(\$status) . '\" data-outcome=\"' . htmlspecialchars(\$outcome) . '\" data-ai=\"' . htmlspecialchars(\$scoreVal) . '\" data-pnl=\"' . htmlspecialchars((string)\$pnlVal) . '\" id=\"card-' . \$id . '\"><a id=\"signal-card-' . \$id . '\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>'";

// 4. Attributes in renderCompactTableRowHtml
$needle4 = "        return '<tr data-id=\"' . \$id . '\" class=\"compact-main-row ' . \$rowHiddenClass . '\" onclick=\"toggleCompactRowDetails(' . \$id . ', event)\">';";
// Let's verify needle4 exact text in index.php
$needle4_actual = "        return '<tr data-id=\"' . \$id . '\" class=\"compact-main-row ' . \$rowHiddenClass . '\" onclick=\"toggleCompactRowDetails(' . \$id . ', event)\">'";
$replace4 = "        \$pnlVal = isset(\$s['pnl_r']) ? (float)\$s['pnl_r'] : '';\r\n        return '<tr data-id=\"' . \$id . '\" data-symbol=\"' . htmlspecialchars(\$sym) . '\" data-direction=\"' . htmlspecialchars(\$dir) . '\" data-status=\"' . htmlspecialchars(\$status) . '\" data-outcome=\"' . htmlspecialchars(\$outcome) . '\" data-ai=\"' . htmlspecialchars(\$scoreVal) . '\" data-pnl=\"' . htmlspecialchars((string)\$pnlVal) . '\" class=\"compact-main-row ' . \$rowHiddenClass . '\" onclick=\"toggleCompactRowDetails(' . \$id . ', event)\">'";

// 5. Toolbar Filters Block
$needle5_start = "                <div class=\"toolbar-pairs-group\">";
$needle5_end = "            </div>\r\n        </div>\r\n\r\n        <!-- Mode A: Responsive Trading Cards Grid -->";
$pos5_start = strpos($content, $needle5_start);
$pos5_end = strpos($content, $needle5_end, $pos5_start);

if ($pos5_start !== false && $pos5_end !== false) {
    echo "Found toolbar filter block: $pos5_start to $pos5_end (len: " . ($pos5_end - $pos5_start) . ")\n";
} else {
    echo "ERROR: Toolbar block not found\n";
}

$checks = [
    'needle1' => strpos($content, $needle1) !== false,
    'needle2a' => strpos($content, $needle2a) !== false,
    'needle2b' => strpos($content, $needle2b) !== false,
    'needle3' => strpos($content, $needle3) !== false,
    'needle4' => strpos($content, $needle4_actual) !== false,
];

print_r($checks);
