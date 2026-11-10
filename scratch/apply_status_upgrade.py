# -*- coding: utf-8 -*-
"""
Apply dynamic outcome evaluation badge upgrade across index.php and assets/js/live_core.js.
Preserves 100% of smc_signals data and all DOM element IDs.
"""
import re
import sys

def update_index_php():
    with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()

    # 1. Add renderTradeOutcomeBadgeHtml helper before renderSignalCardHtml
    outcome_helper = """
if (!function_exists('renderTradeOutcomeBadgeHtml')) {
    function renderTradeOutcomeBadgeHtml(string $status, ?string $outcome, ?float $pnlR = null): string {
        $out = strtoupper(trim((string)$outcome));
        $stat = strtoupper(trim($status));

        if ($out === 'TP1_HIT') {
            $pnl = ($pnlR !== null && $pnlR > 0) ? sprintf('+%.1fR', $pnlR) : '+2.0R';
            return '<span class="badge-outcome badge-tp1">🎯 TP1 HIT (' . $pnl . ')</span>';
        }
        if ($out === 'TP2_HIT') {
            $pnl = ($pnlR !== null && $pnlR > 0) ? sprintf('+%.1fR', $pnlR) : '+3.0R';
            return '<span class="badge-outcome badge-tp2">🎯 TP2 HIT (' . $pnl . ')</span>';
        }
        if ($out === 'SL_HIT') {
            return '<span class="badge-outcome badge-sl">🛑 SL HIT (-1.0R)</span>';
        }
        if ($stat === 'TRIGGERED' && ($out === 'IN_TRADE' || $out === 'ACTIVE' || empty($out) || $out === 'NONE')) {
            return '<span class="badge-outcome badge-intrade">⚡ IN TRADE</span>';
        }
        if ($stat === 'PENDING') {
            return '<span class="badge-outcome badge-pending">⏳ PENDING</span>';
        }
        if ($stat === 'INVALIDATED') {
            return '<span class="badge-outcome badge-invalidated">✕ INVALIDATED</span>';
        }

        return '<span class="badge-outcome badge-pending">' . htmlspecialchars($stat ?: 'PENDING') . '</span>';
    }
}
"""
    if 'renderTradeOutcomeBadgeHtml' not in content:
        content = content.replace(
            "if (!function_exists('renderSignalCardHtml')) {",
            outcome_helper + "\nif (!function_exists('renderSignalCardHtml')) {"
        )

    # 2. Update renderSignalCardHtml to use renderTradeOutcomeBadgeHtml
    old_card_status = ". '<span class=\"badge ' . $statusClass . ' status-pill\">' . $status . '</span>'"
    new_card_status = ". '<div class=\"card-status-wrap\">' . renderTradeOutcomeBadgeHtml($status, $outcome, isset($s['pnl_r']) ? (float)$s['pnl_r'] : null) . '</div>'"
    content = content.replace(old_card_status, new_card_status)

    # 3. Update renderCompactTableRowHtml to use renderTradeOutcomeBadgeHtml
    old_row_status = ". '<span class=\"badge ' . $statusClass . '\" style=\"font-size:10px;\">' . $status . '</span>'"
    new_row_status = ". '<div class=\"row-status-wrap\">' . renderTradeOutcomeBadgeHtml($status, $outcome, isset($s['pnl_r']) ? (float)$s['pnl_r'] : null) . '</div>'"
    content = content.replace(old_row_status, new_row_status)

    # 4. Add CSS styles for outcome badges and animations
    badge_css = """
        /* Dynamic Trade Outcome Badges */
        .badge-outcome {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            white-space: nowrap;
            transition: all var(--transition-normal);
        }
        .badge-outcome.badge-tp1 {
            background: rgba(16, 185, 129, 0.18) !important;
            border: 1px solid var(--accent-green) !important;
            color: var(--accent-green) !important;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.35);
        }
        .badge-outcome.badge-tp2 {
            background: rgba(6, 182, 212, 0.18) !important;
            border: 1px solid var(--accent-cyan) !important;
            color: var(--accent-cyan) !important;
            box-shadow: 0 0 10px rgba(6, 182, 212, 0.35);
        }
        .badge-outcome.badge-sl {
            background: rgba(244, 63, 94, 0.18) !important;
            border: 1px solid var(--accent-red) !important;
            color: var(--accent-red) !important;
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.35);
        }
        .badge-outcome.badge-intrade {
            background: rgba(14, 165, 233, 0.18) !important;
            border: 1px solid #0ea5e9 !important;
            color: #38bdf8 !important;
            box-shadow: 0 0 10px rgba(14, 165, 233, 0.35);
            animation: pulse-dot-cyan 2.5s infinite ease-in-out;
        }
        .badge-outcome.badge-pending {
            background: rgba(245, 158, 11, 0.14) !important;
            border: 1px solid rgba(245, 158, 11, 0.45) !important;
            color: var(--accent-amber) !important;
        }
        .badge-outcome.badge-invalidated {
            background: rgba(148, 163, 184, 0.1) !important;
            border: 1px solid rgba(148, 163, 184, 0.25) !important;
            color: var(--text-secondary) !important;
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
            '/* Footer */',
            badge_css + '\n        /* Footer */'
        )

    # 5. Add JavaScript getTradeOutcomeBadgeHtml helper function in inline script
    js_helper = """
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
"""

    if 'function getTradeOutcomeBadgeHtml' not in content:
        content = content.replace(
            "// Helper: Create Trading Card DOM Element",
            js_helper + "\n    // Helper: Create Trading Card DOM Element"
        )

    # 6. Update createSignalCard in JS
    old_card_js_badge = '<span class="badge ${statusBadgeClass} status-pill">${s.status}</span>'
    new_card_js_badge = '<div class="card-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>'
    content = content.replace(old_card_js_badge, new_card_js_badge)

    # 7. Update createSignalRow in JS
    old_row_js_badge = '<span class="badge ${statusBadgeClass}" style="font-size:10px;">${s.status}</span>'
    new_row_js_badge = '<div class="row-status-wrap">${getTradeOutcomeBadgeHtml(s.status, s.outcome, s.pnl_r)}</div>'
    content = content.replace(old_row_js_badge, new_row_js_badge)

    # 8. Update updateExistingCard in JS
    old_update_card = """    // Helper: Update Existing Card
    function updateExistingCard(sid, s) {
        const card = document.getElementById('card-' + sid);
        if (!card) return;

        const statusPill = card.querySelector('.status-pill');
        const outcomeWrap = card.querySelector('.outcome-badge-wrap');

        const statusClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');
        const newStatusText = s.status;

        let outcomeBadgeHtml = '';
        const outcome = s.outcome || 'NONE';
        if (outcome === 'TP2_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP2 HIT (+3.0R)</span>';
        else if (outcome === 'TP1_HIT') outcomeBadgeHtml = '<span class="badge badge-tp">&#x25CF; TP1 HIT (+2.0R)</span>';
        else if (outcome === 'SL_HIT') outcomeBadgeHtml = '<span class="badge badge-sl">&#x25CF; SL HIT (-1.0R)</span>';
        else if (outcome === 'ACTIVE') outcomeBadgeHtml = '<span class="badge badge-active">&#x25CF; IN TRADE (ACTIVE)</span>';
        else if (s.status === 'PENDING') outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; PENDING ENTRY</span>';
        else outcomeBadgeHtml = '<span class="badge badge-invalidated">&#x25CB; EXPIRED</span>';

        let changed = false;
        if (statusPill && statusPill.textContent.trim() !== newStatusText) {
            statusPill.className = 'badge ' + statusClass + ' status-pill';
            statusPill.textContent = newStatusText;
            changed = true;
        }
        if (outcomeWrap && outcomeWrap.innerHTML.trim() !== outcomeBadgeHtml.trim()) {
            outcomeWrap.innerHTML = outcomeBadgeHtml;
            changed = true;
        }

        if (changed) {
            const isPositive = (outcome === 'TP1_HIT' || outcome === 'TP2_HIT');
            const isNegative = (outcome === 'SL_HIT');
            card.classList.remove('card-flash-green', 'card-flash-red');
            void card.offsetWidth;
            if (isPositive) card.classList.add('card-flash-green');
            else if (isNegative) card.classList.add('card-flash-red');
        }
    }"""

    new_update_card = """    // Helper: Update Existing Card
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
    }"""

    content = content.replace(old_update_card, new_update_card)

    # 9. Update updateExistingRow in JS
    old_update_row = """    // Helper: Update Existing Row
    function updateExistingRow(sid, s) {
        const tbody = document.getElementById('signalsTableBody');
        if (!tbody) return;
        const existingRow = tbody.querySelector(`tr[data-id="${sid}"]`);
        if (!existingRow) return;

        const statusCell = existingRow.children[5];
        if (statusCell) {
            const statusBadge = statusCell.querySelector('.badge');
            const statusClass = (s.status === 'PENDING') ? 'badge-pending' : ((s.status === 'TRIGGERED') ? 'badge-triggered' : 'badge-invalidated');
            if (statusBadge && statusBadge.textContent.trim() !== s.status) {
                statusBadge.className = 'badge ' + statusClass;
                statusBadge.textContent = s.status;
                flashRow(existingRow);
            }
        }
    }"""

    new_update_row = """    // Helper: Update Existing Row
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
    }"""

    content = content.replace(old_update_row, new_update_row)

    with open('index.php', 'w', encoding='utf-8') as f:
        f.write(content)

    print("index.php updated with dynamic outcome badges!")

if __name__ == '__main__':
    update_index_php()

