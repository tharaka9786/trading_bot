# -*- coding: utf-8 -*-
"""
Add Desktop Notifications & Synthesized Audio Chimes UI to index.php.
"""
import re
import sys

def main():
    with open('index.php', 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()

    # 1. Add CSS rules for alert buttons
    alert_css = """
        /* Notification Alert Controls */
        .btn-alerts-toggle {
            transition: all var(--transition-normal);
        }
        .btn-alerts-active {
            border-color: rgba(16, 185, 129, 0.5) !important;
            color: #10B981 !important;
            background: rgba(16, 185, 129, 0.12) !important;
            box-shadow: 0 0 16px rgba(16, 185, 129, 0.25) !important;
        }
        .btn-alerts-blocked {
            border-color: rgba(244, 63, 94, 0.4) !important;
            color: #F43F5E !important;
            background: rgba(244, 63, 94, 0.08) !important;
        }
        .btn-test-sound {
            border-color: rgba(6, 182, 212, 0.35) !important;
            color: var(--accent-cyan) !important;
            background: rgba(6, 182, 212, 0.08) !important;
            transition: all var(--transition-fast);
        }
        .btn-test-sound:hover {
            background: rgba(6, 182, 212, 0.2) !important;
            border-color: var(--accent-cyan) !important;
            color: #FFF !important;
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.3) !important;
        }
    """

    if '.btn-alerts-active' not in content:
        content = content.replace(
            '/* Footer */',
            alert_css + '\n        /* Footer */'
        )

    # 2. Add buttons into .header-actions
    old_header_actions = """        <div class="header-actions">
            <!-- Manual Scan & Outcome Evaluation Trigger -->
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="run_scan">
                <button type="submit" class="btn btn-scan">⚡ Run Scan Now</button>
            </form>
            <a href="calculator.php" class="btn btn-secondary btn-calc-nav">🧮 Futures Calculator</a>"""

    new_header_actions = """        <div class="header-actions">
            <!-- Manual Scan & Outcome Evaluation Trigger -->
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="run_scan">
                <button type="submit" class="btn btn-scan">⚡ Run Scan Now</button>
            </form>
            <!-- Browser Desktop & Audio Alerts Controls -->
            <button type="button" id="btn-toggle-notifications" class="btn btn-secondary btn-alerts-toggle" title="Toggle Desktop & Audio Alerts">
                🔔 Enable Alerts
            </button>
            <button type="button" id="btn-test-alert" class="btn btn-secondary btn-test-sound" title="Preview Synthesized Audio & Desktop Notification">
                🔊 Test Alert Sound
            </button>
            <a href="calculator.php" class="btn btn-secondary btn-calc-nav">🧮 Futures Calculator</a>"""

    if 'id="btn-toggle-notifications"' not in content:
        content = content.replace(old_header_actions, new_header_actions)

    # 3. Add <a id="signal-card-ID"> in renderSignalCardHtml
    old_card_return = "return '<div class=\"signal-card ' . ($dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\">'"
    new_card_return = "return '<div class=\"signal-card ' . ($dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\"><a id=\"signal-card-' . $id . '\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>'"
    
    if 'id="signal-card-\' . $id' not in content:
        content = content.replace(old_card_return, new_card_return)

    # 4. In createSignalCard in JS, add the signal-card- anchor
    old_card_inner = "card.innerHTML = `\n            <div class=\"card-top-header\">"
    new_card_inner = "card.innerHTML = `<a id=\"signal-card-${s.id}\" style=\"position:absolute;top:0;left:0;visibility:hidden;\"></a>\n            <div class=\"card-top-header\">"
    if 'signal-card-${s.id}' not in content:
        content = content.replace(old_card_inner, new_card_inner)

    # 5. Share window.knownSignalIds
    old_known = """    // Known Signal IDs in current table
    const knownSignalIds = new Set();
    document.querySelectorAll('#signalsTable tbody tr[data-id]').forEach(function(row) {
        const id = parseInt(row.getAttribute('data-id'), 10);
        if (!isNaN(id)) {
            knownSignalIds.add(id);
        }
    });"""

    new_known = """    // Known Signal IDs in current table (synchronized with window.knownSignalIds)
    window.knownSignalIds = window.knownSignalIds || new Set();
    const knownSignalIds = window.knownSignalIds;
    document.querySelectorAll('#signalsTable tbody tr[data-id], #signalsCardsGrid .signal-card[data-id]').forEach(function(el) {
        const id = parseInt(el.getAttribute('data-id'), 10);
        if (!isNaN(id)) {
            knownSignalIds.add(id);
        }
    });"""

    content = content.replace(old_known, new_known)

    with open('index.php', 'w', encoding='utf-8') as f:
        f.write(content)

    print("index.php updated with alert controls successfully!")

if __name__ == '__main__':
    main()

