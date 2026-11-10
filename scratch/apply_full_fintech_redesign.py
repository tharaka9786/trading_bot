# -*- coding: utf-8 -*-
"""
Apply Institutional Dark Fintech Redesign to index.php.
Preserves 100% of smc_signals data and all DOM element IDs.
"""
import re
import sys

def main():
    # Read original backup
    with open('index.php.bak', 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()

    # 1. Update PHP preamble renderSignalCardHtml to include direction accent classes
    content = content.replace(
        "return '<div class=\"signal-card ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\">'",
        "return '<div class=\"signal-card ' . ($dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\">'"
    )

    # 2. Modernized Header in HTML Body
    old_header_pattern = r'<!-- Header -->\s*<div class="header">.*?</div>\s*</div>\s*<!-- Scan Results Banner -->'
    new_header_html = """<!-- Floating Glassy Header -->
    <header class="header">
        <div class="header-brand-group">
            <div class="brand-badge-row">
                <div class="brand-logo-glow">
                    <span class="brand-dot-pulse"></span>
                    <span class="brand-title">SMC INTELLIGENCE</span>
                    <span class="brand-divider">//</span>
                    <span class="brand-tag">USDT-M</span>
                </div>
                <div class="system-status-pills">
                    <span class="telemetry-pill" title="Colombo Time (UTC+05:30)">
                        <span class="pill-flag">🇱🇰</span>
                        <span class="pill-label" style="color:var(--text-muted);">COLOMBO:</span>
                        <b id="colomboClock" class="colombo-clock" data-test-id="colombo-clock"><?php echo date('Y-m-d H:i:s'); ?></b>
                    </span>
                    <span class="telemetry-pill live-stream-pill" title="Live 3s Telemetry Feed">
                        <span class="pulse-dot active" style="width:7px;height:7px;"></span>
                        <span>LIVE FEED (3s)</span>
                    </span>
                    <span class="telemetry-pill pairs-pill" title="Active Futures Trading Pairs">
                        <span>⚡ <b>17</b> Pairs</span>
                    </span>
                </div>
            </div>
            <p class="brand-subline">Institutional Smart Money Concepts Algorithmic Signal Execution & Performance Tracking</p>
        </div>
        <div class="header-actions">
            <!-- Manual Scan & Outcome Evaluation Trigger -->
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="run_scan">
                <button type="submit" class="btn btn-scan">⚡ Run Scan Now</button>
            </form>
            <a href="calculator.php" class="btn btn-secondary btn-calc-nav">🧮 Futures Calculator</a>
            <a href="test_ai.php" class="btn btn-secondary">🤖 AI Intelligence</a>
            <a href="test_smc.php" class="btn btn-secondary">🔍 SMC Engine</a>
            <a href="test_telegram.php" class="btn btn-telegram">
                ✉️ Telegram <?php echo $isTelegramReady ? '<span class="status-on">(On)</span>' : '<span class="status-off">(Off)</span>'; ?>
            </a>
            <a href="test_binance.php" class="btn btn-secondary">🔄 Futures Feed</a>
        </div>
    </header>

    <!-- Scan Results Banner -->"""

    # 3. Modernized News Lockout Banner with dismiss button
    old_news_pattern = r'<div id="newsLockoutBanner".*?<!-- Heartbeat'
    new_news_html = """<div id="newsLockoutBanner" class="news-lockout-banner" style="<?php echo $newsLockout['lockout'] ? '' : 'display:none;'; ?>">
        <div class="news-banner-content">
            <div class="news-banner-left">
                <div class="news-banner-icon">🚨</div>
                <div>
                    <div class="news-banner-title">
                        HIGH-IMPACT NEWS VOLATILITY LOCKOUT ACTIVE &bull; SCANNER PAUSED
                    </div>
                    <div class="news-banner-sub">
                        Event: <b id="newsLockoutEventTitle"><?php echo htmlspecialchars($newsLockout['event']['title'] ?? ''); ?></b> &bull;
                        Time: <span id="newsLockoutEventTime"><?php echo htmlspecialchars($newsLockout['event']['event_time'] ?? ''); ?></span> (Colombo Time) &bull;
                        Window: <span id="newsLockoutWindow">±<?php echo $newsBufferBefore; ?>m</span> &bull;
                        Remaining: <b id="newsLockoutCountdown" class="mono news-countdown"><?php echo $newsLockout['mins_remaining'] ?? 0; ?>m</b>
                    </div>
                </div>
            </div>
            <div class="news-banner-right">
                <span class="badge news-badge-shield">
                    🛡️ SLIPPAGE PROTECTION ENGAGED
                </span>
                <button type="button" class="news-dismiss-btn" onclick="document.getElementById('newsLockoutBanner').style.display='none'" title="Dismiss Alert for this Session">✕</button>
            </div>
        </div>
    </div>

    <!-- Heartbeat"""

    # 4. Refined KPI Analytics Panel with Ambient Glows
    old_perf_pattern = r'<!-- PERFORMANCE & WIN RATE ANALYTICS PANEL -->\s*<div class="perf-panel">.*?<!-- AI / MACHINE LEARNING'
    new_perf_html = """<!-- PERFORMANCE & WIN RATE ANALYTICS PANEL -->
    <div class="perf-panel">
        <div class="perf-title">
            <span>📊 Institutional Performance &amp; Realized Win-Rate Analytics</span>
            <span style="font-size: 12px; color: var(--text-secondary); text-transform: none; font-weight: 500;">
                Total Closed Trades: <b id="stat-total-closed" class="mono text-white"><?php echo $perfSummary['total_closed']; ?></b> &bull; Active: <b id="stat-active-header" class="mono text-cyan"><?php echo $perfSummary['active_count']; ?></b>
            </span>
        </div>
        <div class="perf-grid">
            <!-- Win Rate Box -->
            <div class="perf-box <?php echo $perfSummary['win_rate'] >= 50.0 ? 'glow-win' : 'glow-sl'; ?>">
                <div class="box-label">Realized Win Rate</div>
                <div class="box-val" id="stat-win-rate" style="color: <?php echo $perfSummary['win_rate'] >= 50.0 ? 'var(--accent-green)' : 'var(--accent-amber)'; ?>;">
                    <?php echo number_format($perfSummary['win_rate'], 1); ?>%
                </div>
                <div class="box-sublabel">Closed Trades Ratio</div>
            </div>

            <!-- Net Realized R:R Box -->
            <div class="perf-box <?php echo $perfSummary['net_pnl_r'] >= 0 ? 'glow-pnl' : 'glow-pnl-neg'; ?>">
                <div class="box-label">Net Realized PnL</div>
                <div class="box-val" id="stat-net-pnl" style="color: <?php echo $perfSummary['net_pnl_r'] >= 0 ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                    <?php echo sprintf('%+.2f', $perfSummary['net_pnl_r']); ?> R
                </div>
                <div class="box-sublabel">Risk-Adjusted Return Multiple</div>
            </div>

            <!-- TP Hits Box -->
            <div class="perf-box glow-tp">
                <div class="box-label">Take Profit Targets</div>
                <div class="box-val text-green" id="stat-tp-hits">
                    <span id="stat-tp-total"><?php echo ($perfSummary['tp1_hits'] + $perfSummary['tp2_hits']); ?></span> 
                    <span id="stat-tp-breakdown" style="font-size: 13px; color: var(--text-secondary); font-weight: normal;">(<?php echo $perfSummary['tp1_hits']; ?>x TP1, <?php echo $perfSummary['tp2_hits']; ?>x TP2)</span>
                </div>
                <div class="box-sublabel">+2.0R to +3.0R Wins</div>
            </div>

            <!-- Stop Loss Hits Box -->
            <div class="perf-box glow-sl">
                <div class="box-label">Stop Loss Hits</div>
                <div class="box-val" id="stat-sl-hits" style="color: <?php echo $perfSummary['sl_hits'] > 0 ? 'var(--accent-red)' : 'var(--text-muted)'; ?>;">
                    <span id="stat-sl-total"><?php echo $perfSummary['sl_hits']; ?></span> 
                    <span style="font-size: 13px; color: var(--text-secondary); font-weight: normal;">(-1.0R each)</span>
                </div>
                <div class="box-sublabel">Strict Invalidation Points</div>
            </div>

            <!-- Active Trades Box -->
            <div class="perf-box glow-active">
                <div class="box-label">Open / Active Trades</div>
                <div class="box-val text-cyan" id="stat-active-trades">
                    <?php echo $perfSummary['active_count']; ?>
                </div>
                <div class="box-sublabel">Currently in Market Execution</div>
            </div>
        </div>
    </div>

    <!-- AI / MACHINE LEARNING"""

    # 5. Modernized Filter Toolbar with Live Search
    old_card_pattern = r'<!-- Active Signals Card -->\s*<div class="card">.*?<!-- Mode A: Responsive Trading Cards Grid -->'
    new_card_html = """<!-- Active Signals Card -->
    <div class="card signals-main-card">
        <div class="signals-header-bar">
            <div class="signals-header-left">
                <div class="card-title">
                    <span class="pulse-dot active" style="width:8px;height:8px;"></span>
                    <span>Live Futures SMC Signals &amp; Outcome Feed</span>
                </div>
                <div class="signals-header-sub">
                    Displaying latest <span id="displayed-count" class="mono text-cyan" style="font-weight: 700;"><?php echo min(5, count($signals)); ?></span> of <span id="total-table-count" class="mono text-white" style="font-weight: 700;"><?php echo count($signals); ?></span> market structure setups
                </div>
            </div>

            <!-- Dual-View Switcher -->
            <div class="view-mode-switcher">
                <button type="button" id="btn-view-cards" class="view-mode-btn active" onclick="switchSignalsView('cards')">
                    🎴 Visual Cards View
                </button>
                <button type="button" id="btn-view-table" class="view-mode-btn" onclick="switchSignalsView('table')">
                    📊 Compact Table View
                </button>
            </div>
        </div>

        <!-- Premium Unified Control Bar & Search -->
        <div class="signals-toolbar">
            <div class="toolbar-search-row">
                <div class="search-input-wrap">
                    <span class="search-icon">🔍</span>
                    <input type="text" id="signalSearchInput" class="signal-search-input" placeholder="Instant Search: BTC, SOL, FVG, OB, LONG, SHORT, TRIGGERED..." autocomplete="off">
                    <button type="button" id="clearSearchBtn" class="search-clear-btn" style="display:none;" onclick="clearSignalSearch()" title="Clear Search">✕</button>
                </div>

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
        </div>

        <!-- Mode A: Responsive Trading Cards Grid -->"""

    # Apply regex substitutions to content
    content = re.sub(old_header_pattern, new_header_html, content, flags=re.DOTALL)
    content = re.sub(old_news_pattern, new_news_html, content, flags=re.DOTALL)
    content = re.sub(old_perf_pattern, new_perf_html, content, flags=re.DOTALL)
    content = re.sub(old_card_pattern, new_card_html, content, flags=re.DOTALL)

    # Replace self-evolution button with shimmer button class
    content = re.sub(
        r'<button type="submit" class="btn btn-secondary"[^>]*?>\s*⚡ Trigger Self-Evolution Now',
        '<button type="submit" class="btn btn-evolution-shimmer">\n                            ⚡ Trigger Self-Evolution Now',
        content
    )

    # 6. Update JavaScript: add instant search filter logic and card-long/short classes
    old_update_vis = """    function updateTableVisibility() {
        const cardsGrid = document.getElementById('signalsCardsGrid');
        const tbody = document.getElementById('signalsTableBody');

        const cards = cardsGrid ? Array.from(cardsGrid.querySelectorAll('.signal-card')) : [];
        const rows = tbody ? Array.from(tbody.querySelectorAll('tr[data-id]')) : [];
        const totalItems = Math.max(cards.length, rows.length);

        // Update Cards visibility
        cards.forEach(function(card, idx) {
            if (idx < visibleLimit) card.classList.remove('signal-card-hidden');
            else card.classList.add('signal-card-hidden');
        });

        // Update Rows visibility
        rows.forEach(function(row, idx) {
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
    }"""

    new_update_vis = """    // Instant Client-Side Search Query State
    let currentSearchQuery = '';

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
    }"""

    content = content.replace(old_update_vis, new_update_vis)

    # In createSignalCard: ensure card has card-long-accent / card-short-accent
    content = content.replace(
        "card.className = 'signal-card new-card-flash';",
        "card.className = 'signal-card new-card-flash ' + (s.direction === 'LONG' ? 'card-long-accent' : 'card-short-accent');"
    )

    # Add search input event listeners
    old_init = """    // Restore User's Chosen Signals View Mode (Cards vs. Table)
    const savedSignalsView = localStorage.getItem('signals_view_mode') || 'cards';
    switchSignalsView(savedSignalsView);"""

    new_init = """    // Instant Live Search Input Event Handling
    const searchInput = document.getElementById('signalSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            currentSearchQuery = e.target.value;
            applySearchFilter();
        });
    }

    function clearSignalSearch() {
        const input = document.getElementById('signalSearchInput');
        if (input) {
            input.value = '';
            currentSearchQuery = '';
            applySearchFilter();
            input.focus();
        }
    }
    window.clearSignalSearch = clearSignalSearch;

    // Restore User's Chosen Signals View Mode (Cards vs. Table)
    const savedSignalsView = localStorage.getItem('signals_view_mode') || 'cards';
    switchSignalsView(savedSignalsView);"""

    content = content.replace(old_init, new_init)

    # 7. Replace <head>...</head> with the new Google Fonts and Modern Dark Fintech CSS
    head_start = content.find('<head>')
    head_end = content.find('</head>')
    if head_start == -1 or head_end == -1:
        print("Error: <head> not found in content!")
        sys.exit(1)

    # Read CSS from scratch/build_modern_dashboard.py
    with open('scratch/build_modern_dashboard.py', 'r', encoding='utf-8') as f:
        src = f.read()

    css_match = re.search(r'css_content = """(.*?)"""', src, re.DOTALL)
    if not css_match:
        print("Error: css_content not found in scratch/build_modern_dashboard.py!")
        sys.exit(1)

    new_css = css_match.group(1)

    new_head = f"""<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Binance SMC Futures Trading Dashboard // Dark Fintech Pro</title>
    <!-- Google Fonts: Plus Jakarta Sans (UI), Inter (Body), JetBrains Mono (Financial Numerics) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/live_core.js" defer></script>
    <style>
{new_css}
    </style>
</head>"""

    content = content[:head_start] + new_head + content[head_end + len('</head>'):]

    # Write out to index.php
    with open('index.php', 'w', encoding='utf-8') as f:
        f.write(content)

    print("index.php written successfully! Length:", len(content))

if __name__ == '__main__':
    main()
