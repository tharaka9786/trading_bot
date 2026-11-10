# -*- coding: utf-8 -*-
"""
Generate the upgraded assets/js/live_core.js with:
1. Colombo Clock
2. Emergency News Lockout Banner
3. Heartbeat Telemetry
4. Web Audio API Synthesizer (Zero-Dependency)
5. HTML5 Desktop Notifications
6. Signal Tracking & Outcome Transition Engine
7. Header Notification Button & Test Sound Controller
"""

live_core_code = '''/**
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
            alert('Desktop notifications are currently blocked in your browser settings for this site.\\n\\nPlease click the site permissions/lock icon in your address bar and set Notifications to "Allow".');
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
    let isInitialIngestionDone = false;

    // Quietly ingest initial signals from DOM
    function quietIngestExistingDomSignals() {
        document.querySelectorAll('[data-id]').forEach(function(el) {
            const id = parseInt(el.getAttribute('data-id'), 10);
            if (!isNaN(id)) {
                window.knownSignalIds.add(id);
            }
        });
    }

    function processSignalAlerts(latestSignals) {
        if (!Array.isArray(latestSignals) || latestSignals.length === 0) return;

        // First execution: Quiet ingestion to prevent notification storms on page load
        if (!isInitialIngestionDone) {
            quietIngestExistingDomSignals();
            latestSignals.forEach(s => {
                const sid = parseInt(s.id, 10);
                if (!isNaN(sid)) {
                    window.knownSignalIds.add(sid);
                    window.knownSignalOutcomes.set(sid, s.outcome || 'NONE');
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

            if (!window.knownSignalIds.has(sid)) {
                // Brand new setup detected!
                window.knownSignalIds.add(sid);
                window.knownSignalOutcomes.set(sid, s.outcome || 'NONE');

                if (alertsActive) {
                    playNewSignalSound();

                    const entryLow = s.entry_zone_low ? parseFloat(s.entry_zone_low).toString() : '-';
                    const entryHigh = s.entry_zone_high ? parseFloat(s.entry_zone_high).toString() : '-';
                    const target = s.target_price ? parseFloat(s.target_price).toString() : '-';
                    const aiScore = s.ai_confidence_score !== null && s.ai_confidence_score !== undefined
                        ? parseFloat(s.ai_confidence_score).toFixed(1) + '%'
                        : 'N/A';

                    showDesktopNotification({
                        title: `⚡ NEW SMC SETUP: ${s.symbol} ${s.direction}`,
                        body: `Entry: ${entryLow} - ${entryHigh} | Target: ${target} | AI: ${aiScore}`,
                        tag: `signal-${sid}`,
                        signalId: sid
                    });
                }
            } else {
                // Existing signal: check for outcome transition
                const prevOutcome = window.knownSignalOutcomes.get(sid) || 'NONE';
                const curOutcome = s.outcome || 'NONE';

                if ((curOutcome === 'TP1_HIT' || curOutcome === 'TP2_HIT') && prevOutcome !== 'TP1_HIT' && prevOutcome !== 'TP2_HIT') {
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
                } else if (curOutcome === 'SL_HIT' && prevOutcome !== 'SL_HIT') {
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
                    window.knownSignalOutcomes.set(sid, curOutcome);
                }
            }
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
        playTpHitSound,
        playSlHitSound,
        showDesktopNotification,
        toggleNotifications: toggleNotificationPermission,
        testAlert: testAlertSoundAndNotification,
        isAlertsEnabled,
        scrollToSignal
    };

    window.LiveCore = {
        pollNow: pollLiveTelemetry,
        getServerTime: () => new Date(serverTime.getTime()),
        alerts: window.LiveAlerts
    };
})();
'''

with open('assets/js/live_core.js', 'w', encoding='utf-8') as f:
    f.write(live_core_code)

print("assets/js/live_core.js successfully written! Length:", len(live_core_code))

