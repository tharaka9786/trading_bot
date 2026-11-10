# -*- coding: utf-8 -*-
"""
Update assets/js/live_core.js with dynamic trade outcome badges & DOM sync.
"""

def main():
    with open('assets/js/live_core.js', 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()

    # 1. Add outcome badge styles into ensureNewsBannerStyles
    badge_css = """
            .badge-outcome {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                padding: 3px 8px;
                border-radius: 6px;
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0.4px;
                white-space: nowrap;
                transition: all 0.25s ease;
            }
            .badge-outcome.badge-tp1 {
                background: rgba(16, 185, 129, 0.18) !important;
                border: 1px solid #10b981 !important;
                color: #10b981 !important;
                box-shadow: 0 0 10px rgba(16, 185, 129, 0.35);
            }
            .badge-outcome.badge-tp2 {
                background: rgba(6, 182, 212, 0.18) !important;
                border: 1px solid #06b6d4 !important;
                color: #06b6d4 !important;
                box-shadow: 0 0 10px rgba(6, 182, 212, 0.35);
            }
            .badge-outcome.badge-sl {
                background: rgba(244, 63, 94, 0.18) !important;
                border: 1px solid #f43f5e !important;
                color: #f43f5e !important;
                box-shadow: 0 0 10px rgba(244, 63, 94, 0.35);
            }
            .badge-outcome.badge-intrade {
                background: rgba(14, 165, 233, 0.18) !important;
                border: 1px solid #0ea5e9 !important;
                color: #38bdf8 !important;
                box-shadow: 0 0 10px rgba(14, 165, 233, 0.35);
            }
            .badge-outcome.badge-pending {
                background: rgba(245, 158, 11, 0.14) !important;
                border: 1px solid rgba(245, 158, 11, 0.45) !important;
                color: #f59e0b !important;
            }
            .badge-outcome.badge-invalidated {
                background: rgba(148, 163, 184, 0.1) !important;
                border: 1px solid rgba(148, 163, 184, 0.25) !important;
                color: #94a3b8 !important;
            }
            .badge-flash-green {
                animation: badgeFlashGreen 1.5s ease-out;
            }
            .badge-flash-red {
                animation: badgeFlashRed 1.5s ease-out;
            }
            @keyframes badgeFlashGreen {
                0% { transform: scale(1.15); box-shadow: 0 0 20px rgba(16, 185, 129, 0.85); }
                100% { transform: scale(1); }
            }
            @keyframes badgeFlashRed {
                0% { transform: scale(1.15); box-shadow: 0 0 20px rgba(244, 63, 94, 0.85); }
                100% { transform: scale(1); }
            }
"""

    if '.badge-outcome' not in content:
        content = content.replace(
            '.btn-alerts-active {',
            badge_css + '\n            .btn-alerts-active {'
        )

    # 2. Add getTradeOutcomeBadgeHtml helper function
    js_helper = """    // Helper: Dynamic Trade Outcome Badge Formatter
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
"""

    if 'function getTradeOutcomeBadgeHtml' not in content:
        content = content.replace(
            "function processSignalAlerts(latestSignals) {",
            js_helper + "\n    function processSignalAlerts(latestSignals) {"
        )

    # 3. Add DOM sync loop inside processSignalAlerts
    old_end_loop = """                } else {
                    window.knownSignalOutcomes.set(sid, curOutcome);
                }
            }
        });
    }"""

    new_end_loop = """                } else {
                    window.knownSignalOutcomes.set(sid, curOutcome);
                }
            }

            // Real-Time Dynamic DOM Badge Synchronization (Cards & Table)
            try {
                // Table Row update
                const row = document.querySelector(`tr[data-id="${sid}"]`) || document.querySelector(`tr[data-signal-id="${sid}"]`);
                if (row && row.children && row.children[5]) {
                    const wrap = row.children[5].querySelector('.row-status-wrap') || row.children[5].firstElementChild;
                    if (wrap) {
                        const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);
                        if (wrap.innerHTML.trim() !== newBadgeHtml.trim()) {
                            wrap.innerHTML = newBadgeHtml;
                            const b = wrap.querySelector('.badge-outcome');
                            if (b) {
                                if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') b.classList.add('badge-flash-green');
                                else if (s.outcome === 'SL_HIT') b.classList.add('badge-flash-red');
                            }
                        }
                    }
                }

                // Visual Card update
                const card = document.getElementById('card-' + sid) || document.querySelector(`.signal-card[data-id="${sid}"]`);
                if (card) {
                    const cardWrap = card.querySelector('.card-status-wrap') || card.querySelector('.card-header-badges');
                    if (cardWrap) {
                        const targetEl = card.querySelector('.card-status-wrap') || cardWrap;
                        const newBadgeHtml = getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r);
                        if (targetEl.innerHTML.trim() !== newBadgeHtml.trim()) {
                            targetEl.innerHTML = newBadgeHtml;
                            const b = targetEl.querySelector('.badge-outcome');
                            if (b) {
                                if (s.outcome === 'TP1_HIT' || s.outcome === 'TP2_HIT') b.classList.add('badge-flash-green');
                                else if (s.outcome === 'SL_HIT') b.classList.add('badge-flash-red');
                            }
                        }
                    }
                }
            } catch (domErr) {}
        });
    }"""

    content = content.replace(old_end_loop, new_end_loop)

    with open('assets/js/live_core.js', 'w', encoding='utf-8') as f:
        f.write(content)

    print("assets/js/live_core.js updated successfully with dynamic outcome badges & DOM sync!")

if __name__ == '__main__':
    main()

