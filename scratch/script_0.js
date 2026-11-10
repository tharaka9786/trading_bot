
(function() {
    // 1. Colombo Standard Time Live Digital Clock (1s Tick)
    let currentServerTime = new Date("2026-11-04".replace(/-/g, '/'));
    const clockEl1 = document.getElementById('colomboClock');
    const clockEl2 = document.getElementById('colombo-clock');

    function formatDateTime(d) {
        const pad = (n) => String(n).padStart(2, '0');
        const year = d.getFullYear();
        const month = pad(d.getMonth() + 1);
        const day = pad(d.getDate());
        const hours = pad(d.getHours());
        const minutes = pad(d.getMinutes());
        const seconds = pad(d.getSeconds());
        return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    }

    setInterval(function() {
        if (!isNaN(currentServerTime.getTime())) {
            currentServerTime.setSeconds(currentServerTime.getSeconds() + 1);
            const timeStr = formatDateTime(currentServerTime);
            if (clockEl1) clockEl1.textContent = timeStr;
            if (clockEl2) clockEl2.textContent = timeStr;
        }
    }, 1000);

    // 2. Active Filters Configuration
    const filterSymbol = "2026-11-04";
    const filterStatus = "2026-11-04";
    const filterOutcome = "2026-11-04";
    const filterAi = "2026-11-04";
    const minAiConf = 2026-11-04;

    // Known Signal IDs in current table (synchronized with window.knownSignalIds)
    window.knownSignalIds = window.knownSignalIds || new Set();
    const knownSignalIds = window.knownSignalIds;
    document.querySelectorAll('#signalsTable tbody tr[data-id], #signalsCardsGrid .signal-card[data-id]').forEach(function(el) {
        const id = parseInt(el.getAttribute('data-id'), 10);
        if (!isNaN(id)) {
            knownSignalIds.add(id);
        }
    });

    // 3. Signal Feed "See More / Load More" Pagination Logic
    let visibleLimit = 5;

    // Instant Client-Side Search Query State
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
    }

    const btnSeeMore = document.getElementById('btn-see-more');
    if (btnSeeMore) {
        btnSeeMore.addEventListener('click', function() {
            const tbody = document.getElementById('signalsTableBody');
            const totalRows = tbody ? tbody.querySelectorAll('tr[data-id]').length : 0;
            if (visibleLimit >= totalRows) {
                visibleLimit = 5;
                const table = document.getElementById('signalsTable');
                if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                visibleLimit += 5;
            }
            updateTableVisibility();
        });
    }

    const btnShowAll = document.getElementById('btn-show-all');
    if (btnShowAll) {
        btnShowAll.addEventListener('click', function() {
            const tbody = document.getElementById('signalsTableBody');
            const totalRows = tbody ? tbody.querySelectorAll('tr[data-id]').length : 0;
            visibleLimit = Math.max(5, totalRows);
            updateTableVisibility();
        });
    }

    const btnCollapse = document.getElementById('btn-collapse');
    if (btnCollapse) {
        btnCollapse.addEventListener('click', function() {
            visibleLimit = 5;
            updateTableVisibility();
            const table = document.getElementById('signalsTable');
            if (table) table.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    // Previous Prices Cache for Ticking Flash Animations
    const prevPrices = {};

    function flashElement(el, className) {
        if (!el) return;
        el.classList.remove('flash-green', 'flash-red');
        void el.offsetWidth; // Force reflow
        el.classList.add(className);
        setTimeout(function() {
            el.classList.remove(className);
        }, 900);
    }

    function flashStat(el) {
        if (!el) return;
        el.classList.remove('stat-update-flash');
        void el.offsetWidth;
        el.classList.add('stat-update-flash');
        setTimeout(function() {
            el.classList.remove('stat-update-flash');
        }, 900);
    }

    function flashRow(el) {
        if (!el) return;
        el.classList.remove('row-update-flash');
        void el.offsetWidth;
        el.classList.add('row-update-flash');
        setTimeout(function() {
            el.classList.remove('row-update-flash');
        }, 2000);
    }

        // Dual-View Mode Switcher Logic
    function switchSignalsView(mode) {
        const cardsContainer = document.getElementById('signalsCardsContainer');
        const tableContainer = document.getElementById('signalsTableContainer');
        const btnCards = document.getElementById('btn-view-cards');
        const btnTable = document.getElementById('btn-view-table');

        if (mode === 'table') {
            if (cardsContainer) cardsContainer.style.display = 'none';
            if (tableContainer) tableContainer.style.display = 'block';
            if (btnCards) btnCards.classList.remove('active');
            if (btnTable) btnTable.classList.add('active');
            localStorage.setItem('signals_view_mode', 'table');
        } else {
            if (cardsContainer) cardsContainer.style.display = 'block';
            if (tableContainer) tableContainer.style.display = 'none';
            if (btnCards) btnCards.classList.add('active');
            if (btnTable) btnTable.classList.remove('active');
            localStorage.setItem('signals_view_mode', 'cards');
        }
    }
    window.switchSignalsView = switchSignalsView;

    // Toggle Compact Table Row Details Drawer
    function toggleCompactRowDetails(sid, event) {
        if (event && event.target && event.target.closest('a')) return;
        const detailsRow = document.getElementById('details-row-' + sid);
        if (!detailsRow) return;
        const isHidden = (detailsRow.style.display === 'none' || !detailsRow.style.display);
        detailsRow.style.display = isHidden ? 'table-row' : 'none';
    }
    window.toggleCompactRowDetails = toggleCompactRowDetails;

    // Helper: Compute Killzone Session Badge HTML
    function getKillzoneBadge(createdAt) {
        if (!createdAt) return '';
        try {
            const parts = createdAt.split(/[- :]/);
            if (parts.length >= 6) {
                const colomboDate = new Date(parts[0], parts[1] - 1, parts[2], parts[3], parts[4], parts[5]);
                const utcMinutes = (colomboDate.getHours() * 60 + colomboDate.getMinutes()) - 330;
                let utcHour = Math.floor((utcMinutes + 1440) % 1440 / 60);

                if (utcHour >= 7 && utcHour < 10) {
                    return '<span class="badge" style="background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;font-size:10px;">🇬🇧 London KZ</span>';
                } else if (utcHour >= 12 && utcHour < 15) {
                    return '<span class="badge" style="background:rgba(14,203,129,0.12);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;font-size:10px;">🇺🇸 NY KZ</span>';
                } else if (utcHour >= 0 && utcHour < 4) {
                    return '<span class="badge" style="background:rgba(240,185,11,0.12);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🌏 Asia</span>';
                }
            }
        } catch (e) {}
        return '';
    }

    
    // Helper: Dynamic Trade Outcome Badge Formatter
    function getTradeOutcomeBadgeHtml(status, outcome, pnlR) {
        const out = (outcome || '').toUpperCase().trim();
        const stat = (status || '').toUpperCase().trim();

        if (out === 'TP1_HIT') {
            const pnl = (pnlR !== undefined && pnlR !== null && parseFloat(pnlR) > 0) ? `+${parseFloat(pnlR).toFixed(1)}R` : '+2.0R';
            return `<span class="badge-outcome badge-tp1">🎯 TP1 HIT (${pnl})</span>`;
        }
        if (out === 'TP2_HIT') {
            const pnl = (pnlR !== undefined && pnlR !== null && parseFloat(pnlR) > 0) ? `+${parseFloat(pnlR).toFixed(1)}R` : '+3.0R';
            return `<span class="badge-outcome badge-tp2">🎯 TP2 HIT (${pnl})</span>`;
        }
        if (out === 'SL_HIT') {
            return `<span class="badge-outcome badge-sl">🛑 SL HIT (-1.0R)</span>`;
        }
        if (stat === 'TRIGGERED' && (out === 'IN_TRADE' || out === 'ACTIVE' || !out || out === 'NONE')) {
            return `<span class="badge-outcome badge-intrade">⚡ IN TRADE</span>`;
        }
        if (stat === 'PENDING') {
            return `<span class="badge-outcome badge-pending">⏳ PENDING</span>`;
        }
        if (stat === 'INVALIDATED') {
            return `<span class="badge-outcome badge-invalidated">✕ INVALIDATED</span>`;
        }
        return `<span class="badge-outcome badge-pending">${stat || 'PENDING'}</span>`;
    }
    window.getTradeOutcomeBadgeHtml = getTradeOutcomeBadgeHtml;

    // Helper: Create Trading Card DOM Element
    function createSignalCard(s) {
        const card = document.createElement('div');
        card.className = 'signal-card new-card-flash ' + (s.direction === 'LONG' ? 'card-long-accent' : 'card-short-accent');
        card.setAttribute('data-id', s.id);
        card.id = 'card-' + s.id;

        const kzHtml = getKillzoneBadge(s.created_at);
        const dirBadgeClass = (s.direction === 'LONG') ? 'badge-long' : 'badge-short';
        const statusBadgeClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        // AI Score badge
        let aiHtml = '<span class="badge badge-ai-none">N/A</span>';
        if (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) {
            const score = parseFloat(s.ai_confidence_score);
            const scoreFmt = score.toFixed(1) + '%';
            if (score >= 75.0) aiHtml = `<span class="badge badge-ai-high">🔥 ${scoreFmt} High</span>`;
            else if (score >= 60.0) aiHtml = `<span class="badge badge-ai-med">⚡ ${scoreFmt} Mod</span>`;
            else aiHtml = `<span class="badge badge-ai-low">⚠️ ${scoreFmt} Low</span>`;
        }

        // SL Distance
        const entryLow = parseFloat(s.entry_zone_low) || 0;
        const entryHigh = parseFloat(s.entry_zone_high) || 0;
        const sl = parseFloat(s.stop_loss) || 0;
        let slDist = '';
        if (sl > 0) {
            let dist = 0;
            if (s.direction === 'LONG' && entryLow > 0) dist = ((entryLow - sl) / entryLow) * 100;
            else if (s.direction === 'SHORT' && entryHigh > 0) dist = ((sl - entryHigh) / entryHigh) * 100;
            if (dist > 0) slDist = `(-${dist.toFixed(1)}%)`;
        }

        // Outcome badge
        let outcomeBadgeHtml = '';
        const outcome = s.outcome || 'NONE';
        if (outcome === 'TP2_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP2 HIT (+3.0R)</span>';
        else if (outcome === 'TP1_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP1 HIT (+2.0R)</span>';
        else if (outcome === 'SL_HIT') outcomeBadgeHtml = '<span class="badge badge-sl">&#x25CF; SL HIT (-1.0R)</span>';
        else if (outcome === 'ACTIVE') outcomeBadgeHtml = '<span class="badge badge-active">&#x25CF; IN TRADE (ACTIVE)</span>';
        else if (s.status === 'PENDING') outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; PENDING ENTRY</span>';
        else outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; EXPIRED</span>';

        // HTF Badge
        const htfScore = (s.feat_htf_score !== null && s.feat_htf_score !== undefined) ? parseFloat(s.feat_htf_score) : (s.feat_htf_aligned ? 70.0 : 30.0);
        let htfHtml = '';
        if (htfScore >= 90.0) htfHtml = '<span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;font-weight:700;">100% 🟢</span>';
        else if (htfScore >= 60.0) htfHtml = '<span class="badge" style="background:rgba(240,185,11,0.18);border:1px solid #f0b90b;color:#f0b90b;font-weight:700;">70% 🟡</span>';
        else if (htfScore >= 40.0) htfHtml = '<span class="badge" style="background:rgba(139,148,158,0.18);border:1px solid #8b949e;color:#8b949e;font-weight:700;">Chop ⚪</span>';
        else htfHtml = '<span class="badge" style="background:rgba(246,70,93,0.18);border:1px solid #f6465d;color:#f6465d;font-weight:700;">Counter 🔴</span>';

        const oteHtml = (s.feat_in_ote_zone && parseInt(s.feat_in_ote_zone, 10) === 1) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        const smtHtml = (s.feat_has_smt && parseInt(s.feat_has_smt, 10) === 1) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        // Dealing range
        let drHtml = '-';
        if (s.feat_is_discount_premium !== null && s.feat_is_discount_premium !== undefined) {
            const drVal = parseFloat(s.feat_is_discount_premium);
            const drPct = Math.round(drVal * 100) + '%';
            drHtml = (drVal <= 0.50) ? `<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ${drPct}</span>`
                                     : `<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ${drPct}</span>`;
        }

        const isSwept = (s.feat_liquidity_swept && parseInt(s.feat_liquidity_swept, 10) === 1) || (s.signal_type && s.signal_type.indexOf('LIQUIDITY_SWEEP') !== -1);
        const sweepHtml = isSwept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        let sizeText = '';
        if (s.pos_size_qty && parseFloat(s.pos_size_qty) > 0) {
            const rawQty = parseFloat(s.pos_size_qty);
            const qtyStr = rawQty >= 1000 ? Math.round(rawQty).toLocaleString('en-US') : rawQty.toFixed(4);
            const marginStr = s.pos_margin_usd ? parseFloat(s.pos_margin_usd).toFixed(2) : '0.00';
            sizeText = `Size: <b>${qtyStr}</b> ($${marginStr} margin)`;
        }

        const disp = (s.feat_displacement_score !== null && s.feat_displacement_score !== undefined) ? Math.round(parseFloat(s.feat_displacement_score) * 100) + '%' : '-';
        const vol = (s.feat_volume_ratio !== null && s.feat_volume_ratio !== undefined) ? parseFloat(s.feat_volume_ratio).toFixed(1) + 'x' : '-';
        const fvgAtr = (s.feat_fvg_atr !== null && s.feat_fvg_atr !== undefined) ? parseFloat(s.feat_fvg_atr).toFixed(1) + 'x' : '-';

        const calcUrl = `calculator.php?symbol=${encodeURIComponent(s.symbol)}&direction=${encodeURIComponent(s.direction)}&entry=${encodeURIComponent(s.entry_zone_low)}&sl=${encodeURIComponent(s.stop_loss || '')}&tp=${encodeURIComponent(s.target_price)}&side=${encodeURIComponent(s.direction)}&exit=${encodeURIComponent(s.target_price)}&leverage=10`;

        card.innerHTML = `<a id="signal-card-${s.id}" style="position:absolute;top:0;left:0;visibility:hidden;"></a>
            <div class="card-top-header">
                <div class="card-symbol-box">
                    <span class="coin-badge-glow">⚡</span>
                    <div class="card-symbol-text">
                        <span class="symbol-name">${s.symbol}</span>
                        <span class="tf-badge">${s.timeframe}</span>
                    </div>
                </div>
                <div class="card-header-badges">
                    <span class="badge ${dirBadgeClass}">${s.direction}</span>
                    <div class="card-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>
                </div>
            </div>
            <div class="card-ai-bar">
                ${aiHtml}
                <div class="card-quick-tags">
                    ${kzHtml}
                    ${oteHtml}
                    ${smtHtml}
                </div>
            </div>
            <div class="card-price-matrix">
                <div class="price-box entry-box">
                    <div class="price-box-label">ENTRY ZONE</div>
                    <div class="price-box-val">$${formatCryptoPrice(s.entry_zone_low)} &ndash; $${formatCryptoPrice(s.entry_zone_high)}</div>
                </div>
                <div class="price-box sl-box">
                    <div class="price-box-label">STOP LOSS</div>
                    <div class="price-box-val text-sl">$${formatCryptoPrice(s.stop_loss)} <span class="price-dist-sub">${slDist}</span></div>
                </div>
                <div class="price-box tp-box">
                    <div class="price-box-label">TARGET 1 (TP1)</div>
                    <div class="price-box-val text-tp">$${formatCryptoPrice(s.target_price)} <span class="rr-tag">2.0R</span></div>
                </div>
                <div class="price-box tp-box">
                    <div class="price-box-label">TARGET 2 (TP2)</div>
                    <div class="price-box-val text-tp2">${s.target_price_2 ? '$' + formatCryptoPrice(s.target_price_2) : '-'} <span class="rr-tag">3.0R</span></div>
                </div>
            </div>
            <div class="card-outcome-strip">
                <div class="outcome-badge-wrap">${outcomeBadgeHtml}</div>
                <div class="card-size-info">${sizeText}</div>
            </div>
            <details class="card-smc-details">
                <summary><span>Deep SMC Metrics &amp; HTF Matrix</span><span class="accordion-arrow">▾</span></summary>
                <div class="card-smc-content">
                    <div class="smc-metric-row"><span class="smc-metric-k">SMC Pattern:</span><span class="smc-metric-v"><code>${s.signal_type}</code></span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">HTF Trend Score:</span><span class="smc-metric-v">${htfHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Dealing Range:</span><span class="smc-metric-v">${drHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Liquidity Sweep:</span><span class="smc-metric-v">${sweepHtml}</span></div>
                    <div class="smc-metric-row"><span class="smc-metric-k">Displacement / Vol:</span><span class="smc-metric-v" style="color:#cbd5e1;">Disp: ${disp} &bull; Vol: ${vol} &bull; ATR: ${fvgAtr}</span></div>
                    <div class="smc-metric-row" style="font-size:10px;color:#8b949e;border-top:1px solid #1a2230;padding-top:4px;margin-top:2px;"><span>Created: ${s.created_at}</span></div>
                </div>
            </details>
            <div class="card-footer-actions">
                <a href="${calcUrl}" target="_blank" class="btn-calc-action">🧮 Open in Calculator</a>
            </div>
        `;
        return card;
    }

    // Helper: Create Compact Table Row Elements
    function createSignalRow(s) {
        const tr = document.createElement('tr');
        tr.setAttribute('data-id', s.id);
        tr.className = 'compact-main-row new-row-flash';
        tr.onclick = function(e) { toggleCompactRowDetails(s.id, e); };

        const kzHtml = getKillzoneBadge(s.created_at);
        const dirBadgeClass = (s.direction === 'LONG') ? 'badge-long' : 'badge-short';
        const statusBadgeClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');

        let aiHtml = '<span class="badge badge-ai-none">N/A</span>';
        if (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined) {
            const score = parseFloat(s.ai_confidence_score);
            const scoreFmt = score.toFixed(1) + '%';
            if (score >= 75.0) aiHtml = `<span class="badge badge-ai-high">🔥 ${scoreFmt}</span>`;
            else if (score >= 60.0) aiHtml = `<span class="badge badge-ai-med">⚡ ${scoreFmt}</span>`;
            else aiHtml = `<span class="badge badge-ai-low">⚠️ ${scoreFmt}</span>`;
        }

        const entryLow = parseFloat(s.entry_zone_low) || 0;
        const entryHigh = parseFloat(s.entry_zone_high) || 0;
        const sl = parseFloat(s.stop_loss) || 0;
        let slDist = '';
        if (sl > 0) {
            let dist = 0;
            if (s.direction === 'LONG' && entryLow > 0) dist = ((entryLow - sl) / entryLow) * 100;
            else if (s.direction === 'SHORT' && entryHigh > 0) dist = ((sl - entryHigh) / entryHigh) * 100;
            if (dist > 0) slDist = `(-${dist.toFixed(1)}%)`;
        }

        const disp = (s.feat_displacement_score !== null && s.feat_displacement_score !== undefined) ? Math.round(parseFloat(s.feat_displacement_score) * 100) + '%' : '-';
        const vol = (s.feat_volume_ratio !== null && s.feat_volume_ratio !== undefined) ? parseFloat(s.feat_volume_ratio).toFixed(1) + 'x' : '-';

        const calcUrl = `calculator.php?symbol=${encodeURIComponent(s.symbol)}&direction=${encodeURIComponent(s.direction)}&entry=${encodeURIComponent(s.entry_zone_low)}&sl=${encodeURIComponent(s.stop_loss || '')}&tp=${encodeURIComponent(s.target_price)}&side=${encodeURIComponent(s.direction)}&exit=${encodeURIComponent(s.target_price)}&leverage=10`;

        tr.innerHTML = `
            <td>
                <div style="font-weight:600;color:#f8fafc;font-size:12px;">${s.created_at}</div>
                <div style="margin-top:2px;">${kzHtml}</div>
            </td>
            <td style="text-align:center;">
                <div style="font-weight:700;color:#f8fafc;font-size:13px;">${s.symbol}</div>
                <div style="display:flex;gap:4px;justify-content:center;align-items:center;margin-top:3px;">
                    <span class="badge ${dirBadgeClass}" style="font-size:10px;">${s.direction}</span>
                    <span class="tf-badge" style="font-size:10px;">${s.timeframe}</span>
                </div>
            </td>
            <td style="text-align:center;">
                ${aiHtml}
                <div style="font-size:10px;color:#8b949e;margin-top:3px;">Disp: ${disp} &bull; Vol: ${vol}</div>
            </td>
            <td>
                <div style="font-size:12px;font-weight:600;color:#f8fafc;">$${formatCryptoPrice(s.entry_zone_low)} - $${formatCryptoPrice(s.entry_zone_high)}</div>
                <div style="font-size:11px;color:#f6465d;font-family:monospace;margin-top:2px;">SL: $${formatCryptoPrice(s.stop_loss)} <span class="price-dist-sub">${slDist}</span></div>
            </td>
            <td>
                <div style="font-size:12px;font-weight:600;color:#0ecb81;font-family:monospace;">TP1: $${formatCryptoPrice(s.target_price)} <span class="rr-tag">2.0R</span></div>
                <div style="font-size:11px;color:#38bdf8;font-family:monospace;margin-top:2px;">TP2: ${s.target_price_2 ? '$' + formatCryptoPrice(s.target_price_2) : '-'} <span class="rr-tag">3.0R</span></div>
            </td>
            <td style="text-align:center;" onclick="event.stopPropagation()">
                <div style="display:flex;flex-direction:column;gap:4px;align-items:center;">
                    <div class="row-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>
                    <div style="display:flex;gap:4px;align-items:center;margin-top:2px;">
                        <a href="${calcUrl}" target="_blank" class="calc-pill-link" title="Open in Calculator">🧮 Calc</a>
                        <button type="button" class="btn-toggle-row-details" onclick="toggleCompactRowDetails(${s.id}, event)" title="Toggle deep SMC details">▾</button>
                    </div>
                </div>
            </td>
        `;

        // Details drawer row
        const detailsTr = document.createElement('tr');
        detailsTr.id = 'details-row-' + s.id;
        detailsTr.className = 'details-row';
        detailsTr.style.display = 'none';

        const htfScore = (s.feat_htf_score !== null && s.feat_htf_score !== undefined) ? parseFloat(s.feat_htf_score) : (s.feat_htf_aligned ? 70.0 : 30.0);
        let htfHtml = '';
        if (htfScore >= 90.0) htfHtml = '<span class="badge" style="background:rgba(14,203,129,0.18);border:1px solid #0ecb81;color:#0ecb81;font-weight:700;">100% 🟢</span>';
        else if (htfScore >= 60.0) htfHtml = '<span class="badge" style="background:rgba(240,185,11,0.18);border:1px solid #f0b90b;color:#f0b90b;font-weight:700;">70% 🟡</span>';
        else if (htfScore >= 40.0) htfHtml = '<span class="badge" style="background:rgba(139,148,158,0.18);border:1px solid #8b949e;color:#8b949e;font-weight:700;">Chop ⚪</span>';
        else htfHtml = '<span class="badge" style="background:rgba(246,70,93,0.18);border:1px solid #f6465d;color:#f6465d;font-weight:700;">Counter 🔴</span>';

        const oteHtml = (s.feat_in_ote_zone && parseInt(s.feat_in_ote_zone, 10) === 1) ? '<span class="badge" style="background:rgba(240,185,11,0.15);border:1px solid rgba(240,185,11,0.3);color:#f0b90b;font-size:10px;">🎯 OTE</span>' : '';
        const smtHtml = (s.feat_has_smt && parseInt(s.feat_has_smt, 10) === 1) ? '<span class="badge" style="background:rgba(168,85,247,0.15);border:1px solid rgba(168,85,247,0.3);color:#c084fc;font-size:10px;">⚡ SMT</span>' : '';

        let drHtml = '-';
        if (s.feat_is_discount_premium !== null && s.feat_is_discount_premium !== undefined) {
            const drVal = parseFloat(s.feat_is_discount_premium);
            const drPct = Math.round(drVal * 100) + '%';
            drHtml = (drVal <= 0.50) ? `<span class="badge" style="background:rgba(14,203,129,0.15);border:1px solid rgba(14,203,129,0.3);color:#0ecb81;">Discount ${drPct}</span>`
                                     : `<span class="badge" style="background:rgba(246,70,93,0.15);border:1px solid rgba(246,70,93,0.3);color:#f6465d;">Premium ${drPct}</span>`;
        }

        const isSwept = (s.feat_liquidity_swept && parseInt(s.feat_liquidity_swept, 10) === 1) || (s.signal_type && s.signal_type.indexOf('LIQUIDITY_SWEEP') !== -1);
        const sweepHtml = isSwept ? '<span class="badge" style="background:rgba(56,189,248,0.15);border:1px solid rgba(56,189,248,0.3);color:#38bdf8;">✔ Swept</span>' : '<span style="color:#8b949e;">-</span>';

        let qtyStr = '-';
        let marginStr = '0.00';
        if (s.pos_size_qty && parseFloat(s.pos_size_qty) > 0) {
            const rawQty = parseFloat(s.pos_size_qty);
            qtyStr = rawQty >= 1000 ? Math.round(rawQty).toLocaleString('en-US') : rawQty.toFixed(4);
            marginStr = s.pos_margin_usd ? parseFloat(s.pos_margin_usd).toFixed(2) : '0.00';
        }

        const fvgAtr = (s.feat_fvg_atr !== null && s.feat_fvg_atr !== undefined) ? parseFloat(s.feat_fvg_atr).toFixed(1) + 'x' : '-';

        detailsTr.innerHTML = `
            <td colspan="6">
                <div class="details-drawer">
                    <div class="details-col">
                        <div class="details-col-title">🌐 HTF Matrix &amp; Bias</div>
                        <div>Score: <b>${htfScore}%</b> ${htfHtml}</div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">1D: ${s.htf_daily_bias || '-'} &bull; 4H: ${s.htf_4h_bias || '-'}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">📐 SMC Pattern</div>
                        <div><code>${s.signal_type}</code></div>
                        <div style="margin-top:3px;display:flex;gap:4px;flex-wrap:wrap;">${oteHtml}${smtHtml}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">🎯 Structure &amp; Liquidity</div>
                        <div>${drHtml} &bull; ${sweepHtml}</div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">Disp: ${disp} &bull; Vol: ${vol} &bull; ATR: ${fvgAtr}</div>
                    </div>
                    <div class="details-col">
                        <div class="details-col-title">⚖️ Sizing &amp; Risk (10x)</div>
                        <div>Qty: <b style="color:#f8fafc;font-family:monospace;">${qtyStr}</b></div>
                        <div style="color:#8b949e;font-size:11px;margin-top:2px;">$${marginStr} margin &bull; $20.00 risk</div>
                    </div>
                </div>
            </td>
        `;

        return [tr, detailsTr];
    }

    // Helper: Update Existing Card
    function updateExistingCard(sid, s) {
        const card = document.getElementById('card-' + sid) || document.querySelector(`.signal-card[data-id="${sid}"]`);
        if (!card) return;

        const cardStatusWrap = card.querySelector('.card-status-wrap') || card.querySelector('.card-header-badges');
        const outcomeWrap = card.querySelector('.outcome-badge-wrap');

        const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);

        let changed = false;
        if (cardStatusWrap) {
            const targetEl = card.querySelector('.card-status-wrap') || cardStatusWrap;
            if (targetEl.innerHTML.trim() !== newBadgeHtml.trim()) {
                targetEl.innerHTML = newBadgeHtml;
                const badgeEl = targetEl.querySelector('.badge-outcome');
                if (badgeEl) {
                    if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') {
                        badgeEl.classList.add('badge-flash-green');
                    } else if (s.outcome === 'SL_HIT') {
                        badgeEl.classList.add('badge-flash-red');
                    }
                }
                changed = true;
            }
        }

        if (outcomeWrap) {
            let outcomeBadgeHtml = '';
            const outcome = s.outcome || 'NONE';
            if (outcome === 'TP2_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">● TP2 HIT (+3.0R)</span>';
            else if (outcome === 'TP1_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">● TP1 HIT (+2.0R)</span>';
            else if (outcome === 'SL_HIT') outcomeBadgeHtml = '<span class="badge badge-sl">● SL HIT (-1.0R)</span>';
            else if (outcome === 'ACTIVE' || outcome === 'IN_TRADE') outcomeBadgeHtml = '<span class="badge badge-active">● IN TRADE (ACTIVE)</span>';
            else if (s.status === 'PENDING') outcomeBadgeHtml = '<span class="badge badge-invalidated">○ PENDING ENTRY</span>';
            else outcomeBadgeHtml = '<span class="badge badge-invalidated">○ EXPIRED</span>';

            if (outcomeWrap.innerHTML.trim() !== outcomeBadgeHtml.trim()) {
                outcomeWrap.innerHTML = outcomeBadgeHtml;
                changed = true;
            }
        }

        if (changed) {
            const isPositive = (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT');
            const isNegative = (s.outcome === 'SL_HIT');
            card.classList.remove('card-flash-green', 'card-flash-red');
            void card.offsetWidth;
            if (isPositive) card.classList.add('card-flash-green');
            else if (isNegative) card.classList.add('card-flash-red');
        }
    }

    // Helper: Update Existing Row
    function updateExistingRow(sid, s) {
        const tbody = document.getElementById('signalsTableBody');
        if (!tbody) return;
        const existingRow = tbody.querySelector(`tr[data-id="${sid}"]`);
        if (!existingRow) return;

        const statusCell = existingRow.children[5];
        if (statusCell) {
            let wrap = statusCell.querySelector('.row-status-wrap');
            if (!wrap) wrap = statusCell.firstElementChild;
            if (wrap) {
                const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);
                if (wrap.innerHTML.trim() !== newBadgeHtml.trim()) {
                    wrap.innerHTML = newBadgeHtml;
                    const badgeEl = wrap.querySelector('.badge-outcome');
                    if (badgeEl) {
                        if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') {
                            badgeEl.classList.add('badge-flash-green');
                        } else if (s.outcome === 'SL_HIT') {
                            badgeEl.classList.add('badge-flash-red');
                        }
                    }
                    flashRow(existingRow);
                }
            }
        }
    }

    // Helper: Institutional cryptocurrency price formatter for micro and major assets

    function formatCryptoPrice(val) {

        if (val === null || val === undefined || isNaN(val) || val === '') return '-';

        const num = parseFloat(val);

        const abs = Math.abs(num);

        if (abs === 0) return '0.00';

        if (abs < 0.0001) return num.toFixed(7);

        if (abs < 0.01) return num.toFixed(6);

        if (abs < 1.0) return num.toFixed(4);

        return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    }



    // 3A. Direct Client-Side Live Ticker & Derivatives Ingestion (Bypasses PHP/cURL Latency)

    const TARGET_PAIRS = {

        'BTCUSDT': 1, 'ETHUSDT': 1, 'SOLUSDT': 1,

        'PARTIUSDT': 1, 'JELLYJELLYUSDT': 1, 'NIGHTUSDT': 1, 'HOMEUSDT': 1,

        'TURBOUSDT': 1, 'ANIMEUSDT': 1, 'TAKEUSDT': 1, 'ICNTUSDT': 1,

        'PIPPINUSDT': 1, 'CCUSDT': 1, 'DASHUSDT': 1, 'PUMPUSDT': 1,

        'UAIUSDT': 1, 'JASMYUSDT': 1

    };
    let isClientTickerPolling = false;

    async function pollBinanceClientSide() {
        if (isClientTickerPolling) return;
        isClientTickerPolling = true;

        try {
            // Concurrent direct fetch to Binance Futures CDN with CORS
            const [tickerRes, premiumRes] = await Promise.allSettled([
                fetch('https://fapi.binance.com/fapi/v1/ticker/24hr', { mode: 'cors', cache: 'no-store' }),
                fetch('https://fapi.binance.com/fapi/v1/premiumIndex', { mode: 'cors', cache: 'no-store' })
            ]);

            // 1. Process 24hr Ticker (Price, 24h Change %, High, Low, Volume)
            if (tickerRes.status === 'fulfilled' && tickerRes.value.ok) {
                const tickerList = await tickerRes.value.json();
                if (Array.isArray(tickerList)) {
                    tickerList.forEach(function(t) {
                        if (t && TARGET_PAIRS[t.symbol]) {
                            const sym = t.symbol;
                            const priceEl = document.getElementById('price-' + sym);
                            const changeEl = document.getElementById('change-' + sym);

                            if (t.lastPrice !== undefined && t.lastPrice !== null) {
                                const newPrice = parseFloat(t.lastPrice);
                                const prevPrice = prevPrices[sym];

                                if (priceEl) {
                                    if (prevPrice !== undefined && prevPrice !== null && prevPrice !== newPrice) {
                                        flashElement(priceEl, newPrice > prevPrice ? 'flash-green' : 'flash-red');
                                    }
                                    prevPrices[sym] = newPrice;
                                    priceEl.textContent = '$' + formatCryptoPrice(newPrice);
                                }
                            }

                            if (changeEl && t.priceChangePercent !== undefined && t.priceChangePercent !== null) {
                                const chg = parseFloat(t.priceChangePercent);
                                changeEl.textContent = (chg >= 0 ? '+' : '') + chg.toFixed(2) + '% (24h)';
                                changeEl.style.color = chg >= 0 ? '#0ecb81' : '#f6465d';
                            }
                        }
                    });
                }
            }

            // 2. Process Live Funding Rates from premiumIndex
            if (premiumRes.status === 'fulfilled' && premiumRes.value.ok) {
                const premiumList = await premiumRes.value.json();
                if (Array.isArray(premiumList)) {
                    premiumList.forEach(function(p) {
                        if (p && TARGET_PAIRS[p.symbol]) {
                            const fundingEl = document.getElementById('funding-' + p.symbol);
                            if (fundingEl && p.lastFundingRate !== undefined && p.lastFundingRate !== null) {
                                const fVal = parseFloat(p.lastFundingRate) * 100;
                                fundingEl.textContent = (fVal >= 0 ? '+' : '') + fVal.toFixed(4) + '%';
                                fundingEl.style.color = fVal >= 0 ? '#0ecb81' : '#f6465d';
                            }
                        }
                    });
                }
            }
        } catch (e) {
            // Silently fallback to server telemetry cache if browser is offline or throttled
        } finally {
            isClientTickerPolling = false;
        }
    }

    // 3B. Bot Internal Telemetry Poller (Every 3 seconds)
    let isPolling = false;
    async function pollLiveFeed() {
        if (isPolling) return;
        isPolling = true;

        try {
            const resp = await fetch('api/live_feed.php?t=' + Date.now(), { cache: 'no-store' });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();

            // A. Resync Colombo Standard Time
            if (data.colombo_time) {
                currentServerTime = new Date(data.colombo_time.replace(/-/g, '/'));
            }

            // B. Update Performance Analytics Panel in Real-Time
            if (data.analytics) {
                const a = data.analytics;

                // 1. Win Rate
                const statWinRate = document.getElementById('stat-win-rate');
                if (statWinRate && a.win_rate !== undefined) {
                    const wrFmt = parseFloat(a.win_rate).toFixed(1) + '%';
                    if (statWinRate.textContent.trim() !== wrFmt) {
                        statWinRate.textContent = wrFmt;
                        statWinRate.style.color = (a.win_rate >= 50.0) ? '#0ecb81' : '#f59e0b';
                        flashStat(statWinRate);
                    }
                }

                // 2. Net Realized PnL
                const statNetPnl = document.getElementById('stat-net-pnl');
                if (statNetPnl && a.net_pnl_r !== undefined) {
                    const pnlVal = parseFloat(a.net_pnl_r);
                    const pnlFmt = (pnlVal >= 0 ? '+' : '') + pnlVal.toFixed(2) + ' R';
                    if (statNetPnl.textContent.trim() !== pnlFmt) {
                        statNetPnl.textContent = pnlFmt;
                        statNetPnl.style.color = (pnlVal >= 0) ? '#0ecb81' : '#f6465d';
                        flashStat(statNetPnl);
                    }
                }

                // 3. Take Profit Hits
                const statTpTotal = document.getElementById('stat-tp-total');
                const statTpBreakdown = document.getElementById('stat-tp-breakdown');
                const statTpHits = document.getElementById('stat-tp-hits');
                if (statTpTotal && a.tp1_hits !== undefined && a.tp2_hits !== undefined) {
                    const totalTp = a.tp1_hits + a.tp2_hits;
                    if (statTpTotal.textContent.trim() !== String(totalTp)) {
                        statTpTotal.textContent = totalTp;
                        if (statTpBreakdown) {
                            statTpBreakdown.textContent = `(${a.tp1_hits}x TP1, ${a.tp2_hits}x TP2)`;
                        }
                        if (statTpHits) flashStat(statTpHits);
                    }
                }

                // 4. Stop Loss Hits
                const statSlTotal = document.getElementById('stat-sl-total');
                const statSlHits = document.getElementById('stat-sl-hits');
                if (statSlTotal && a.sl_hits !== undefined) {
                    if (statSlTotal.textContent.trim() !== String(a.sl_hits)) {
                        statSlTotal.textContent = a.sl_hits;
                        if (statSlHits) {
                            statSlHits.style.color = (a.sl_hits > 0) ? '#f6465d' : '#8b949e';
                            flashStat(statSlHits);
                        }
                    }
                }

                // 5. Open / Active Trades Box
                const statActiveTrades = document.getElementById('stat-active-trades');
                if (statActiveTrades && a.active_trades !== undefined) {
                    if (statActiveTrades.textContent.trim() !== String(a.active_trades)) {
                        statActiveTrades.textContent = a.active_trades;
                        flashStat(statActiveTrades);
                    }
                }

                // 6. Header Counts
                const statTotalClosed = document.getElementById('stat-total-closed');
                if (statTotalClosed && a.total_closed !== undefined) {
                    statTotalClosed.textContent = a.total_closed;
                }
                const statActiveHeader = document.getElementById('stat-active-header');
                if (statActiveHeader && a.active_trades !== undefined) {
                    statActiveHeader.textContent = a.active_trades;
                }
            }

            // C. Update AI / Autonomous Learning Progress & Regime
            if (data.ai_status) {
                const ai = data.ai_status;

                const aiGenBadge = document.getElementById('ai-gen-badge');
                if (aiGenBadge && ai.generation) {
                    aiGenBadge.textContent = 'Generation: ' + ai.generation;
                }

                const aiLastRetrain = document.getElementById('ai-last-retrain');
                if (aiLastRetrain && ai.last_retrain_time) {
                    aiLastRetrain.textContent = 'Last Self-Trained: ' + ai.last_retrain_time;
                }

                const aiProgressText = document.getElementById('ai-progress-text');
                if (aiProgressText && ai.trades_completed !== undefined && ai.trades_required !== undefined) {
                    aiProgressText.textContent = `${ai.trades_completed} / ${ai.trades_required} trades`;
                }

                const aiProgressFill = document.getElementById('ai-progress-fill');
                if (aiProgressFill && ai.progress_pct !== undefined) {
                    aiProgressFill.style.width = Math.min(100, Math.max(0, parseFloat(ai.progress_pct))) + '%';
                }

                const aiDefenseBadge = document.getElementById('ai-defense-badge');
                if (aiDefenseBadge) {
                    const isDrawdown = (ai.drawdown_active === 1);
                    aiDefenseBadge.className = 'defense-badge ' + (isDrawdown ? 'defense-active' : 'defense-normal');
                    if (isDrawdown) {
                        aiDefenseBadge.innerHTML = `🛡️ <b>DRAWDOWN DEFENSE ACTIVE:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (${ai.drawdown_remaining} trades remaining)`;
                    } else {
                        aiDefenseBadge.innerHTML = `✅ <b>OPTIMAL REGIME:</b> ${parseFloat(ai.risk_pct).toFixed(1)}% Risk / &ge;${parseFloat(ai.min_conf).toFixed(1)}% Filter (Consecutive SL: ${ai.consecutive_sl}/3)`;
                    }
                }
            }

            // D. Update Ticker Prices, 24h Change, Funding & OI (Server Cache Fallback)
            if (data.tickers) {
                for (const symbol in data.tickers) {
                    const t = data.tickers[symbol];
                    const priceEl = document.getElementById('price-' + symbol);
                    const changeEl = document.getElementById('change-' + symbol);
                    const fundingEl = document.getElementById('funding-' + symbol);
                    const oiEl = document.getElementById('oi-' + symbol);

                    // If client-side direct Binance poller hasn't populated prices yet, fallback to server cache
                    if (priceEl && (!prevPrices[symbol] || priceEl.textContent.includes('Connecting')) && t.price !== null && t.price !== undefined) {
                        const newPrice = parseFloat(t.price);
                        prevPrices[symbol] = newPrice;
                        priceEl.textContent = '$' + formatCryptoPrice(newPrice);
                    }

                    if (changeEl && changeEl.textContent.trim() === '-' && t.price_change_pct !== null && t.price_change_pct !== undefined) {
                        const chg = parseFloat(t.price_change_pct);
                        changeEl.textContent = (chg >= 0 ? '+' : '') + chg.toFixed(2) + '% (24h)';
                        changeEl.style.color = chg >= 0 ? '#0ecb81' : '#f6465d';
                    }

                    if (fundingEl && fundingEl.textContent.trim() === '-' && t.funding_rate !== null && t.funding_rate !== undefined) {
                        const fVal = parseFloat(t.funding_rate) * 100;
                        fundingEl.textContent = (fVal >= 0 ? '+' : '') + fVal.toFixed(4) + '%';
                        fundingEl.style.color = fVal >= 0 ? '#0ecb81' : '#f6465d';
                    }

                    if (oiEl && t.open_interest !== null && t.open_interest !== undefined) {
                        oiEl.textContent = Math.round(parseFloat(t.open_interest)).toLocaleString();
                    }
                }
            }

            // E. Update Heartbeat Telemetry Strip
            if (data.heartbeat) {
                const hb = data.heartbeat;
                const hbDot = document.getElementById('heartbeatDot');
                const hbTitle = document.getElementById('heartbeatTitle');
                const hbElapsed = document.getElementById('heartbeatElapsed');
                const hbTime = document.getElementById('heartbeatTime');
                const hbStatus = document.getElementById('heartbeatStatusText');

                if (hbDot) {
                    hbDot.className = 'pulse-dot ' + (hb.is_alive ? 'active' : 'idle');
                }
                if (hbTitle) {
                    hbTitle.textContent = hb.is_alive ? 'AUTONOMOUS SCANNER ACTIVE' : 'AUTONOMOUS SCANNER IDLE / STOPPED';
                    hbTitle.style.color = hb.is_alive ? '#0ecb81' : '#f59e0b';
                }
                if (hbElapsed) {
                    hbElapsed.textContent = hb.last_scan_ago || (hb.elapsed_sec ? hb.elapsed_sec + 's ago' : 'Never run');
                }
                if (hbTime && hb.last_scan_time) {
                    hbTime.textContent = hb.last_scan_time;
                }
                if (hbStatus && hb.status_msg) {
                    hbStatus.textContent = hb.status_msg;
                }
            }

            // F. Update Emergency High-Impact News Lockout Banner
            if (data.news_filter) {
                const nf = data.news_filter;
                const banner = document.getElementById('newsLockoutBanner');
                const titleEl = document.getElementById('newsLockoutEventTitle');
                const timeEl = document.getElementById('newsLockoutEventTime');
                const countdownEl = document.getElementById('newsLockoutCountdown');
                const windowEl = document.getElementById('newsLockoutWindow');

                if (banner) {
                    if (nf.lockout_active) {
                        banner.style.display = 'block';
                        if (titleEl && nf.active_event) titleEl.textContent = nf.active_event;
                        if (timeEl && nf.event_details && nf.event_details.event_time) timeEl.textContent = nf.event_details.event_time;
                        if (countdownEl) countdownEl.textContent = (nf.mins_remaining || 0) + 'm';
                        if (windowEl && nf.buffer_before) windowEl.textContent = '±' + nf.buffer_before + 'm';
                    } else {
                        banner.style.display = 'none';
                    }
                }
            }

            // G. Update Metric Counts
            if (data.counts) {
                const c = data.counts;
                const elTot = document.getElementById('count-total');
                const elPend = document.getElementById('count-pending');
                const elTrig = document.getElementById('count-triggered');
                const elInv = document.getElementById('count-invalidated');
                const elLong = document.getElementById('count-long');
                const elShort = document.getElementById('count-short');

                if (elTot && c.total !== undefined) elTot.textContent = c.total;
                if (elPend && c.pending !== undefined) elPend.textContent = c.pending;
                if (elTrig && c.triggered !== undefined) elTrig.textContent = c.triggered;
                if (elInv && c.invalidated !== undefined) elInv.textContent = c.invalidated;
                if (elLong && c.long_count !== undefined) elLong.textContent = c.long_count;
                if (elShort && c.short_count !== undefined) elShort.textContent = c.short_count;
            }

            // H. Smart DOM Diffing without Full Page Refresh (Cards & Compact Table)
            if (data.latest_signals && Array.isArray(data.latest_signals)) {
                const cardsGrid = document.getElementById('signalsCardsGrid');
                const tbody = document.getElementById('signalsTableBody');

                const reversed = [...data.latest_signals].reverse();
                reversed.forEach(function(s) {
                    const sid = parseInt(s.id, 10);
                    if (!knownSignalIds.has(sid)) {
                        const matchSymbol = (filterSymbol === 'ALL' || filterSymbol === s.symbol);
                        const matchStatus = (filterStatus === 'ALL' || filterStatus === s.status);
                        let matchOutcome = (filterOutcome === 'ALL');
                        if (filterOutcome === 'WINNERS') matchOutcome = (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT');
                        else if (filterOutcome === 'LOSERS') matchOutcome = (s.outcome === 'SL_HIT');
                        else if (filterOutcome === 'ACTIVE') matchOutcome = (s.outcome === 'ACTIVE');

                        let matchAi = (filterAi === 'ALL');
                        const aiScore = s.ai_confidence_score !== null ? parseFloat(s.ai_confidence_score) : 0;
                        if (filterAi === 'HIGH') matchAi = (aiScore >= 75.0);
                        else if (filterAi === 'QUALIFIED') matchAi = (aiScore >= minAiConf);
                        else if (filterAi === 'LOW') matchAi = (aiScore < minAiConf);

                        if (matchSymbol && matchStatus && matchOutcome && matchAi) {
                            const emptyCard = document.getElementById('empty-cards-placeholder');
                            if (emptyCard) emptyCard.remove();
                            const emptyRow = document.getElementById('empty-signals-row');
                            if (emptyRow) emptyRow.remove();

                            if (cardsGrid) {
                                const newCard = createSignalCard(s);
                                cardsGrid.insertBefore(newCard, cardsGrid.firstChild);
                            }
                            if (tbody) {
                                const [mainRow, detailsRow] = createSignalRow(s);
                                tbody.insertBefore(detailsRow, tbody.firstChild);
                                tbody.insertBefore(mainRow, tbody.firstChild);
                            }

                            knownSignalIds.add(sid);
                            updateTableVisibility();
                        }
                    } else {
                        // Existing signal: Update status & outcome in both views
                        updateExistingCard(sid, s);
                        updateExistingRow(sid, s);
                    }
                });
            }

        } catch (err) {
            // Silently handle temporary network jitter during 3s polling
        } finally {
            isPolling = false;
        }
    }

    // Fast-sync on browser tab re-focus (Page Visibility API)
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            pollBinanceClientSide();
            pollLiveFeed();
        }
    });

        // Instant Live Search Input Event Handling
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
    switchSignalsView(savedSignalsView);

    // Initial table & cards visibility calibration
    updateTableVisibility();

    // Immediate direct client-side Binance ticker fetch (300ms), recurring every 2s
    setTimeout(pollBinanceClientSide, 300);
    setInterval(pollBinanceClientSide, 2000);

    // Initial bot internal telemetry poll (800ms), recurring every 3s
    setTimeout(pollLiveFeed, 800);
    setInterval(pollLiveFeed, 3000);
})();
