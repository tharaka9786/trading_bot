<?php
// Script to apply updates to index.php and assets/js/live_core.js
$baseDir = dirname(__DIR__);
$indexPath = $baseDir . '/index.php';
$corePath = $baseDir . '/assets/js/live_core.js';

// 1. Backups
copy($indexPath, $indexPath . '.bak_filter');
copy($corePath, $corePath . '.bak_filter');

echo "Backups created successfully.\n";

$index = file_get_contents($indexPath);
$core = file_get_contents($corePath);

// =========================================================================
// A. UPDATE INDEX.PHP
// =========================================================================

// 1. Add id="signalsFeedSection"
$index = str_replace(
    "    <!-- Active Signals Card -->\r\n    <div class=\"card signals-main-card\">",
    "    <!-- Active Signals Card -->\r\n    <div class=\"card signals-main-card\" id=\"signalsFeedSection\">",
    $index
);

// 2. Add .signal-card-filter-hidden and .signal-row-filter-hidden
$index = str_replace(
    ".signal-card.signal-card-hidden,\r\n        .signal-card.signal-card-search-hidden {",
    ".signal-card.signal-card-hidden,\r\n        .signal-card.signal-card-search-hidden,\r\n        .signal-card.signal-card-filter-hidden {",
    $index
);
$index = str_replace(
    ".signal-row-hidden,\r\n        .signal-row-search-hidden {",
    ".signal-row-hidden,\r\n        .signal-row-search-hidden,\r\n        .signal-row-filter-hidden {",
    $index
);

// 3. Update renderSignalCardHtml attributes
$targetCard = "        return '<div class=\"signal-card ' . (\$dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . \$cardHiddenClass . '\" data-id=\"' . \$id . '\" id=\"card-' . \$id . '\"><a id=\"signal-card-' . \$id . '\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>'";
$replaceCard = "        \$pnlVal = isset(\$s['pnl_r']) ? (float)\$s['pnl_r'] : '';\r\n        return '<div class=\"signal-card ' . (\$dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . \$cardHiddenClass . '\" data-id=\"' . \$id . '\" data-symbol=\"' . htmlspecialchars(\$sym) . '\" data-direction=\"' . htmlspecialchars(\$dir) . '\" data-status=\"' . htmlspecialchars(\$status) . '\" data-outcome=\"' . htmlspecialchars(\$outcome) . '\" data-ai=\"' . htmlspecialchars(\$scoreVal) . '\" data-pnl=\"' . htmlspecialchars((string)\$pnlVal) . '\" id=\"card-' . \$id . '\"><a id=\"signal-card-' . \$id . '\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>'";
$index = str_replace($targetCard, $replaceCard, $index);

// 4. Update renderCompactTableRowHtml attributes
$targetRow = "        return '<tr data-id=\"' . \$id . '\" class=\"compact-main-row ' . \$rowHiddenClass . '\" onclick=\"toggleCompactRowDetails(' . \$id . ', event)\">'";
$replaceRow = "        \$pnlVal = isset(\$s['pnl_r']) ? (float)\$s['pnl_r'] : '';\r\n        return '<tr data-id=\"' . \$id . '\" data-symbol=\"' . htmlspecialchars(\$sym) . '\" data-direction=\"' . htmlspecialchars(\$dir) . '\" data-status=\"' . htmlspecialchars(\$status) . '\" data-outcome=\"' . htmlspecialchars(\$outcome) . '\" data-ai=\"' . htmlspecialchars(\$scoreVal) . '\" data-pnl=\"' . htmlspecialchars((string)\$pnlVal) . '\" class=\"compact-main-row ' . \$rowHiddenClass . '\" onclick=\"toggleCompactRowDetails(' . \$id . ', event)\">'";
$index = str_replace($targetRow, $replaceRow, $index);

