<?php
$file = 'c:/wamp64/www/Trading_bot/assets/js/live_core.js';
$content = file_get_contents($file);

// Replace from 'window.knownSignalIds = window.knownSignalIds || new Set();' to end of 'processSignalAlerts'
$search_start = 'window.knownSignalIds = window.knownSignalIds || new Set();';
$search_end = '    // =========================================================================' . "\n" . '    // 7. Main Telemetry Poller (3s Interval)';

$is_crlf = (strpos($content, "\r\n") !== false);
if ($is_crlf) {
    $search_end = str_replace("\n", "\r\n", $search_end);
}

$pos_start = strpos($content, $search_start);
$pos_end = strpos($content, $search_end);

if ($pos_start === false || $pos_end === false) {
    die("Could not find start or end marker! pos_start=" . var_export($pos_start, true) . ", pos_end=" . var_export($pos_end, true) . "\n");
}

$replacement = <<<'JS'
    window.knownSignalIds = window.knownSignalIds || new Set();
    window.knownSignalOutcomes = window.knownSignalOutcomes || new Map();
    window.knownSignalStatuses = window.knownSignalStatuses || new Map();
    let isInitialIngestionDone = false;

    // Quietly ingest initial signals from DOM
    function quietIngestExistingDomSignals() {
        document.querySelectorAll('[data-id]').forEach(function(el) {
            const id = parseInt(el.getAttribute('data-id'), 10);
            if (!isNaN(id)) {
                window.knownSignalIds.add(id);
                const outcomeBadge = el.querySelector('.badge-outcome');
                if (outcomeBadge) {
                    const txt = outcomeBadge.textContent || '';
                    if (txt.includes('TP1')) {
                        window.knownSignalOutcomes.set(id, 'TP1_HIT');
                        window.knownSignalStatuses.set(id, 'TRIGGERED');
                    } else if (txt.includes('TP2')) {
                        window.knownSignalOutcomes.set(id, 'TP2_HIT');
                        window.knownSignalStatuses.set(id, 'TRIGGERED');
                    } else if (txt.includes('SL')) {
                        window.knownSignalOutcomes.set(id, 'SL_HIT');
                        window.knownSignalStatuses.set(id, 'TRIGGERED');
                    } else if (txt.includes('IN TRADE')) {
                        window.knownSignalOutcomes.set(id, 'ACTIVE');
                        window.knownSignalStatuses.set(id, 'TRIGGERED');
                    } else if (txt.includes('PENDING')) {
                        window.knownSignalStatuses.set(id, 'PENDING');
                        window.knownSignalOutcomes.set(id, 'NONE');
                    }
                }
            }
        });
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

    function processSignalAlerts(latestSignals) {
        if (!Array.isArray(latestSignals) || latestSignals.length === 0) return;

        // First execution: Quiet ingestion to prevent notification storms on page load
        if (!isInitialIngestionDone) {
            quietIngestExistingDomSignals();
            latestSignals.forEach(s => {
                const sid = parseInt(s.id, 10);
                if (!isNaN(sid)) {
                    window.knownSignalIds.add(sid);
                    window.knownSignalOutcomes.set(sid, (s.outcome || 'NONE').toUpperCase());
                    window.knownSignalStatuses.set(sid, (s.status || 'PENDING').toUpperCase());
                }
            });
            isInitialIngestionDone = true;
            return;
        }

        const alertsActive = isAlertsEnabled();

        // Process signals
        latestSignals.forEach(s => {
            const sid = parseInt(s.id, 10);
            if (isNaN(sid)) return;

            const curStatus = (s.status || 'PENDING').toUpperCase();
            const curOutcome = (s.outcome || 'NONE').toUpperCase();

            const entryLow = s.entry_zone_low ? parseFloat(s.entry_zone_low).toString() : '-';
            const entryHigh = s.entry_zone_high ? parseFloat(s.entry_zone_high).toString() : '-';
            const target = s.target_price ? parseFloat(s.target_price).toString() : '-';
            const aiScore = s.ai_confidence_score !== null && s.ai_confidence_score !== undefined
                ? parseFloat(s.ai_confidence_score).toFixed(1) + '%'
                : 'N/A';

            if (!window.knownSignalIds.has(sid)) {
                // 1. BRAND NEW SETUP DETECTED!
                window.knownSignalIds.add(sid);
                window.knownSignalOutcomes.set(sid, curOutcome);
                window.knownSignalStatuses.set(sid, curStatus);

                if (alertsActive) {
                    playNewSignalSound();

                    showDesktopNotification({
                        title: `⚡ NEW SETUP DETECTED: ${s.symbol} ${s.direction}`,
                        body: `Zone: ${entryLow} - ${entryHigh} | AI: ${aiScore}`,
                        tag: `signal-${sid}`,
                        signalId: sid
                    });
                }
            } else {
                // 2. EXISTING SIGNAL: Track Transitions
                const prevStatus = window.knownSignalStatuses.get(sid) || 'PENDING';
                const prevOutcome = window.knownSignalOutcomes.get(sid) || 'NONE';

                // A. Transition to IN TRADE (Order Filled)
                const isNowInTrade = (curStatus === 'TRIGGERED' || curOutcome === 'ACTIVE' || curOutcome === 'IN_TRADE');
                const wasPending = (prevStatus === 'PENDING' && prevOutcome === 'NONE');

                if (isNowInTrade && wasPending && curOutcome !== 'TP1_HIT' && curOutcome !== 'TP2_HIT' && curOutcome !== 'SL_HIT') {
                    window.knownSignalStatuses.set(sid, curStatus);
                    window.knownSignalOutcomes.set(sid, curOutcome);

                    if (alertsActive) {
                        playOrderFilledSound();

                        showDesktopNotification({
                            title: `⚡ ORDER FILLED: ${s.symbol} ${s.direction} is now IN TRADE`,
                            body: `${s.symbol} ${s.direction} filled at entry zone ${entryLow} - ${entryHigh}`,
                            tag: `order-filled-${sid}`,
                            signalId: sid
                        });
                    }
                }
                // B. Transition to TP1_HIT / TP2_HIT
                else if ((curOutcome === 'TP1_HIT' || curOutcome === 'TP2_HIT') && prevOutcome !== 'TP1_HIT' && prevOutcome !== 'TP2_HIT') {
                    window.knownSignalStatuses.set(sid, curStatus);
                    window.knownSignalOutcomes.set(sid, curOutcome);

                    if (alertsActive) {
                        playTpHitSound();
                        const pnl = s.pnl_r ? parseFloat(s.pnl_r).toFixed(1) : (curOutcome === 'TP2_HIT' ? '3.0' : '2.0');
                        showDesktopNotification({
                            title: `🎯 TP HIT: ${s.symbol} (+${pnl}R)`,
                            body: `Take profit target achieved! Outcome: ${curOutcome}`,
                            tag: `tp-${sid}`,
                            signalId: sid
                        });
                    }
                }
                // C. Transition to SL_HIT
                else if (curOutcome === 'SL_HIT' && prevOutcome !== 'SL_HIT') {
                    window.knownSignalStatuses.set(sid, curStatus);
                    window.knownSignalOutcomes.set(sid, curOutcome);

                    if (alertsActive) {
                        playSlHitSound();
                        showDesktopNotification({
                            title: `🛑 SL HIT: ${s.symbol} (-1.0R)`,
                            body: `Stop loss touched at ${s.stop_loss || '-'}. Invalidation recorded.`,
                            tag: `sl-${sid}`,
                            signalId: sid
                        });
                    }
                } else {
                    window.knownSignalStatuses.set(sid, curStatus);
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
    }

JS;

if ($is_crlf) {
    $replacement = str_replace("\n", "\r\n", $replacement);
}

$new_content = substr($content, 0, $pos_start) . $replacement . "\n" . substr($content, $pos_end);
if ($is_crlf) {
    $new_content = str_replace("\n    // =========================================================================\r\n    // 7. Main Telemetry Poller", "\r\n    // =========================================================================\r\n    // 7. Main Telemetry Poller", $new_content);
}

// Also update LiveAlerts export to include playOrderFilledSound
$export_old = "    window.LiveAlerts = {\n        playNewSignalSound,\n        playTpHitSound,";
$export_new = "    window.LiveAlerts = {\n        playNewSignalSound,\n        playOrderFilledSound,\n        playTpHitSound,";
if ($is_crlf) {
    $export_old = str_replace("\n", "\r\n", $export_old);
    $export_new = str_replace("\n", "\r\n", $export_new);
}
$new_content = str_replace($export_old, $export_new, $new_content);

file_put_contents($file, $new_content);
echo "Step 2 complete! New length: " . strlen($new_content) . "\n";

