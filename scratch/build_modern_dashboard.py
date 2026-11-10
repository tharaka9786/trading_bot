# -*- coding: utf-8 -*-
"""
Script to modernize index.php into an institutional-grade Dark Fintech UI.
"""
import sys

def main():
    with open('index.php.bak', 'r', encoding='utf-8', errors='ignore') as f:
        content = f.read()

    # Split at <!DOCTYPE html>
    doctype_idx = content.find('<!DOCTYPE html>')
    if doctype_idx == -1:
        print("Error: <!DOCTYPE html> not found!")
        sys.exit(1)

    php_preamble = content[:doctype_idx]

    # Enhance renderSignalCardHtml to include direction-accent classes if not already present
    if 'card-long-accent' not in php_preamble:
        php_preamble = php_preamble.replace(
            "return '<div class=\"signal-card ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\">'",
            "return '<div class=\"signal-card ' . ($dir === 'LONG' ? 'card-long-accent' : 'card-short-accent') . ' ' . $cardHiddenClass . '\" data-id=\"' . $id . '\" id=\"card-' . $id . '\">'"
        )

    # Build the modernized CSS stylesheet
    css_content = """
        /* ==========================================================================
           BINANCE SMC TRADING BOT - INSTITUTIONAL DARK FINTECH DESIGN SYSTEM
           Inspired by Binance Futures Pro, TradingView, and Linear
           ========================================================================== */

        :root {
            /* Typography */
            --font-ui: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: 'JetBrains Mono', "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace;

            /* Surfaces & Palette */
            --bg-canvas: #080B11;
            --bg-canvas-sub: #0D111A;
            --surface-card: rgba(18, 24, 38, 0.75);
            --surface-card-hover: rgba(24, 32, 50, 0.90);
            --surface-card-solid: #101522;
            --surface-border: rgba(255, 255, 255, 0.07);
            --surface-border-subtle: rgba(255, 255, 255, 0.04);
            --surface-border-hover: rgba(255, 255, 255, 0.16);

            /* Typography Colors */
            --text-primary: #F8FAFC;
            --text-secondary: #94A3B8;
            --text-muted: #64748B;
            --text-dim: #475569;

            /* Accent Colors */
            --accent-green: #10B981;
            --accent-green-bg: rgba(16, 185, 129, 0.12);
            --accent-green-border: rgba(16, 185, 129, 0.35);
            --accent-green-glow: rgba(16, 185, 129, 0.22);

            --accent-red: #F43F5E;
            --accent-red-bg: rgba(244, 63, 94, 0.12);
            --accent-red-border: rgba(244, 63, 94, 0.35);
            --accent-red-glow: rgba(244, 63, 94, 0.22);

            --accent-cyan: #06B6D4;
            --accent-cyan-bg: rgba(6, 182, 212, 0.12);
            --accent-cyan-border: rgba(6, 182, 212, 0.35);
            --accent-cyan-glow: rgba(6, 182, 212, 0.22);

            --accent-amber: #F59E0B;
            --accent-amber-bg: rgba(245, 158, 11, 0.12);
            --accent-amber-border: rgba(245, 158, 11, 0.35);
            --accent-amber-glow: rgba(245, 158, 11, 0.22);

            --accent-purple: #8B5CF6;
            --accent-purple-bg: rgba(139, 92, 246, 0.12);

            /* Radii & Transitions */
            --radius-sm: 6px;
            --radius-md: 10px;
            --radius-lg: 14px;
            --radius-pill: 9999px;
            --transition-fast: 0.15s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-normal: 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* Reset & Base Setup */
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-ui);
            background-color: var(--bg-canvas);
            background-image: 
                radial-gradient(at 50% 0%, rgba(6, 182, 212, 0.04) 0px, transparent 60%),
                radial-gradient(at 100% 100%, rgba(16, 185, 129, 0.03) 0px, transparent 50%),
                radial-gradient(at 0% 50%, rgba(139, 92, 246, 0.02) 0px, transparent 40%);
            background-attachment: fixed;
            color: var(--text-primary);
            padding: 24px 20px 60px 20px;
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .container {
            max-width: 1420px;
            margin: 0 auto;
        }

        /* Typography & Utility Helpers */
        .mono, code, pre, .price-val, .coordinate-val {
            font-family: var(--font-mono) !important;
            font-feature-settings: "tnum" 1, "zero" 1;
        }

        .text-green { color: var(--accent-green) !important; }
        .text-red { color: var(--accent-red) !important; }
        .text-cyan { color: var(--accent-cyan) !important; }
        .text-amber { color: var(--accent-amber) !important; }
        .text-purple { color: var(--accent-purple) !important; }
        .text-white { color: var(--text-primary) !important; }
        .text-muted { color: var(--text-secondary) !important; }

        /* Floating Glassy Header */
        .header {
            background: rgba(13, 17, 26, 0.85);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.45);
            position: relative;
        }

        .header-brand-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .brand-badge-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .brand-logo-glow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.09);
            padding: 6px 14px;
            border-radius: var(--radius-pill);
            box-shadow: 0 0 15px rgba(6, 182, 212, 0.15);
        }

        .brand-dot-pulse {
            width: 8px;
            height: 8px;
            background: var(--accent-cyan);
            border-radius: 50%;
            box-shadow: 0 0 8px var(--accent-cyan);
            animation: pulse-dot-cyan 2s infinite ease-in-out;
        }

        @keyframes pulse-dot-cyan {
            0% { transform: scale(0.9); box-shadow: 0 0 0 0 rgba(6, 182, 212, 0.7); }
            70% { transform: scale(1.1); box-shadow: 0 0 0 6px rgba(6, 182, 212, 0); }
            100% { transform: scale(0.9); box-shadow: 0 0 0 0 rgba(6, 182, 212, 0); }
        }

        .brand-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: 0.8px;
            background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 60%, #38BDF8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .brand-divider {
            color: var(--text-muted);
            font-weight: 700;
            font-size: 13px;
        }

        .brand-tag {
            font-size: 11px;
            font-weight: 700;
            color: var(--accent-amber);
            letter-spacing: 0.5px;
        }

        .header-title h1 {
            font-size: 22px;
            font-weight: 800;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-subline {
            font-size: 12.5px;
            color: var(--text-secondary);
            letter-spacing: 0.2px;
        }

        /* Telemetry Pills */
        .system-status-pills {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .telemetry-pill {
            font-size: 12px;
            color: var(--text-secondary);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(18, 24, 38, 0.8);
            border: 1px solid var(--surface-border);
            padding: 4px 10px;
            border-radius: var(--radius-pill);
            transition: border-color var(--transition-fast);
        }

        .telemetry-pill:hover {
            border-color: var(--surface-border-hover);
        }

        .telemetry-pill b {
            font-family: var(--font-mono);
            color: var(--text-primary);
            font-weight: 600;
            font-size: 12px;
        }

        .live-stream-pill {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--accent-green);
            font-weight: 700;
            font-size: 11px;
            letter-spacing: 0.4px;
        }

        .pairs-pill {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.3);
            color: var(--accent-amber);
            font-size: 11px;
            font-weight: 600;
        }

        /* Header Action Buttons */
        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-family: var(--font-ui);
            font-size: 12.5px;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all var(--transition-normal);
            white-space: nowrap;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn-scan {
            background: linear-gradient(135deg, #10B981 0%, #059669 100%);
            color: #FFFFFF;
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 0 16px rgba(16, 185, 129, 0.35);
        }

        .btn-scan:hover {
            box-shadow: 0 0 24px rgba(16, 185, 129, 0.55);
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-primary);
            border-color: var(--surface-border-hover);
        }

        .btn-calc-nav {
            border-color: rgba(245, 158, 11, 0.45);
            color: var(--accent-amber);
            background: rgba(245, 158, 11, 0.08);
        }

        .btn-calc-nav:hover {
            background: rgba(245, 158, 11, 0.18);
            border-color: var(--accent-amber);
            box-shadow: 0 0 14px rgba(245, 158, 11, 0.3);
            color: #FFF;
        }

        .btn-telegram {
            background: rgba(6, 182, 212, 0.1);
            border: 1px solid rgba(6, 182, 212, 0.35);
            color: var(--accent-cyan);
        }

        .btn-telegram:hover {
            background: rgba(6, 182, 212, 0.2);
            border-color: var(--accent-cyan);
            color: #FFF;
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.3);
        }

        .status-on { color: var(--accent-green); font-weight: 700; }
        .status-off { color: var(--accent-amber); font-weight: 700; }

        /* Notification Banner */
        .notice-banner {
            padding: 12px 18px;
            border-radius: var(--radius-md);
            margin-bottom: 20px;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .notice-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.4);
            color: #34D399;
        }

        .notice-error {
            background: rgba(244, 63, 94, 0.12);
            border: 1px solid rgba(244, 63, 94, 0.4);
            color: #FB7185;
        }

        /* News Lockout Banner */
        .news-lockout-banner {
            background: linear-gradient(90deg, rgba(244, 63, 94, 0.22) 0%, rgba(245, 158, 11, 0.16) 100%);
            border: 1px solid var(--accent-red);
            border-radius: var(--radius-md);
            padding: 14px 20px;
            margin-bottom: 22px;
            animation: pulse-lockout 2s infinite ease-in-out;
            box-shadow: 0 0 20px rgba(244, 63, 94, 0.3);
            backdrop-filter: blur(12px);
        }

        @keyframes pulse-lockout {
            0% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.4); border-color: rgba(244, 63, 94, 0.8); }
            50% { box-shadow: 0 0 22px 6px rgba(244, 63, 94, 0.65); border-color: #F43F5E; }
            100% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.4); border-color: rgba(244, 63, 94, 0.8); }
        }

        .news-banner-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .news-banner-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .news-banner-icon { font-size: 28px; }

        .news-banner-title {
            font-size: 13.5px;
            font-weight: 800;
            color: var(--accent-red);
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }

        .news-banner-sub {
            font-size: 12px;
            color: #CBD5E1;
            margin-top: 4px;
        }

        .news-countdown {
            color: var(--accent-amber);
            font-size: 13px;
            font-weight: 700;
        }

        .news-banner-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .news-badge-shield {
            background: rgba(244, 63, 94, 0.25);
            border: 1px solid var(--accent-red);
            color: #FF6B81;
            font-size: 11px;
            padding: 6px 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
            border-radius: var(--radius-sm);
        }

        .news-dismiss-btn {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: #CBD5E1;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 12px;
            transition: all var(--transition-fast);
        }

        .news-dismiss-btn:hover {
            background: rgba(244, 63, 94, 0.4);
            color: #FFF;
            border-color: var(--accent-red);
        }

        /* Heartbeat Status Strip */
        .heartbeat-strip {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 14px 20px;
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
        }

        .heartbeat-status {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .pulse-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
        }

        .pulse-dot.active {
            background: var(--accent-green);
            box-shadow: 0 0 10px var(--accent-green);
            animation: pulse-dot-green 2s infinite ease-in-out;
        }

        .pulse-dot.idle {
            background: var(--accent-amber);
            box-shadow: 0 0 8px var(--accent-amber);
        }

        @keyframes pulse-dot-green {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { transform: scale(1.05); box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }

        /* ==========================================================================
           REFINED KPI ANALYTICS CARDS GRID WITH AMBIENT RADIAL GLOWS
           ========================================================================== */

        .perf-panel {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 22px 24px;
            margin-bottom: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.35);
        }

        .perf-title {
            font-size: 13.5px;
            font-weight: 800;
            color: var(--accent-cyan);
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        .perf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 16px;
        }

        .perf-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 16px 18px;
            position: relative;
            overflow: hidden;
            transition: all var(--transition-normal);
        }

        .perf-box:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.14);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.4);
        }

        /* Ambient Radial Glows */
        .perf-box::before {
            content: '';
            position: absolute;
            top: -30px;
            right: -30px;
            width: 100px;
            height: 100px;
            border-radius: 50%;
            pointer-events: none;
            opacity: 0.7;
            transition: opacity var(--transition-normal);
        }

        .perf-box:hover::before {
            opacity: 1;
        }

        .perf-box.glow-win::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-pnl::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.25) 0%, transparent 70%);
        }

        .perf-box.glow-pnl-neg::before {
            background: radial-gradient(circle, rgba(244, 63, 94, 0.25) 0%, transparent 70%);
        }

        .perf-box.glow-tp::before {
            background: radial-gradient(circle, rgba(16, 185, 129, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-sl::before {
            background: radial-gradient(circle, rgba(244, 63, 94, 0.22) 0%, transparent 70%);
        }

        .perf-box.glow-active::before {
            background: radial-gradient(circle, rgba(6, 182, 212, 0.22) 0%, transparent 70%);
        }

        .perf-box .box-label {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .perf-box .box-val {
            font-size: 26px;
            font-weight: 800;
            margin-top: 6px;
            font-family: var(--font-mono);
            letter-spacing: -0.5px;
        }

        .perf-box .box-sublabel {
            font-size: 11px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        /* ==========================================================================
           MODERN AI ENGINE STRIP WITH GLOWING GRADIENT & SHIMMER HOVER
           ========================================================================== */

        .ai-panel {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-left: 4px solid var(--accent-cyan);
            border-radius: var(--radius-lg);
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.35);
        }

        .ai-panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 16px;
        }

        .ai-panel-title {
            font-size: 14.5px;
            font-weight: 800;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .ai-status-badge {
            font-size: 11px;
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .auto-learner-strip {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 14px 18px;
            margin-bottom: 16px;
        }

        .learner-badge-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 12px;
        }

        .learner-badge-row .title-area {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 12.5px;
        }

        .pill-gen {
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            font-family: var(--font-mono);
        }

        .pill-time {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-family: var(--font-mono);
        }

        /* Shimmer Button */
        .btn-evolution-shimmer {
            background: linear-gradient(90deg, #0284C7 0%, #06B6D4 50%, #10B981 100%);
            background-size: 200% 100%;
            color: #FFFFFF;
            font-size: 11.5px;
            font-weight: 700;
            padding: 6px 14px;
            border-radius: var(--radius-sm);
            border: none;
            cursor: pointer;
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.35);
            transition: all var(--transition-normal);
        }

        .btn-evolution-shimmer:hover {
            animation: shimmer-anim 1.5s infinite linear;
            box-shadow: 0 0 20px rgba(6, 182, 212, 0.6);
            transform: translateY(-1px);
        }

        @keyframes shimmer-anim {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        .learner-status-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .progress-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 12px;
            flex-grow: 1;
            max-width: 450px;
        }

        .progress-bar-bg {
            flex-grow: 1;
            height: 8px;
            background: rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-pill);
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.04);
        }

        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #10B981 0%, #06B6D4 100%);
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.5);
            border-radius: var(--radius-pill);
            transition: width 0.6s ease;
        }

        .defense-badge {
            font-size: 11.5px;
            padding: 5px 12px;
            border-radius: var(--radius-sm);
        }

        .defense-normal {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--accent-green);
        }

        .defense-active {
            background: rgba(244, 63, 94, 0.15);
            border: 1px solid var(--accent-red);
            color: #FF6B81;
            animation: pulse-lockout 2s infinite ease-in-out;
        }

        .ai-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .ai-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-sm);
            padding: 12px 14px;
        }

        .ai-box-label {
            font-size: 10.5px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
            font-weight: 700;
        }

        .ai-box-val {
            font-family: var(--font-mono);
            font-weight: 700;
        }

        /* ==========================================================================
           LIVE FUTURES TICKER & DERIVATIVES STRIP (17 PAIRS)
           ========================================================================== */

        .ticker-strip {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .ticker-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(12px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 12px 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all var(--transition-fast);
        }

        .ticker-card:hover {
            border-color: rgba(6, 182, 212, 0.4);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.4);
        }

        .ticker-card .pair {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-primary);
            letter-spacing: 0.3px;
        }

        .ticker-card .price {
            font-size: 14.5px;
            font-weight: 800;
            font-family: var(--font-mono);
            color: var(--text-primary);
        }

        /* Multi-Timeframe (HTF) Market Bias Matrix Widget */
        .htf-matrix-widget {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 18px 22px;
            margin-bottom: 24px;
        }

        .htf-widget-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding-bottom: 10px;
        }

        .htf-widget-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 800;
            color: var(--text-primary);
        }

        .htf-badge-info {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: normal;
        }

        .htf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
            gap: 14px;
        }

        .htf-card {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-md);
            padding: 14px 16px;
        }

        .htf-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .htf-pair-name {
            font-weight: 800;
            font-size: 13.5px;
            color: var(--text-primary);
        }

        .htf-card-body {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .htf-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
        }

        .htf-label { color: var(--text-muted); }

        .htf-pill {
            padding: 2px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .htf-pill-bull {
            background: var(--accent-green-bg);
            color: var(--accent-green);
            border: 1px solid var(--accent-green-border);
        }

        .htf-pill-bear {
            background: var(--accent-red-bg);
            color: var(--accent-red);
            border: 1px solid var(--accent-red-border);
        }

        .htf-pill-neut {
            background: rgba(148, 163, 184, 0.1);
            color: var(--text-secondary);
            border: 1px solid rgba(148, 163, 184, 0.25);
        }

        .htf-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
            color: var(--text-muted);
            font-family: var(--font-mono);
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 8px;
            margin-top: 2px;
        }

        /* Metric Counts Strip */
        .metric-strip {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .metric-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(12px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 14px 16px;
            transition: all var(--transition-fast);
        }

        .metric-card:hover {
            border-color: rgba(255, 255, 255, 0.14);
            transform: translateY(-2px);
        }

        .metric-card .label {
            font-size: 11px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .metric-card .val {
            font-size: 22px;
            font-weight: 800;
            margin-top: 4px;
            font-family: var(--font-mono);
        }

        /* Log Accordion */
        .log-accordion {
            background: rgba(18, 24, 38, 0.65);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 12px 18px;
            margin-bottom: 24px;
        }

        .log-accordion summary {
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
            color: var(--text-secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            outline: none;
        }

        .log-accordion summary:hover {
            color: var(--text-primary);
        }

        .log-box {
            background: #080B11;
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: var(--radius-sm);
            padding: 12px 14px;
            margin-top: 12px;
            font-family: var(--font-mono);
            font-size: 11.5px;
            color: #94A3B8;
            max-height: 220px;
            overflow-y: auto;
            white-space: pre-wrap;
            line-height: 1.5;
        }

        /* ==========================================================================
           PREMIUM UNIFIED CONTROL BAR & LIVE SEARCH
           ========================================================================== */

        .signals-main-card {
            background: rgba(18, 24, 38, 0.75);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 10px 32px rgba(0, 0, 0, 0.4);
        }

        .signals-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            padding-bottom: 18px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
        }

        .signals-header-left .card-title {
            font-size: 17px;
            font-weight: 800;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .signals-header-sub {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: 4px;
        }

        /* Dual-View Switcher */
        .view-mode-switcher {
            display: inline-flex;
            background: rgba(11, 15, 23, 0.9);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 4px;
            gap: 4px;
        }

        .view-mode-btn {
            background: transparent;
            border: none;
            color: var(--text-secondary);
            padding: 7px 16px;
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all var(--transition-fast);
        }

        .view-mode-btn:hover {
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.05);
        }

        .view-mode-btn.active {
            background: rgba(6, 182, 212, 0.18);
            color: var(--accent-cyan);
            border: 1px solid rgba(6, 182, 212, 0.4);
            box-shadow: 0 0 12px rgba(6, 182, 212, 0.25);
        }

        /* Unified Toolbar */
        .signals-toolbar {
            display: flex;
            flex-direction: column;
            gap: 14px;
            padding: 16px 0 20px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            margin-bottom: 22px;
        }

        .toolbar-search-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }

        /* Live Search Input */
        .search-input-wrap {
            position: relative;
            flex-grow: 1;
            min-width: 280px;
            max-width: 520px;
        }

        .search-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            color: var(--text-muted);
            pointer-events: none;
        }

        .signal-search-input {
            width: 100%;
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-md);
            padding: 8px 36px 8px 36px;
            color: var(--text-primary);
            font-family: var(--font-ui);
            font-size: 12.5px;
            outline: none;
            transition: all var(--transition-fast);
        }

        .signal-search-input:focus {
            border-color: var(--accent-cyan);
            box-shadow: 0 0 14px rgba(6, 182, 212, 0.25);
            background: rgba(11, 15, 23, 0.95);
        }

        .signal-search-input::placeholder {
            color: var(--text-muted);
        }

        .search-clear-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: var(--text-secondary);
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 10px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .search-clear-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: #FFF;
        }

        .toolbar-pairs-group {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .toolbar-filters-row {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .filter-group {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .filter-group-label {
            font-size: 11px;
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-right: 2px;
        }

        /* Filter Pills */
        .filter-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: rgba(11, 15, 23, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.08);
            color: var(--text-secondary);
            padding: 4px 11px;
            border-radius: var(--radius-pill);
            font-size: 11.5px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all var(--transition-fast);
        }

        .filter-pill:hover {
            border-color: rgba(255, 255, 255, 0.2);
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.04);
        }

        .filter-pill.active {
            background: var(--accent-amber);
            border-color: var(--accent-amber);
            color: #080B11;
            font-weight: 700;
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.35);
        }

        .pill-winner.active {
            background: var(--accent-green) !important;
            border-color: var(--accent-green) !important;
            color: #080B11 !important;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.35) !important;
        }

        .pill-active-trade.active {
            background: var(--accent-cyan) !important;
            border-color: var(--accent-cyan) !important;
            color: #080B11 !important;
            box-shadow: 0 0 10px rgba(6, 182, 212, 0.35) !important;
        }

        .pill-loser.active {
            background: var(--accent-red) !important;
            border-color: var(--accent-red) !important;
            color: #FFF !important;
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.35) !important;
        }

        .pill-highlight {
            border-color: var(--accent-amber) !important;
            color: var(--accent-amber) !important;
            background: rgba(245, 158, 11, 0.12) !important;
        }

        .filter-select {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            padding: 4px 10px;
            border-radius: var(--radius-pill);
            font-size: 11.5px;
            font-weight: 700;
            cursor: pointer;
            outline: none;
            transition: all var(--transition-fast);
        }

        .filter-select:hover, .filter-select:focus {
            border-color: var(--accent-amber);
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.3);
        }

        .filter-select option {
            background: #0D111A;
            color: var(--text-primary);
        }

        /* ==========================================================================
           MODE A: VISUAL CARDS GRID (DARK FINTECH POLISH)
           ========================================================================== */

        .signals-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 20px;
        }

        .signal-card {
            background: rgba(14, 19, 30, 0.85);
            backdrop-filter: blur(14px);
            border: 1px solid var(--surface-border);
            border-radius: var(--radius-lg);
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: transform var(--transition-normal), border-color var(--transition-normal), box-shadow var(--transition-normal);
            position: relative;
            overflow: hidden;
        }

        .signal-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55);
            border-color: rgba(255, 255, 255, 0.16);
        }

        /* Direction Accent Borders & Soft Glows */
        .signal-card.card-long-accent {
            border-left: 3.5px solid var(--accent-green);
        }

        .signal-card.card-long-accent:hover {
            border-color: rgba(16, 185, 129, 0.5);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55), 0 0 20px rgba(16, 185, 129, 0.18);
        }

        .signal-card.card-short-accent {
            border-left: 3.5px solid var(--accent-red);
        }

        .signal-card.card-short-accent:hover {
            border-color: rgba(244, 63, 94, 0.5);
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.55), 0 0 20px rgba(244, 63, 94, 0.18);
        }

        .signal-card.signal-card-hidden,
        .signal-card.signal-card-search-hidden {
            display: none !important;
        }

        .card-top-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .card-symbol-box {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .coin-badge-glow {
            color: var(--accent-amber);
            font-size: 14px;
        }

        .symbol-name {
            font-size: 15px;
            font-weight: 800;
            color: var(--text-primary);
            letter-spacing: 0.3px;
        }

        .tf-badge {
            font-size: 11px;
            font-weight: 700;
            color: var(--accent-cyan);
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            padding: 1px 6px;
            border-radius: 4px;
            margin-left: 4px;
        }

        .card-header-badges {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 8px;
            border-radius: var(--radius-sm);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.4px;
        }

        .badge-long {
            background: var(--accent-green-bg);
            border: 1px solid var(--accent-green-border);
            color: var(--accent-green);
        }

        .badge-short {
            background: var(--accent-red-bg);
            border: 1px solid var(--accent-red-border);
            color: var(--accent-red);
        }

        .badge-pending {
            background: rgba(245, 158, 11, 0.12);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
        }

        .badge-triggered {
            background: var(--accent-cyan-bg);
            border: 1px solid var(--accent-cyan-border);
            color: var(--accent-cyan);
        }

        .badge-invalidated {
            background: rgba(148, 163, 184, 0.1);
            border: 1px solid rgba(148, 163, 184, 0.25);
            color: var(--text-secondary);
        }

        .badge-tp {
            background: rgba(16, 185, 129, 0.18);
            border: 1px solid var(--accent-green);
            color: var(--accent-green);
            font-weight: 800;
        }

        .badge-sl {
            background: rgba(244, 63, 94, 0.18);
            border: 1px solid var(--accent-red);
            color: var(--accent-red);
            font-weight: 800;
        }

        .badge-active {
            background: rgba(6, 182, 212, 0.18);
            border: 1px solid var(--accent-cyan);
            color: var(--accent-cyan);
            font-weight: 800;
        }

        .badge-ai-high {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid var(--accent-green);
            color: var(--accent-green);
            font-weight: 700;
        }

        .badge-ai-med {
            background: rgba(6, 182, 212, 0.15);
            border: 1px solid var(--accent-cyan);
            color: var(--accent-cyan);
            font-weight: 700;
        }

        .badge-ai-low {
            background: rgba(245, 158, 11, 0.15);
            border: 1px solid var(--accent-amber);
            color: var(--accent-amber);
            font-weight: 700;
        }

        .card-ai-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(11, 15, 23, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.04);
            border-radius: var(--radius-sm);
            padding: 6px 10px;
        }

        .card-quick-tags {
            display: flex;
            align-items: center;
            gap: 4px;
            flex-wrap: wrap;
        }

        /* 2x2 Price Matrix Grid */
        .card-price-matrix {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }

        .price-box {
            background: rgba(11, 15, 23, 0.85);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: var(--radius-sm);
            padding: 8px 10px;
        }

        .price-box-label {
            font-size: 10px;
            color: var(--text-muted);
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .price-box-val {
            font-size: 13px;
            font-weight: 700;
            font-family: var(--font-mono);
            color: var(--text-primary);
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .price-box.sl-box {
            border-color: rgba(244, 63, 94, 0.2);
            background: rgba(244, 63, 94, 0.04);
        }

        .text-sl { color: var(--accent-red); }

        .price-box.tp-box {
            border-color: rgba(16, 185, 129, 0.2);
            background: rgba(16, 185, 129, 0.04);
        }

        .text-tp { color: var(--accent-green); }
        .text-tp2 { color: var(--accent-cyan); }

        .price-dist-sub {
            font-size: 10.5px;
            color: var(--text-muted);
            font-weight: normal;
        }

        .rr-tag {
            font-size: 10px;
            background: rgba(255, 255, 255, 0.08);
            padding: 1px 4px;
            border-radius: 3px;
            color: var(--text-primary);
            font-weight: 700;
        }

        .card-outcome-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 11px;
        }

        .card-size-info {
            color: var(--text-secondary);
            font-size: 11px;
        }

        .card-smc-details {
            background: rgba(11, 15, 23, 0.65);
            border: 1px solid rgba(255, 255, 255, 0.04);
            border-radius: var(--radius-sm);
            padding: 8px 10px;
        }

        .card-smc-details summary {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--text-secondary);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            outline: none;
        }

        .card-smc-details summary:hover {
            color: var(--text-primary);
        }

        .card-smc-content {
            margin-top: 8px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 8px;
        }

        .smc-metric-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11px;
        }

        .smc-metric-k { color: var(--text-muted); }
        .smc-metric-v { font-weight: 600; color: var(--text-primary); }

        .card-footer-actions {
            margin-top: 4px;
        }

        .btn-calc-action {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(6, 182, 212, 0.12) 100%);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 700;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 9px 14px;
            text-decoration: none;
            transition: all var(--transition-fast);
        }

        .btn-calc-action:hover {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.25) 0%, rgba(6, 182, 212, 0.25) 100%);
            color: #FFF;
            border-color: var(--accent-amber);
            box-shadow: 0 0 16px rgba(245, 158, 11, 0.3);
            transform: translateY(-1px);
        }

        .empty-signals-box {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 20px;
            background: rgba(11, 15, 23, 0.65);
            border: 1px dashed rgba(255, 255, 255, 0.1);
            border-radius: var(--radius-md);
            color: var(--text-secondary);
        }

        /* ==========================================================================
           MODE B: STREAMLINED COMPACT CLEAN TABLE (ZERO HORIZONTAL SCROLL)
           ========================================================================== */

        .compact-table-wrap {
            overflow-x: hidden !important;
            width: 100%;
            border-radius: var(--radius-md);
            border: 1px solid var(--surface-border);
            background: rgba(11, 15, 23, 0.7);
        }

        .compact-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .compact-table th {
            background: rgba(8, 11, 17, 0.95);
            padding: 12px 14px;
            font-size: 11px;
            font-weight: 800;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.6px;
            border-bottom: 1px solid var(--surface-border);
        }

        .compact-table td {
            padding: 12px 14px;
            font-size: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            vertical-align: middle;
        }

        .compact-main-row {
            cursor: pointer;
            transition: background var(--transition-fast);
        }

        .compact-main-row:nth-child(4n+1) {
            background: rgba(255, 255, 255, 0.012);
        }

        .compact-main-row:nth-child(4n+3) {
            background: rgba(255, 255, 255, 0.028);
        }

        .compact-main-row:hover {
            background: rgba(6, 182, 212, 0.07) !important;
        }

        .signal-row-hidden,
        .signal-row-search-hidden {
            display: none !important;
        }

        .details-drawer {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            padding: 14px 18px;
            background: rgba(8, 11, 17, 0.9);
            border-radius: var(--radius-sm);
            border: 1px solid rgba(6, 182, 212, 0.2);
        }

        .details-col-title {
            font-size: 10.5px;
            color: var(--accent-cyan);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .calc-pill-link {
            background: rgba(245, 158, 11, 0.12);
            border: 1px solid rgba(245, 158, 11, 0.35);
            color: var(--accent-amber);
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        .calc-pill-link:hover {
            background: rgba(245, 158, 11, 0.25);
            color: #FFF;
        }

        .btn-toggle-row-details {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-secondary);
            border-radius: var(--radius-sm);
            width: 20px;
            height: 20px;
            font-size: 11px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-toggle-row-details:hover {
            background: rgba(255, 255, 255, 0.15);
            color: #FFF;
        }

        /* See More Controls */
        .see-more-wrapper {
            margin-top: 18px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .btn-outline-warning {
            background: rgba(245, 158, 11, 0.08);
            border: 1px solid rgba(245, 158, 11, 0.4);
            color: var(--accent-amber);
            padding: 10px 16px;
            border-radius: var(--radius-md);
            font-weight: 700;
            font-size: 13px;
            cursor: pointer;
            width: 100%;
            transition: all var(--transition-fast);
        }

        .btn-outline-warning:hover {
            background: rgba(245, 158, 11, 0.2);
            color: #FFF;
            border-color: var(--accent-amber);
            box-shadow: 0 0 16px rgba(245, 158, 11, 0.3);
        }

        .btn-toggle-sm {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--surface-border);
            color: var(--text-secondary);
            padding: 5px 12px;
            border-radius: var(--radius-sm);
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition-fast);
        }

        .btn-toggle-sm:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--text-primary);
        }

        /* Flash Keyframes */
        @keyframes flashGreen {
            0% { background-color: rgba(16, 185, 129, 0.4); }
            100% { background-color: transparent; }
        }

        @keyframes flashRed {
            0% { background-color: rgba(244, 63, 94, 0.4); }
            100% { background-color: transparent; }
        }

        .flash-green { animation: flashGreen 0.9s ease-out; }
        .flash-red { animation: flashRed 0.9s ease-out; }

        @keyframes statUpdateHighlight {
            0% { transform: scale(1.08); color: var(--accent-cyan); }
            100% { transform: scale(1); }
        }

        .stat-update-flash { animation: statUpdateHighlight 0.9s ease-out; }

        @keyframes rowUpdateHighlight {
            0% { background-color: rgba(6, 182, 212, 0.25); }
            100% { background-color: transparent; }
        }

        .row-update-flash { animation: rowUpdateHighlight 2s ease-out; }

        .card-flash-green {
            box-shadow: 0 0 25px rgba(16, 185, 129, 0.6) !important;
            border-color: var(--accent-green) !important;
            transition: all 0.3s ease;
        }

        .card-flash-red {
            box-shadow: 0 0 25px rgba(244, 63, 94, 0.6) !important;
            border-color: var(--accent-red) !important;
            transition: all 0.3s ease;
        }

        .new-card-flash {
            animation: cardEntrance 0.8s ease-out;
        }

        @keyframes cardEntrance {
            0% { transform: scale(0.96); opacity: 0; box-shadow: 0 0 20px rgba(6, 182, 212, 0.5); }
            100% { transform: scale(1); opacity: 1; }
        }

        /* Footer */
        .footer {
            margin-top: 36px;
            text-align: center;
            font-size: 11.5px;
            color: var(--text-muted);
            letter-spacing: 0.3px;
        }

        /* Responsive Breakpoints */
        @media (max-width: 900px) {
            .signals-cards-grid { grid-template-columns: 1fr; }
            .header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .toolbar-search-row { flex-direction: column; align-items: stretch; }
            .search-input-wrap { max-width: 100%; }
        }
    """

    print("CSS block prepared. Length:", len(css_content))

    # Read the rest of the document to assemble HTML and JS
    rest = content[doctype_idx:]

    # Locate and replace the <head> block
    head_start = rest.find('<head>')
    head_end = rest.find('</head>')
    if head_start == -1 or head_end == -1:
        print("Error: <head> not found!")
        sys.exit(1)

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
{css_content}
    </style>
</head>"""

    # Replace old head
    rest_after_head = rest[head_end + len('</head>'):]

    # Now inspect HTML body up to <script>
    script_start = rest_after_head.find('<script>')
    if script_start == -1:
        print("Error: <script> not found in rest_after_head!")
        sys.exit(1)

    html_body = rest_after_head[:script_start]
    js_content = rest_after_head[script_start:]

    print("PHP preamble length:", len(php_preamble))
    print("New head length:", len(new_head))
    print("HTML body length:", len(html_body))
    print("JS content length:", len(js_content))

if __name__ == '__main__':
    main()