// 5. Update Toolbar Filter Groups
$targetToolbar = <<<'EOT'
                <div class="toolbar-pairs-group">
                    <span class="filter-group-label">Pair:</span>
                    <a href="index.php?symbol=ALL&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ALL' ? 'active' : ''; ?>">All</a>
                    <a href="index.php?symbol=BTCUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'BTCUSDT' ? 'active' : ''; ?>">BTC</a>
                    <a href="index.php?symbol=ETHUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ETHUSDT' ? 'active' : ''; ?>">ETH</a>
                    <a href="index.php?symbol=SOLUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'SOLUSDT' ? 'active' : ''; ?>">SOL</a>

                    <select id="pairFilterSelect" class="filter-select" 
                            onchange="if(this.value) window.location.href='index.php?symbol=' + encodeURIComponent(this.value) + '&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>';">
                        <option value="">More Pairs (14) ▾</option>
                        <?php 
                        $otherPairs = array_diff($activeTradingPairs, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']);
                        foreach ($otherPairs as $p): 
                            $shortName = str_replace('USDT', '', $p);
                        ?>
                            <option value="<?php echo $p; ?>" <?php echo $filterSymbol === $p ? 'selected' : ''; ?>>
                                ⚡ <?php echo $shortName; ?> (<?php echo $p; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <?php if ($filterSymbol !== 'ALL' && !in_array($filterSymbol, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'], true)): ?>
                        <span class="filter-pill active pill-highlight">
                            ⚡ <?php echo str_replace('USDT', '', $filterSymbol); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="toolbar-filters-row">
                <div class="filter-group">
                    <span class="filter-group-label">Status:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=ALL&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'ALL' ? 'active' : ''; ?>">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=PENDING&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'PENDING' ? 'active' : ''; ?>">Pending</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=TRIGGERED&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'TRIGGERED' ? 'active' : ''; ?>">Triggered</a>
                </div>

                <div class="filter-group">
                    <span class="filter-group-label">Outcome:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ALL&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterOutcome === 'ALL' ? 'active' : ''; ?>">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=WINNERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-winner <?php echo $filterOutcome === 'WINNERS' ? 'active' : ''; ?>">Winners (+R)</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ACTIVE&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-active-trade <?php echo $filterOutcome === 'ACTIVE' ? 'active' : ''; ?>">In Trade</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=LOSERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-loser <?php echo $filterOutcome === 'LOSERS' ? 'active' : ''; ?>">Losses (SL)</a>
                </div>

                <div class="filter-group">
                    <span class="filter-group-label">AI Score:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=ALL" 
                       class="filter-pill <?php echo $filterAi === 'ALL' ? 'active' : ''; ?>">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=HIGH" 
                       class="filter-pill pill-ai-high <?php echo $filterAi === 'HIGH' ? 'active' : ''; ?>">🔥 ≥75%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=QUALIFIED" 
                       class="filter-pill pill-ai-mod <?php echo $filterAi === 'QUALIFIED' ? 'active' : ''; ?>">⚡ ≥60%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=LOW" 
                       class="filter-pill pill-ai-low <?php echo $filterAi === 'LOW' ? 'active' : ''; ?>">&lt;60%</a>
                </div>
            </div>
EOT;

$replaceToolbar = <<<'EOT'
                <div class="toolbar-pairs-group" id="pairFilters">
                    <span class="filter-group-label">Pair:</span>
                    <a href="index.php?symbol=ALL&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ALL' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=BTCUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'BTCUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="BTCUSDT">BTC</a>
                    <a href="index.php?symbol=ETHUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'ETHUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="ETHUSDT">ETH</a>
                    <a href="index.php?symbol=SOLUSDT&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterSymbol === 'SOLUSDT' ? 'active' : ''; ?>" data-filter-type="symbol" data-filter-value="SOLUSDT">SOL</a>

                    <select id="pairFilterSelect" class="filter-select">
                        <option value="">More Pairs (14) ▾</option>
                        <?php 
                        $otherPairs = array_diff($activeTradingPairs, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT']);
                        foreach ($otherPairs as $p): 
                            $shortName = str_replace('USDT', '', $p);
                        ?>
                            <option value="<?php echo $p; ?>" <?php echo $filterSymbol === $p ? 'selected' : ''; ?>>
                                ⚡ <?php echo $shortName; ?> (<?php echo $p; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <span id="activeOtherPairBadge" class="filter-pill active pill-highlight" style="<?php echo ($filterSymbol !== 'ALL' && !in_array($filterSymbol, ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'], true)) ? '' : 'display:none;'; ?>">
                        ⚡ <span id="activeOtherPairText"><?php echo str_replace('USDT', '', $filterSymbol); ?></span>
                    </span>
                </div>
            </div>

            <div class="toolbar-filters-row">
                <div class="filter-group" id="statusFilters">
                    <span class="filter-group-label">Status:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=ALL&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'ALL' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=PENDING&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'PENDING' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="PENDING">Pending</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=TRIGGERED&outcome=<?php echo urlencode($filterOutcome); ?>&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterStatus === 'TRIGGERED' ? 'active' : ''; ?>" data-filter-type="status" data-filter-value="TRIGGERED">Triggered</a>
                </div>

                <div class="filter-group" id="outcomeFilters">
                    <span class="filter-group-label">Outcome:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ALL&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill <?php echo $filterOutcome === 'ALL' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=WINNERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-winner <?php echo $filterOutcome === 'WINNERS' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="WINNERS">Winners (+R)</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=ACTIVE&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-active-trade <?php echo $filterOutcome === 'ACTIVE' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="ACTIVE">In Trade</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=LOSERS&ai=<?php echo urlencode($filterAi); ?>" 
                       class="filter-pill pill-loser <?php echo $filterOutcome === 'LOSERS' ? 'active' : ''; ?>" data-filter-type="outcome" data-filter-value="LOSERS">Losses (SL)</a>
                </div>

                <div class="filter-group" id="aiFilters">
                    <span class="filter-group-label">AI Score:</span>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=ALL" 
                       class="filter-pill <?php echo $filterAi === 'ALL' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="ALL">All</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=HIGH" 
                       class="filter-pill pill-ai-high <?php echo $filterAi === 'HIGH' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="HIGH">🔥 ≥75%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=QUALIFIED" 
                       class="filter-pill pill-ai-mod <?php echo $filterAi === 'QUALIFIED' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="QUALIFIED">⚡ ≥60%</a>
                    <a href="index.php?symbol=<?php echo urlencode($filterSymbol); ?>&status=<?php echo urlencode($filterStatus); ?>&outcome=<?php echo urlencode($filterOutcome); ?>&ai=LOW" 
                       class="filter-pill pill-ai-low <?php echo $filterAi === 'LOW' ? 'active' : ''; ?>" data-filter-type="ai" data-filter-value="LOW">&lt;60%</a>
                </div>
            </div>
EOT;

// Normalize CRLF in both strings before replace
$targetToolbar = str_replace("\r\n", "\n", $targetToolbar);
$replaceToolbar = str_replace("\r\n", "\n", $replaceToolbar);
$indexNormalized = str_replace("\r\n", "\n", $index);

if (strpos($indexNormalized, $targetToolbar) !== false) {
    $indexNormalized = str_replace($targetToolbar, $replaceToolbar, $indexNormalized);
    echo "Replaced Toolbar Filters.\n";
} else {
    echo "ERROR: targetToolbar not found in indexNormalized!\n";
}

// 6. Empty Placeholders
$targetEmptyCards = <<<'EOT'
                <?php if (empty($signals)): ?>
                    <div id="empty-cards-placeholder" class="empty-signals-box">
                        <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                        <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById('btn-run-scan')?.click();">&#x26A1; Click to Scan Market Now</button>
                    </div>
                <?php else: ?>
                    <?php foreach ($signals as $idx => $s): ?>
                        <?php echo renderSignalCardHtml($s, $idx); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
EOT;

$replaceEmptyCards = <<<'EOT'
                <div id="empty-cards-placeholder" class="empty-signals-box" style="<?php echo empty($signals) ? '' : 'display: none;'; ?>">
                    <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                    <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById('btn-run-scan')?.click();">&#x26A1; Click to Scan Market Now</button>
                </div>
                <?php if (!empty($signals)): ?>
                    <?php foreach ($signals as $idx => $s): ?>
                        <?php echo renderSignalCardHtml($s, $idx); ?>
                    <?php endforeach; ?>
                <?php endif; ?>
EOT;

$targetEmptyRows = <<<'EOT'
                        <?php if (empty($signals)): ?>
                            <tr id="empty-signals-row">
                                <td colspan="6" style="text-align: center; padding: 40px 20px; color: #8b949e;">
                                    <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($signals as $idx => $s): ?>
                                <?php echo renderCompactTableRowHtml($s, $idx); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
EOT;

$replaceEmptyRows = <<<'EOT'
                        <tr id="empty-signals-row" style="<?php echo empty($signals) ? '' : 'display: none;'; ?>">
                            <td colspan="6" style="text-align: center; padding: 40px 20px; color: #8b949e;">
                                <div style="font-size: 16px; margin-bottom: 8px;">No signals matching the selected criteria.</div>
                                <button type="button" class="btn btn-scan btn-run-scan-trigger" onclick="document.getElementById('btn-run-scan')?.click();">&#x26A1; Click to Scan Market Now</button>
                            </td>
                        </tr>
                        <?php if (!empty($signals)): ?>
                            <?php foreach ($signals as $idx => $s): ?>
                                <?php echo renderCompactTableRowHtml($s, $idx); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
EOT;

$targetEmptyCards = str_replace("\r\n", "\n", $targetEmptyCards);
$replaceEmptyCards = str_replace("\r\n", "\n", $replaceEmptyCards);
$targetEmptyRows = str_replace("\r\n", "\n", $targetEmptyRows);
$replaceEmptyRows = str_replace("\r\n", "\n", $replaceEmptyRows);

if (strpos($indexNormalized, $targetEmptyCards) !== false) {
    $indexNormalized = str_replace($targetEmptyCards, $replaceEmptyCards, $indexNormalized);
    echo "Replaced Empty Cards Placeholder.\n";
} else {
    echo "ERROR: targetEmptyCards not found!\n";
}

if (strpos($indexNormalized, $targetEmptyRows) !== false) {
    $indexNormalized = str_replace($targetEmptyRows, $replaceEmptyRows, $indexNormalized);
    echo "Replaced Empty Rows Placeholder.\n";
} else {
    echo "ERROR: targetEmptyRows not found!\n";
}

// 7. Update JS createSignalCard and createSignalRow attributes
$targetCardJs = "        card.setAttribute('data-id', s.id);\n        card.id = 'card-' + s.id;";
$replaceCardJs = "        card.setAttribute('data-id', s.id);\n        card.setAttribute('data-symbol', s.symbol || '');\n        card.setAttribute('data-direction', s.direction || 'LONG');\n        card.setAttribute('data-status', s.status || 'PENDING');\n        card.setAttribute('data-outcome', s.outcome || 'NONE');\n        card.setAttribute('data-ai', (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) ? s.ai_confidence_score : '');\n        card.setAttribute('data-pnl', (s.pnl_r !== null && s.pnl_r !== undefined) ? s.pnl_r : '');\n        card.id = 'card-' + s.id;";

$targetRowJs = "        tr.setAttribute('data-id', s.id);\n        tr.className = 'compact-main-row new-row-flash';";
$replaceRowJs = "        tr.setAttribute('data-id', s.id);\n        tr.setAttribute('data-symbol', s.symbol || '');\n        tr.setAttribute('data-direction', s.direction || 'LONG');\n        tr.setAttribute('data-status', s.status || 'PENDING');\n        tr.setAttribute('data-outcome', s.outcome || 'NONE');\n        tr.setAttribute('data-ai', (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) ? s.ai_confidence_score : '');\n        tr.setAttribute('data-pnl', (s.pnl_r !== null && s.pnl_r !== undefined) ? s.pnl_r : '');\n        tr.className = 'compact-main-row new-row-flash';";

if (strpos($indexNormalized, $targetCardJs) !== false) {
    $indexNormalized = str_replace($targetCardJs, $replaceCardJs, $indexNormalized);
    echo "Replaced Card JS attributes.\n";
} else {
    echo "ERROR: targetCardJs not found!\n";
}

if (strpos($indexNormalized, $targetRowJs) !== false) {
    $indexNormalized = str_replace($targetRowJs, $replaceRowJs, $indexNormalized);
    echo "Replaced Row JS attributes.\n";
} else {
    echo "ERROR: targetRowJs not found!\n";
}

// 8. In index.php JS: connect to window.LiveFilterController
$targetFiltersConfig = <<<'EOT'
    // 2. Active Filters Configuration
    const filterSymbol = "<?php echo $filterSymbol; ?>";
    const filterStatus = "<?php echo $filterStatus; ?>";
    const filterOutcome = "<?php echo $filterOutcome; ?>";
    const filterAi = "<?php echo $filterAi; ?>";
    const minAiConf = <?php echo (float) $minAiConfidence; ?>;
EOT;

$replaceFiltersConfig = <<<'EOT'
    // 2. Active Filters Configuration
    window.currentFilterSymbol = "<?php echo $filterSymbol; ?>";
    window.currentFilterStatus = "<?php echo $filterStatus; ?>";
    window.currentFilterOutcome = "<?php echo $filterOutcome; ?>";
    window.currentFilterAi = "<?php echo $filterAi; ?>";
    const minAiConf = <?php echo (float) $minAiConfidence; ?>;
    if (window.LiveFilterController && typeof window.LiveFilterController.setMinAiScore === 'function') {
        window.LiveFilterController.setMinAiScore(minAiConf);
    }
EOT;

$targetFiltersConfig = str_replace("\r\n", "\n", $targetFiltersConfig);
$replaceFiltersConfig = str_replace("\r\n", "\n", $replaceFiltersConfig);

if (strpos($indexNormalized, $targetFiltersConfig) !== false) {
    $indexNormalized = str_replace($targetFiltersConfig, $replaceFiltersConfig, $indexNormalized);
    echo "Replaced JS filters configuration.\n";
} else {
    echo "ERROR: targetFiltersConfig not found!\n";
}

// 9. In index.php: delegate updateTableVisibility and applySearchFilter to LiveFilterController
$targetVisibilityFuncs = <<<'EOT'
    function applySearchFilter() {
        const query = currentSearchQuery.trim().toLowerCase();
        const cardsGrid = document.getElementById('signalsCardsGrid');
        const tbody = document.getElementById('signalsTableBody');

        const cards = cardsGrid ? Array.from(cardsGrid.querySelectorAll('.signal-card')) : [];
        const rows = tbody ? Array.from(tbody.querySelectorAll('tr[data-id]')) : [];

        let matchCount = 0;

        cards.forEach(function(card, idx) {
            const text = (card.textContent || '').toLowerCase();
            const matches = !query || text.indexOf(query) !== -1;
            if (matches) {
                matchCount++;
                card.classList.remove('signal-card-search-hidden');
                if (query) {
                    card.classList.remove('signal-card-hidden');
                } else {
                    if (idx < visibleLimit) card.classList.remove('signal-card-hidden');
                    else card.classList.add('signal-card-hidden');
                }
            } else {
                card.classList.add('signal-card-search-hidden');
            }
        });

        rows.forEach(function(row, idx) {
            const sid = row.getAttribute('data-id');
            const detailsRow = document.getElementById('details-row-' + sid);
            const text = ((row.textContent || '') + ' ' + (detailsRow ? detailsRow.textContent || '' : '')).toLowerCase();
            const matches = !query || text.indexOf(query) !== -1;
            if (matches) {
                row.classList.remove('signal-row-search-hidden');
                if (query) {
                    row.classList.remove('signal-row-hidden');
                } else {
                    if (idx < visibleLimit) row.classList.remove('signal-row-hidden');
                    else {
                        row.classList.add('signal-row-hidden');
                        if (detailsRow) detailsRow.style.display = 'none';
                    }
                }
            } else {
                row.classList.add('signal-row-search-hidden');
                if (detailsRow) detailsRow.style.display = 'none';
            }
        });

        const displayedCountEl = document.getElementById('displayed-count');
        const totalCountEl = document.getElementById('total-table-count');
        const remainingCountEl = document.getElementById('remaining-count');
        const showAllCountEl = document.getElementById('btn-show-all-count');

        const totalItems = Math.max(cards.length, rows.length);
        if (displayedCountEl) displayedCountEl.textContent = query ? matchCount : Math.min(visibleLimit, totalItems);
        if (totalCountEl) totalCountEl.textContent = totalItems;
        if (showAllCountEl) showAllCountEl.textContent = totalItems;

        const clearBtn = document.getElementById('clearSearchBtn');
        if (clearBtn) clearBtn.style.display = query ? 'inline-flex' : 'none';

        const container = document.getElementById('see-more-container');
        if (container) {
            if (query) container.style.display = 'none';
            else container.style.display = totalItems > 5 ? 'flex' : 'none';
        }
    }

    function updateTableVisibility() {
        if (currentSearchQuery.trim()) {
            applySearchFilter();
            return;
        }

        const cardsGrid = document.getElementById('signalsCardsGrid');
        const tbody = document.getElementById('signalsTableBody');

        const cards = cardsGrid ? Array.from(cardsGrid.querySelectorAll('.signal-card')) : [];
        const rows = tbody ? Array.from(tbody.querySelectorAll('tr[data-id]')) : [];
        const totalItems = Math.max(cards.length, rows.length);

        // Update Cards visibility
        cards.forEach(function(card, idx) {
            card.classList.remove('signal-card-search-hidden');
            if (idx < visibleLimit) card.classList.remove('signal-card-hidden');
            else card.classList.add('signal-card-hidden');
        });

        // Update Rows visibility
        rows.forEach(function(row, idx) {
            row.classList.remove('signal-row-search-hidden');
            const sid = row.getAttribute('data-id');
            const detailsRow = document.getElementById('details-row-' + sid);
            if (idx < visibleLimit) {
                row.classList.remove('signal-row-hidden');
            } else {
                row.classList.add('signal-row-hidden');
                if (detailsRow) detailsRow.style.display = 'none';
            }
        });

        const currentlyDisplayed = Math.min(visibleLimit, totalItems);
        const remaining = Math.max(0, totalItems - currentlyDisplayed);

        const displayedCountEl = document.getElementById('displayed-count');
        const totalCountEl = document.getElementById('total-table-count');
        const remainingCountEl = document.getElementById('remaining-count');
        const showAllCountEl = document.getElementById('btn-show-all-count');

        if (displayedCountEl) displayedCountEl.textContent = currentlyDisplayed;
        if (totalCountEl) totalCountEl.textContent = totalItems;
        if (showAllCountEl) showAllCountEl.textContent = totalItems;

        const container = document.getElementById('see-more-container');
        const btnSeeMore = document.getElementById('btn-see-more');
        const btnShowAll = document.getElementById('btn-show-all');
        const btnCollapse = document.getElementById('btn-collapse');

        if (!container || !btnSeeMore) return;

        if (totalItems <= 5) {
            container.style.display = 'none';
        } else {
            container.style.display = 'flex';

            if (remaining > 0) {
                btnSeeMore.disabled = false;
                btnSeeMore.innerHTML = `⬇️ See More Setups (+5) <span class="badge bg-dark ms-2" id="remaining-count">${remaining} remaining</span>`;
                if (btnShowAll) btnShowAll.style.display = 'inline-flex';
            } else {
                btnSeeMore.disabled = false;
                btnSeeMore.innerHTML = `⬆️ Collapse to Top 5 <span class="badge bg-dark ms-2" id="remaining-count">All ${totalItems} Shown</span>`;
                if (btnShowAll) btnShowAll.style.display = 'none';
            }

            if (btnCollapse) {
                btnCollapse.style.display = (visibleLimit > 5) ? 'inline-flex' : 'none';
            }
        }
    }
EOT;

$replaceVisibilityFuncs = <<<'EOT'
    function applySearchFilter() {
        if (window.LiveFilterController && typeof window.LiveFilterController.apply === 'function') {
            window.LiveFilterController.apply();
        }
    }

    function updateTableVisibility() {
        if (window.LiveFilterController && typeof window.LiveFilterController.apply === 'function') {
            window.LiveFilterController.apply();
        }
    }
EOT;

$targetVisibilityFuncs = str_replace("\r\n", "\n", $targetVisibilityFuncs);
$replaceVisibilityFuncs = str_replace("\r\n", "\n", $replaceVisibilityFuncs);

if (strpos($indexNormalized, $targetVisibilityFuncs) !== false) {
    $indexNormalized = str_replace($targetVisibilityFuncs, $replaceVisibilityFuncs, $indexNormalized);
    echo "Replaced applySearchFilter and updateTableVisibility with LiveFilterController delegation.\n";
} else {
    echo "ERROR: targetVisibilityFuncs not found!\n";
}

// Re-convert index to CRLF
$newIndexContent = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $indexNormalized));
file_put_contents($indexPath, $newIndexContent);
echo "Wrote updated index.php successfully.\n";

// =========================================================================
// B. UPDATE ASSETS/JS/LIVE_CORE.JS
// =========================================================================

$filterEngineJs = <<<'EOT'

    // =========================================================================
    // 7B. Seamless In-Place Feed Filter & Scroll Management Engine
    // =========================================================================
    const activeFilters = {
        symbol: 'ALL',
        status: 'ALL',
        outcome: 'ALL',
        ai: 'ALL'
    };

    let minAiScore = 60.0;
    window.feedVisibleLimit = window.feedVisibleLimit || 5;
    window.currentSearchQuery = window.currentSearchQuery || '';

    // Failsafe Scroll Position Retention Across Page Reloads
    window.addEventListener('beforeunload', function() {
        try {
            sessionStorage.setItem('smc_feed_scroll_y', String(window.scrollY));
        } catch (e) {}
    });

    function restoreSavedScroll() {
        try {
            const savedScroll = sessionStorage.getItem('smc_feed_scroll_y');
            if (savedScroll !== null) {
                const targetY = parseInt(savedScroll, 10);
                if (!isNaN(targetY) && targetY > 0) {
                    window.scrollTo({ top: targetY, behavior: 'instant' });
                    requestAnimationFrame(function() {
                        window.scrollTo({ top: targetY, behavior: 'instant' });
                    });
                    setTimeout(function() {
                        window.scrollTo({ top: targetY, behavior: 'instant' });
                    }, 50);
                }
                sessionStorage.removeItem('smc_feed_scroll_y');
            }
        } catch (e) {}
    }

    function syncFiltersFromUrl() {
        const params = new URLSearchParams(window.location.search);
        activeFilters.symbol = (params.get('symbol') || 'ALL').toUpperCase();
        activeFilters.status = (params.get('status') || 'ALL').toUpperCase();
        activeFilters.outcome = (params.get('outcome') || 'ALL').toUpperCase();
        activeFilters.ai = (params.get('ai') || 'ALL').toUpperCase();
    }

    function updateUrlQuietly() {
        const url = new URL(window.location.href);
        if (activeFilters.symbol && activeFilters.symbol !== 'ALL') {
            url.searchParams.set('symbol', activeFilters.symbol);
        } else {
            url.searchParams.delete('symbol');
        }

        if (activeFilters.status && activeFilters.status !== 'ALL') {
            url.searchParams.set('status', activeFilters.status);
        } else {
            url.searchParams.delete('status');
        }

        if (activeFilters.outcome && activeFilters.outcome !== 'ALL') {
            url.searchParams.set('outcome', activeFilters.outcome);
        } else {
            url.searchParams.delete('outcome');
        }

        if (activeFilters.ai && activeFilters.ai !== 'ALL') {
            url.searchParams.set('ai', activeFilters.ai);
        } else {
            url.searchParams.delete('ai');
        }

        window.history.pushState(Object.assign({}, activeFilters), '', url.toString());
    }

    function updateToolbarUI() {
        // 1. Pair Group
        const pairContainer = document.getElementById('pairFilters');
        const pairSelect = document.getElementById('pairFilterSelect');
        const otherBadge = document.getElementById('activeOtherPairBadge');
        const otherText = document.getElementById('activeOtherPairText');

        if (pairContainer) {
            const pills = pairContainer.querySelectorAll('a.filter-pill');
            let matchedStandardPill = false;
            pills.forEach(p => {
                const val = (p.getAttribute('data-filter-value') || '').toUpperCase();
                if (val === activeFilters.symbol) {
                    p.classList.add('active');
                    matchedStandardPill = true;
                } else {
                    p.classList.remove('active');
                }
            });

            if (pairSelect) {
                if (matchedStandardPill) {
                    pairSelect.value = '';
                    if (otherBadge) otherBadge.style.display = 'none';
                } else if (activeFilters.symbol !== 'ALL') {
                    pairSelect.value = activeFilters.symbol;
                    if (otherBadge && otherText) {
                        otherText.textContent = activeFilters.symbol.replace('USDT', '');
                        otherBadge.style.display = 'inline-flex';
                    }
                } else {
                    pairSelect.value = '';
                    if (otherBadge) otherBadge.style.display = 'none';
                }
            }
        }

        // 2. Status Group
        const statusContainer = document.getElementById('statusFilters');
        if (statusContainer) {
            statusContainer.querySelectorAll('a.filter-pill').forEach(p => {
                const val = (p.getAttribute('data-filter-value') || '').toUpperCase();
                if (val === activeFilters.status) {
                    p.classList.add('active');
                } else {
                    p.classList.remove('active');
                }
            });
        }

        // 3. Outcome Group
        const outcomeContainer = document.getElementById('outcomeFilters');
        if (outcomeContainer) {
            outcomeContainer.querySelectorAll('a.filter-pill').forEach(p => {
                const val = (p.getAttribute('data-filter-value') || '').toUpperCase();
                if (val === activeFilters.outcome) {
                    p.classList.add('active');
                } else {
                    p.classList.remove('active');
                }
            });
        }

        // 4. AI Score Group
        const aiContainer = document.getElementById('aiFilters');
        if (aiContainer) {
            aiContainer.querySelectorAll('a.filter-pill').forEach(p => {
                const val = (p.getAttribute('data-filter-value') || '').toUpperCase();
                if (val === activeFilters.ai) {
                    p.classList.add('active');
                } else {
                    p.classList.remove('active');
                }
            });
        }
    }

    function itemMatchesFilters(el) {
        const sym = (el.getAttribute('data-symbol') || '').toUpperCase();
        const stat = (el.getAttribute('data-status') || '').toUpperCase();
        const out = (el.getAttribute('data-outcome') || '').toUpperCase();
        const aiStr = el.getAttribute('data-ai');
        const ai = (aiStr !== null && aiStr !== '') ? parseFloat(aiStr) : null;
        const pnlStr = el.getAttribute('data-pnl');
        const pnl = (pnlStr !== null && pnlStr !== '') ? parseFloat(pnlStr) : null;

        // 1. Symbol Filter
        if (activeFilters.symbol && activeFilters.symbol !== 'ALL') {
            if (sym !== activeFilters.symbol) return false;
        }

        // 2. Status Filter
        if (activeFilters.status && activeFilters.status !== 'ALL') {
            if (activeFilters.status === 'PENDING' && stat !== 'PENDING') return false;
            if (activeFilters.status === 'TRIGGERED' && stat !== 'TRIGGERED') return false;
            if (activeFilters.status === 'INVALIDATED' && stat !== 'INVALIDATED') return false;
        }

        // 3. Outcome Filter
        if (activeFilters.outcome && activeFilters.outcome !== 'ALL') {
            if (activeFilters.outcome === 'WINNERS') {
                const isWinner = out === 'TP1_HIT' || out === 'TP2_HIT' || (pnl !== null && pnl > 0);
                if (!isWinner) return false;
            } else if (activeFilters.outcome === 'ACTIVE') {
                const isActive = out === 'ACTIVE' || out === 'IN_TRADE' || (stat === 'TRIGGERED' && out !== 'TP1_HIT' && out !== 'TP2_HIT' && out !== 'SL_HIT');
                if (!isActive) return false;
            } else if (activeFilters.outcome === 'LOSERS') {
                const isLoser = out === 'SL_HIT' || (pnl !== null && pnl < 0);
                if (!isLoser) return false;
            }
        }

        // 4. AI Score Filter
        if (activeFilters.ai && activeFilters.ai !== 'ALL') {
            if (activeFilters.ai === 'HIGH') {
                if (ai === null || isNaN(ai) || ai < 75.0) return false;
            } else if (activeFilters.ai === 'QUALIFIED') {
                if (ai === null || isNaN(ai) || ai < minAiScore) return false;
            } else if (activeFilters.ai === 'LOW') {
                if (ai !== null && !isNaN(ai) && ai >= minAiScore) return false;
            }
        }

        return true;
    }

    function applyFeedFiltering() {
        const query = (window.currentSearchQuery || '').trim().toLowerCase();
        const visibleLimit = window.feedVisibleLimit || 5;

        const cardsGrid = document.getElementById('signalsCardsGrid');
        const tbody = document.getElementById('signalsTableBody');

        const cards = cardsGrid ? Array.from(cardsGrid.querySelectorAll('.signal-card')) : [];
        const rows = tbody ? Array.from(tbody.querySelectorAll('tr.compact-main-row, tr[data-id]')) : [];

        let matchCardCount = 0;
        cards.forEach(card => {
            const filterOk = itemMatchesFilters(card);
            const text = (card.textContent || '').toLowerCase();
            const searchOk = !query || text.indexOf(query) !== -1;

            if (filterOk && searchOk) {
                matchCardCount++;
                card.classList.remove('signal-card-filter-hidden', 'signal-card-search-hidden');
                if (query) {
                    card.classList.remove('signal-card-hidden');
                } else {
                    if (matchCardCount <= visibleLimit) {
                        card.classList.remove('signal-card-hidden');
                    } else {
                        card.classList.add('signal-card-hidden');
                    }
                }
            } else {
                if (!filterOk) card.classList.add('signal-card-filter-hidden');
                if (!searchOk) card.classList.add('signal-card-search-hidden');
            }
        });

        let matchRowCount = 0;
        rows.forEach(row => {
            const sid = row.getAttribute('data-id');
            const detailsRow = document.getElementById('details-row-' + sid);
            const filterOk = itemMatchesFilters(row);
            const text = ((row.textContent || '') + ' ' + (detailsRow ? detailsRow.textContent || '' : '')).toLowerCase();
            const searchOk = !query || text.indexOf(query) !== -1;

            if (filterOk && searchOk) {
                matchRowCount++;
                row.classList.remove('signal-row-filter-hidden', 'signal-row-search-hidden');
                if (query) {
                    row.classList.remove('signal-row-hidden');
                } else {
                    if (matchRowCount <= visibleLimit) {
                        row.classList.remove('signal-row-hidden');
                    } else {
                        row.classList.add('signal-row-hidden');
                        if (detailsRow) detailsRow.style.display = 'none';
                    }
                }
            } else {
                if (!filterOk) row.classList.add('signal-row-filter-hidden');
                if (!searchOk) row.classList.add('signal-row-search-hidden');
                if (detailsRow) detailsRow.style.display = 'none';
            }
        });

        const totalMatches = Math.max(matchCardCount, matchRowCount);
        const displayed = query ? totalMatches : Math.min(visibleLimit, totalMatches);
        const remaining = Math.max(0, totalMatches - displayed);

        // Update empty states
        const emptyCards = document.getElementById('empty-cards-placeholder');
        if (emptyCards) emptyCards.style.display = (matchCardCount === 0) ? 'block' : 'none';

        const emptyRows = document.getElementById('empty-signals-row');
        if (emptyRows) emptyRows.style.display = (matchRowCount === 0) ? 'table-row' : 'none';

        // Update Counters
        const displayedCountEl = document.getElementById('displayed-count');
        const totalCountEl = document.getElementById('total-table-count');
        const remainingCountEl = document.getElementById('remaining-count');
        const showAllCountEl = document.getElementById('btn-show-all-count');

        if (displayedCountEl) displayedCountEl.textContent = displayed;
        if (totalCountEl) totalCountEl.textContent = totalMatches;
        if (showAllCountEl) showAllCountEl.textContent = totalMatches;

        // Update Pagination Controls
        const container = document.getElementById('see-more-container');
        const btnSeeMore = document.getElementById('btn-see-more');
        const btnShowAll = document.getElementById('btn-show-all');
        const btnCollapse = document.getElementById('btn-collapse');

        if (container && btnSeeMore) {
            if (query || totalMatches <= 5) {
                container.style.display = 'none';
            } else {
                container.style.display = 'flex';
                if (remaining > 0) {
                    btnSeeMore.disabled = false;
                    btnSeeMore.innerHTML = `⬇️ See More Setups (+5) <span class="badge bg-dark ms-2" id="remaining-count">${remaining} remaining</span>`;
                    if (btnShowAll) btnShowAll.style.display = 'inline-flex';
                } else {
                    btnSeeMore.disabled = false;
                    btnSeeMore.innerHTML = `⬆️ Collapse to Top 5 <span class="badge bg-dark ms-2" id="remaining-count">All ${totalMatches} Shown</span>`;
                    if (btnShowAll) btnShowAll.style.display = 'none';
                }

                if (btnCollapse) {
                    btnCollapse.style.display = (visibleLimit > 5) ? 'inline-flex' : 'none';
                }
            }
        }
    }

    function initFilterSystem() {
        if (!document.getElementById('signalsCardsGrid') && !document.getElementById('signalsTableBody')) {
            return;
        }

        syncFiltersFromUrl();
        restoreSavedScroll();

        // 1. Delegated Click Listener for All Filter Buttons
        document.addEventListener('click', function(e) {
            const filterBtn = e.target.closest('#pairFilters a.filter-pill, #statusFilters a.filter-pill, #outcomeFilters a.filter-pill, #aiFilters a.filter-pill');
            if (!filterBtn) return;

            e.preventDefault();

            const currentScrollY = window.scrollY;

            const type = filterBtn.getAttribute('data-filter-type');
            const val = filterBtn.getAttribute('data-filter-value');

            if (type === 'symbol') activeFilters.symbol = (val || 'ALL').toUpperCase();
            else if (type === 'status') activeFilters.status = (val || 'ALL').toUpperCase();
            else if (type === 'outcome') activeFilters.outcome = (val || 'ALL').toUpperCase();
            else if (type === 'ai') activeFilters.ai = (val || 'ALL').toUpperCase();

            window.feedVisibleLimit = 5;

            updateToolbarUI();
            updateUrlQuietly();
            applyFeedFiltering();

            window.scrollTo({ top: currentScrollY, behavior: 'instant' });
        });

        // 2. Select Dropdown for More Pairs
        const pairSelect = document.getElementById('pairFilterSelect');
        if (pairSelect && !pairSelect.dataset.boundFilter) {
            pairSelect.dataset.boundFilter = 'true';
            pairSelect.addEventListener('change', function(e) {
                e.preventDefault();
                const currentScrollY = window.scrollY;
                const val = (this.value || 'ALL').toUpperCase();
                activeFilters.symbol = val;
                window.feedVisibleLimit = 5;

                updateToolbarUI();
                updateUrlQuietly();
                applyFeedFiltering();

                window.scrollTo({ top: currentScrollY, behavior: 'instant' });
            });
        }

        // 3. Browser Back/Forward Navigation Support
        window.addEventListener('popstate', function(e) {
            syncFiltersFromUrl();
            updateToolbarUI();
            applyFeedFiltering();
        });

        // 4. Hook Pagination buttons
        const btnSeeMore = document.getElementById('btn-see-more');
        if (btnSeeMore && !btnSeeMore.dataset.boundFilter) {
            btnSeeMore.dataset.boundFilter = 'true';
            btnSeeMore.addEventListener('click', function(e) {
                e.preventDefault();
                const total = parseInt(document.getElementById('total-table-count')?.textContent || '0', 10);
                if ((window.feedVisibleLimit || 5) >= total) {
                    window.feedVisibleLimit = 5;
                } else {
                    window.feedVisibleLimit = (window.feedVisibleLimit || 5) + 5;
                }
                applyFeedFiltering();
            });
        }

        const btnShowAll = document.getElementById('btn-show-all');
        if (btnShowAll && !btnShowAll.dataset.boundFilter) {
            btnShowAll.dataset.boundFilter = 'true';
            btnShowAll.addEventListener('click', function(e) {
                e.preventDefault();
                const total = parseInt(document.getElementById('total-table-count')?.textContent || '0', 10);
                window.feedVisibleLimit = Math.max(5, total);
                applyFeedFiltering();
            });
        }

        const btnCollapse = document.getElementById('btn-collapse');
        if (btnCollapse && !btnCollapse.dataset.boundFilter) {
            btnCollapse.dataset.boundFilter = 'true';
            btnCollapse.addEventListener('click', function(e) {
                e.preventDefault();
                window.feedVisibleLimit = 5;
                applyFeedFiltering();
            });
        }

        // 5. Hook Instant Search Input
        const searchInput = document.getElementById('signalSearchInput');
        if (searchInput && !searchInput.dataset.boundFilter) {
            searchInput.dataset.boundFilter = 'true';
            searchInput.addEventListener('input', function() {
                window.currentSearchQuery = this.value;
                const clearBtn = document.getElementById('clearSearchBtn');
                if (clearBtn) clearBtn.style.display = this.value.trim() ? 'inline-flex' : 'none';
                applyFeedFiltering();
            });
        }

        const clearBtn = document.getElementById('clearSearchBtn');
        if (clearBtn && !clearBtn.dataset.boundFilter) {
            clearBtn.dataset.boundFilter = 'true';
            clearBtn.addEventListener('click', function() {
                if (searchInput) {
                    searchInput.value = '';
                    window.currentSearchQuery = '';
                    this.style.display = 'none';
                    applyFeedFiltering();
                }
            });
        }

        // Initial UI synchronization and filtering
        updateToolbarUI();
        applyFeedFiltering();
    }

    window.LiveFilterController = {
        init: initFilterSystem,
        apply: applyFeedFiltering,
        setFilter: function(key, val) {
            if (activeFilters[key] !== undefined) {
                activeFilters[key] = (val || 'ALL').toUpperCase();
                updateToolbarUI();
                updateUrlQuietly();
                applyFeedFiltering();
            }
        },
        getActiveFilters: () => Object.assign({}, activeFilters),
        setMinAiScore: (score) => { minAiScore = parseFloat(score) || 60.0; }
    };
EOT;

// Insert filter engine before section 8 in live_core.js
$targetCoreSection8 = "    // =========================================================================\r\n    // 8. Lifecycle & Initialization\r\n    // =========================================================================";
$coreNormalized = str_replace("\r\n", "\n", $core);
$targetCoreSection8_norm = str_replace("\r\n", "\n", $targetCoreSection8);

if (strpos($coreNormalized, $targetCoreSection8_norm) !== false) {
    $coreNormalized = str_replace($targetCoreSection8_norm, $filterEngineJs . "\n\n" . $targetCoreSection8_norm, $coreNormalized);
    echo "Inserted 7B. Filter Engine into live_core.js.\n";
} else {
    echo "ERROR: targetCoreSection8 not found!\n";
}

// In Section 8 DOMContentLoaded: add initFilterSystem()
$targetDomReady = "        // Initialize quiet DOM signal IDs\n        quietIngestExistingDomSignals();";
$replaceDomReady = "        // Initialize quiet DOM signal IDs\n        quietIngestExistingDomSignals();\n\n        // Initialize In-Place Live Feed Filtering & Scroll Restoration\n        initFilterSystem();";

if (strpos($coreNormalized, $targetDomReady) !== false) {
    $coreNormalized = str_replace($targetDomReady, $replaceDomReady, $coreNormalized);
    echo "Added initFilterSystem() to DOMContentLoaded.\n";
} else {
    echo "ERROR: targetDomReady not found!\n";
}

// In Section 9 window.LiveCore: expose filter controller
$targetLiveCoreExport = "    window.LiveCore = {\n        buildTradingViewChartUrl,\n        pollNow: pollLiveTelemetry,\n        getServerTime: () => new Date(serverTime.getTime()),\n        alerts: window.LiveAlerts\n    };";
$replaceLiveCoreExport = "    window.LiveCore = {\n        buildTradingViewChartUrl,\n        pollNow: pollLiveTelemetry,\n        getServerTime: () => new Date(serverTime.getTime()),\n        alerts: window.LiveAlerts,\n        filter: window.LiveFilterController\n    };";

if (strpos($coreNormalized, $targetLiveCoreExport) !== false) {
    $coreNormalized = str_replace($targetLiveCoreExport, $replaceLiveCoreExport, $coreNormalized);
    echo "Exposed filter on window.LiveCore.\n";
} else {
    echo "ERROR: targetLiveCoreExport not found!\n";
}

// Re-convert live_core.js to CRLF and write
$newCoreContent = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $coreNormalized));
file_put_contents($corePath, $newCoreContent);
echo "Wrote updated live_core.js successfully.\n";

