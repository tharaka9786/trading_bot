/**
 * Binance SMC Trading Bot - Live Core Telemetry & SPA Engine
 * Provides shared real-time Colombo Standard Time clock, background scanner heartbeat,
 * dynamic emergency high-impact news lockout banner, zero-dependency Web Audio API synthesizer,
 * HTML5 desktop notifications, and continuous telemetry polling.
 */

(function() {
    'use strict';

    // =========================================================================
    // 1. Colombo Standard Time (UTC+05:30) Live Digital Clock (1s Tick)
    // =========================================================================
    let serverTime = new Date();
    let isServerTimeSynced = false;

    function formatColomboDateTime(d) {
        const pad = (n) => String(n).padStart(2, '0');
        const year = d.getFullYear();
        const month = pad(d.getMonth() + 1);
        const day = pad(d.getDate());
        const hours = pad(d.getHours());
        const minutes = pad(d.getMinutes());
        const seconds = pad(d.getSeconds());
        return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    }

    function tickClock() {
        if (!isNaN(serverTime.getTime())) {
            serverTime.setSeconds(serverTime.getSeconds() + 1);
            const timeStr = formatColomboDateTime(serverTime);

            const els = document.querySelectorAll('#colomboClock, #colombo-clock, .colombo-clock');
            els.forEach(el => {
                if (el) el.textContent = timeStr;
            });
        }
    }

    setInterval(tickClock, 1000);

    // =========================================================================
    // 2. Global Emergency High-Impact News Lockout Banner Synchronization
    // =========================================================================
    function ensureNewsBannerStyles() {
        if (document.getElementById('live-news-banner-styles')) return;
        const style = document.createElement('style');
        style.id = 'live-news-banner-styles';
        style.textContent = `
            @keyframes pulse-lockout-live {
                0% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.45); border-color: rgba(244, 63, 94, 0.8); }
                50% { box-shadow: 0 0 20px 6px rgba(244, 63, 94, 0.7); border-color: #f43f5e; }
                100% { box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.45); border-color: rgba(244, 63, 94, 0.8); }
            }
            .news-lockout-banner {
                background: linear-gradient(90deg, rgba(244, 63, 94, 0.22), rgba(245, 158, 11, 0.16));
                border: 1px solid #f43f5e;
                border-radius: 8px;
                padding: 14px 20px;
                margin-bottom: 22px;
                animation: pulse-lockout-live 2s infinite ease-in-out;
                transition: all 0.3s ease;
            }
            @keyframes pulse-dot-green {
                0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
                70% { transform: scale(1); box-shadow: 0 0 0 8px rgba(16, 185, 129, 0); }
                100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
            }
            .pulse-dot.active {
                animation: pulse-dot-green 2s infinite;
            }
            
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

            .btn-alerts-active {
                border-color: rgba(16, 185, 129, 0.5) !important;
                color: #10b981 !important;
                background: rgba(16, 185, 129, 0.12) !important;
                box-shadow: 0 0 14px rgba(16, 185, 129, 0.25) !important;
            }
        `;
        document.head.appendChild(style);
    }

    function syncNewsBanner(newsFilter) {
        if (!newsFilter) return;
        ensureNewsBannerStyles();

        let banner = document.getElementById('newsLockoutBanner');
        const isLockout = Boolean(newsFilter.lockout_active);

        if (isLockout) {
            if (!banner) {
                banner = document.createElement('div');
                banner.id = 'newsLockoutBanner';
                banner.className = 'news-lockout-banner';
                banner.innerHTML = `
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
                        <div style="display:flex;align-items:center;gap:14px;">
                            <div style="font-size:30px;">🚨</div>
                            <div>
                                <div style="font-size:14px;font-weight:800;color:#f43f5e;letter-spacing:0.5px;text-transform:uppercase;">
                                    HIGH-IMPACT NEWS VOLATILITY LOCKOUT ACTIVE &bull; SCANNER PAUSED
                                </div>
                                <div style="font-size:12px;color:#cbd5e1;margin-top:4px;">
                                    Event: <b id="newsLockoutEventTitle">USD Event</b> &bull;
                                    Time: <span id="newsLockoutEventTime"></span> (Colombo Time) &bull;
                                    Window: <span id="newsLockoutWindow">±30m</span> &bull;
                                    Remaining: <b id="newsLockoutCountdown" style="color: #f59e0b; font-family: monospace; font-size: 13px;">0m</b>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <span style="background: rgba(244,63,94,0.3); border: 1px solid #f43f5e; color: #ff6b81; font-size: 11px; padding: 6px 12px; font-weight: 700; letter-spacing: 0.5px; border-radius: 4px; display:inline-block;">
                                🛡️ SLIPPAGE PROTECTION ENGAGED
                            </span>
                            <button type="button" onclick="this.closest('.news-lockout-banner').style.display='none'" style="background:rgba(255,255,255,0.1);border:none;color:#fff;border-radius:50%;width:24px;height:24px;cursor:pointer;">✕</button>
                        </div>
                    </div>
                `;

                const container = document.querySelector('.container') || document.body;
                const header = container.querySelector('.header');
                if (header && header.nextSibling) {
                    container.insertBefore(banner, header.nextSibling);
                } else {
                    container.insertBefore(banner, container.firstChild);
                }
            }

            banner.style.display = 'block';

            const titleEl = document.getElementById('newsLockoutEventTitle');
            const timeEl = document.getElementById('newsLockoutEventTime');
            const cdEl = document.getElementById('newsLockoutCountdown');
            const winEl = document.getElementById('newsLockoutWindow');

            if (titleEl && newsFilter.active_event) titleEl.textContent = newsFilter.active_event;
            if (timeEl && newsFilter.event_details && newsFilter.event_details.event_time) {
                timeEl.textContent = newsFilter.event_details.event_time;
            }
            if (cdEl) cdEl.textContent = (newsFilter.mins_remaining || 0) + 'm';
            if (winEl && newsFilter.buffer_before) winEl.textContent = '±' + newsFilter.buffer_before + 'm';

        } else if (banner) {
            banner.style.display = 'none';
        }
    }

    // =========================================================================
    // 3. Heartbeat Telemetry Synchronization
    // =========================================================================
    function syncHeartbeat(hb) {
        if (!hb) return;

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
            hbTitle.style.color = hb.is_alive ? '#10b981' : '#f59e0b';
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

    // =========================================================================
    // 4. Zero-Dependency Synthesized Audio Chimes (Web Audio API)
    // =========================================================================
    let audioCtx = null;

    function getAudioContext() {
        if (!audioCtx) {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (AudioContextClass) {
                audioCtx = new AudioContextClass();
            }
        }
        if (audioCtx && audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        return audioCtx;
    }

    // Autoplay Unlock on First User Gesture
    function unlockAudio() {
        const ctx = getAudioContext();
        if (ctx && ctx.state === 'suspended') {
            ctx.resume().catch(() => {});
        }
    }
    ['click', 'touchstart', 'keydown'].forEach(evt => {
        document.addEventListener(evt, unlockAudio, { once: true, passive: true });
    });

    /**
     * Play a crisp, futuristic double-ping chord (587.33 Hz [D5] -> 880.00 Hz [A5])
     */
    function playNewSignalSound() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;

            const t0 = ctx.currentTime;

            // Ping 1: D5 (587.33 Hz)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, t0);
            gain1.gain.setValueAtTime(0.24, t0);
            gain1.gain.exponentialRampToValueAtTime(0.001, t0 + 0.16);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(t0);
            osc1.stop(t0 + 0.18);

            // Ping 2: A5 (880.00 Hz)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880.00, t0 + 0.08);
            gain2.gain.setValueAtTime(0.001, t0);
            gain2.gain.setValueAtTime(0.28, t0 + 0.08);
            gain2.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.48);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(t0 + 0.08);
            osc2.stop(t0 + 0.50);
        } catch (err) {
            console.warn('Audio synthesis warning:', err);
        }
    }

    /**
     * Play a high-tech "Order Filled" audio ping (740 Hz -> 987 Hz, punchy Sine)
     */
    function playOrderFilledSound() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;
            const t0 = ctx.currentTime;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(740, t0);
            osc.frequency.exponentialRampToValueAtTime(987.77, t0 + 0.08);
            gain.gain.setValueAtTime(0.001, t0);
            gain.gain.linearRampToValueAtTime(0.30, t0 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.28);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(t0);
            osc.stop(t0 + 0.30);
        } catch (err) {
            console.warn('Order filled sound warning:', err);
        }
    }

    /**
     * Play an upbeat ascending triad celebration chime (Take Profit Hit)
     */
    function playTpHitSound() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;

            const t0 = ctx.currentTime;
            const notes = [
                { freq: 523.25, time: 0.00, dur: 0.12, vol: 0.22 }, // C5
                { freq: 659.25, time: 0.08, dur: 0.12, vol: 0.24 }, // E5
                { freq: 783.99, time: 0.16, dur: 0.14, vol: 0.26 }, // G5
                { freq: 1046.50, time: 0.24, dur: 0.55, vol: 0.30 } // C6
            ];

            notes.forEach(n => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(n.freq, t0 + n.time);
                gain.gain.setValueAtTime(0.001, t0);
                gain.gain.setValueAtTime(n.vol, t0 + n.time);
                gain.gain.exponentialRampToValueAtTime(0.0001, t0 + n.time + n.dur);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t0 + n.time);
                osc.stop(t0 + n.time + n.dur + 0.02);
            });
        } catch (err) {
            console.warn('TP sound warning:', err);
        }
    }

    /**
     * Play a soft, low-frequency warning tone (Stop Loss Hit)
     */
    function playSlHitSound() {
        try {
            const ctx = getAudioContext();
            if (!ctx) return;

            const t0 = ctx.currentTime;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            const filter = ctx.createBiquadFilter();

            filter.type = 'lowpass';
            filter.frequency.setValueAtTime(450, t0);

            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(260, t0);
            osc.frequency.exponentialRampToValueAtTime(175, t0 + 0.35);

            gain.gain.setValueAtTime(0.20, t0);
            gain.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.40);

            osc.connect(filter);
            filter.connect(gain);
            gain.connect(ctx.destination);

            osc.start(t0);
            osc.stop(t0 + 0.42);
        } catch (err) {
            console.warn('SL sound warning:', err);
        }
    }

    // =========================================================================
    // 5. HTML5 Desktop Web Notifications Controller
    // =========================================================================
    const BOT_ICON_SVG = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="%23080b11"/><circle cx="32" cy="32" r="24" fill="%23101522" stroke="%23f59e0b" stroke-width="2.5"/><polygon points="32,16 44,32 32,48 20,32" fill="%2310b981"/><circle cx="32" cy="32" r="6" fill="%2306b6d4"/></svg>';

    function isAlertsEnabled() {
        if (!('Notification' in window)) return false;
        if (Notification.permission !== 'granted') return false;
        return localStorage.getItem('browser_alerts_enabled') !== 'false';
    }

    function scrollToSignal(id) {
        try {
            window.focus();
            const sid = parseInt(id, 10);
            const el = document.getElementById('card-' + sid) || 
                       document.getElementById('signal-card-' + sid) || 
                       document.querySelector(`.signal-card[data-id="${sid}"]`) ||
                       document.querySelector(`tr[data-id="${sid}"]`);

            if (el) {
                if (typeof window.switchSignalsView === 'function') {
                    const currentView = localStorage.getItem('signals_view_mode') || 'cards';
                    window.switchSignalsView(currentView);
                }
                el.classList.remove('signal-card-hidden', 'signal-card-search-hidden', 'signal-row-hidden');
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.classList.remove('new-card-flash', 'card-flash-green');
                void el.offsetWidth;
                el.classList.add('new-card-flash');
            }
        } catch (e) {}
    }

    function showDesktopNotification(options) {
        if (!isAlertsEnabled()) return null;

        try {
            const notif = new Notification(options.title, {
                body: options.body || '',
                icon: options.icon || BOT_ICON_SVG,
                tag: options.tag || ('smc-alert-' + Date.now()),
                requireInteraction: false,
                silent: true // Audio is handled by Web Audio API chimes
            });

            notif.onclick = function() {
                window.focus();
                if (options.signalId) {
                    scrollToSignal(options.signalId);
                }
                notif.close();
            };

            // Auto-close notification after 8 seconds
            setTimeout(() => { try { notif.close(); } catch(e){} }, 8000);
            return notif;
        } catch (err) {
            console.warn('Desktop notification error:', err);
            return null;
        }
    }

    function updateNotificationButtonUI() {
        const btn = document.getElementById('btn-toggle-notifications');
        if (!btn) return;

        if (!('Notification' in window)) {
            btn.innerHTML = '🔔 Unsupported';
            btn.disabled = true;
            return;
        }

        const perm = Notification.permission;
        const enabled = localStorage.getItem('browser_alerts_enabled') !== 'false';

        if (perm === 'granted' && enabled) {
            btn.classList.add('btn-alerts-active');
            btn.innerHTML = '<span class="pulse-dot active" style="width:7px;height:7px;display:inline-block;margin-right:4px;"></span> 🔔 Alerts Active';
            btn.title = 'Desktop and audio alerts are ACTIVE. Click to mute.';
        } else if (perm === 'denied') {
            btn.classList.remove('btn-alerts-active');
            btn.innerHTML = '🔕 Alerts Blocked';
            btn.title = 'Notifications are blocked in browser permissions. Click to review.';
        } else {
            btn.classList.remove('btn-alerts-active');
            btn.innerHTML = '🔔 Enable Alerts';
            btn.title = 'Click to enable instant browser desktop & audio alerts.';
        }
    }

    async function toggleNotificationPermission() {
        if (!('Notification' in window)) {
            alert('HTML5 Web Notifications API is not supported by your browser.');
            return;
        }

        unlockAudio();

        if (Notification.permission === 'default') {
            const perm = await Notification.requestPermission();
            if (perm === 'granted') {
                localStorage.setItem('browser_alerts_enabled', 'true');
                playNewSignalSound();
                showDesktopNotification({
                    title: '🔔 SMC Alerts Enabled',
                    body: 'Desktop notifications and synthesized audio chimes are now active!',
                    tag: 'system-init'
                });
            }
        } else if (Notification.permission === 'granted') {
            const current = localStorage.getItem('browser_alerts_enabled') !== 'false';
            const nextState = !current;
            localStorage.setItem('browser_alerts_enabled', nextState ? 'true' : 'false');
            if (nextState) {
                playNewSignalSound();
            }
        } else if (Notification.permission === 'denied') {
            alert('Desktop notifications are currently blocked in your browser settings for this site.\n\nPlease click the site permissions/lock icon in your address bar and set Notifications to "Allow".');
        }

        updateNotificationButtonUI();
    }

    function testAlertSoundAndNotification() {
        unlockAudio();
        playNewSignalSound();

        if (!('Notification' in window)) {
            return;
        }

        if (Notification.permission === 'granted') {
            showDesktopNotification({
                title: '⚡ TEST ALERT: BTCUSDT LONG',
                body: 'Entry: 68,450 - 68,600 | Target: 70,200 | AI: 84.5% (Audio & Notifications Active)',
                tag: 'test-alert-' + Date.now()
            });
        } else if (Notification.permission === 'default') {
            Notification.requestPermission().then(function(perm) {
                if (perm === 'granted') {
                    localStorage.setItem('browser_alerts_enabled', 'true');
                    updateNotificationButtonUI();
                    showDesktopNotification({
                        title: '⚡ TEST ALERT: BTCUSDT LONG',
                        body: 'Audio chimes and desktop notifications are now active!',
                        tag: 'test-alert-' + Date.now()
                    });
                }
            });
        } else {
            alert('Desktop notifications are blocked by browser permissions. Audio double-ping chime was played!');
        }
    }

    // =========================================================================
    // 6. Intelligent Signal Tracking & Outcome Transition Engine
    // =========================================================================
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

    // =========================================================================
    // 7. Main Telemetry Poller (3s Interval)
    // =========================================================================
    let isPolling = false;
    async function pollLiveTelemetry() {
        if (isPolling) return;
        isPolling = true;

        try {
            const resp = await fetch('api/live_feed.php?t=' + Date.now(), { cache: 'no-store' });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();

            // Resync server clock
            if (data.colombo_time) {
                serverTime = new Date(data.colombo_time.replace(/-/g, '/'));
                isServerTimeSynced = true;
            }

            // Sync Heartbeat and News Banner
            syncHeartbeat(data.heartbeat);
            syncNewsBanner(data.news_filter);

            // Process Desktop & Audio Alerts
            if (data.latest_signals && Array.isArray(data.latest_signals)) {
                processSignalAlerts(data.latest_signals);
            }

            // Dispatch global event for page-specific subscribers
            window.dispatchEvent(new CustomEvent('liveFeedUpdate', { detail: data }));
            if (typeof window.onLiveFeedUpdate === 'function') {
                window.onLiveFeedUpdate(data);
            }

        } catch (e) {
            // Silently recover from network jitter
        } finally {
            isPolling = false;
        }
    }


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

    // =========================================================================
    // 8. Lifecycle & Initialization
    // =========================================================================
    document.addEventListener('DOMContentLoaded', function() {
        const initialClock = document.querySelector('#colomboClock, #colombo-clock, .colombo-clock');
        if (initialClock && initialClock.textContent && !isServerTimeSynced) {
            const parsed = new Date(initialClock.textContent.trim().replace(/-/g, '/'));
            if (!isNaN(parsed.getTime())) {
                serverTime = parsed;
            }
        }

        // Initialize quiet DOM signal IDs
        quietIngestExistingDomSignals();

        // Initialize In-Place Live Feed Filtering & Scroll Restoration
        initFilterSystem();

        // Bind Notification Buttons
        const toggleBtn = document.getElementById('btn-toggle-notifications');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', toggleNotificationPermission);
            updateNotificationButtonUI();
        }

        const testBtn = document.getElementById('btn-test-alert');
        if (testBtn) {
            testBtn.addEventListener('click', testAlertSoundAndNotification);
        }

        // Bind Non-Blocking Background Scan Trigger
        const scanBtn = document.getElementById('btn-run-scan');
        if (scanBtn && !scanBtn.dataset.boundAjax) {
            scanBtn.dataset.boundAjax = 'true';
            scanBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '⏳ Initiating Scan...';

                fetch('api/trigger_scan.php')
                    .then(r => r.json())
                    .then(res => {
                        btn.innerHTML = '⚡ Scan Running in BG';
                    })
                    .catch(err => {
                        btn.innerHTML = '⚡ Run Scan & Evaluate Now';
                    })
                    .finally(() => {
                        setTimeout(() => {
                            btn.disabled = false;
                            btn.innerHTML = '⚡ Run Scan & Evaluate Now';
                        }, 4000);
                    });
            });
        }

        // Fast first poll (400ms), recurring every 3s
        setTimeout(pollLiveTelemetry, 400);
        setInterval(pollLiveTelemetry, 3000);
    });

    // Fast re-sync on browser tab refocus
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            pollLiveTelemetry();
            updateNotificationButtonUI();
        }
    });

    // =========================================================================
    // 9. Expose Global Public Controllers
    // =========================================================================
    window.LiveAlerts = {
        playNewSignalSound,
        playOrderFilledSound,
        playTpHitSound,
        playSlHitSound,
        showDesktopNotification,
        toggleNotifications: toggleNotificationPermission,
        testAlert: testAlertSoundAndNotification,
        isAlertsEnabled,
        scrollToSignal
    };

    function buildTradingViewChartUrl(s) {
        if (!s) return 'chart.php';
        const cleanInterval = (s.timeframe ? String(s.timeframe).toLowerCase().trim() : '') || '15m';
        const aiScoreStr = (s.ai_confidence_score !== null && s.ai_confidence_score !== undefined && s.ai_confidence_score !== '') ? parseFloat(s.ai_confidence_score).toFixed(1) : '';
        let url = `chart.php?symbol=${encodeURIComponent(s.symbol || '')}&interval=${encodeURIComponent(cleanInterval)}&entry_low=${encodeURIComponent(s.entry_zone_low || '')}&entry_high=${encodeURIComponent(s.entry_zone_high || '')}&sl=${encodeURIComponent(s.stop_loss || '')}&tp1=${encodeURIComponent(s.target_price || '')}&tp2=${encodeURIComponent(s.target_price_2 || '')}&dir=${encodeURIComponent(s.direction || 'LONG')}${aiScoreStr ? '&ai=' + encodeURIComponent(aiScoreStr) : ''}&rr=1:2.0`;
        if (s.confluences) {
            url += `&confluences=${encodeURIComponent(s.confluences)}`;
        }
        return url;
    }
    window.buildTradingViewChartUrl = buildTradingViewChartUrl;

    window.LiveCore = {
        buildTradingViewChartUrl,
        pollNow: pollLiveTelemetry,
        getServerTime: () => new Date(serverTime.getTime()),
        alerts: window.LiveAlerts,
        filter: window.LiveFilterController
    };
})();
