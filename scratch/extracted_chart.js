<script type="text/javascript">
        (function() {
            // Configuration injected from PHP
            const CONFIG = {
                symbol: "PIPPINUSDT",
                tvSymbol: "BINANCE:PIPPINUSDT.P",
                binanceInterval: "15m",
                intervalNumeric: "15",
                direction: "SHORT",
                entryLow: 0.01381,
                entryHigh: 0.0139,
                sl: 0.0139,
                tp1: 0.0136,
                tp2: 0.0135,
                pnlR: null,
                precision: 5            };

            let currentMode = 'lightweight';
            let lwChartInstance = null;
            let candleSeries = null;
            let volumeSeries = null;
            let tvWidgetInstance = null;
            let latestCandleData = null;

            // Helper: dynamic numeric formatter
            function formatPrice(val, decimals) {
                if (val === null || val === undefined || isNaN(val)) return '-';
                const dec = (decimals !== undefined) ? decimals : CONFIG.precision;
                return Number(val).toLocaleString('en-US', {
                    minimumFractionDigits: dec,
                    maximumFractionDigits: dec
                });
            }

            function formatVolume(vol) {
                if (!vol || isNaN(vol)) return '-';
                const num = parseFloat(vol);
                if (num >= 1e9) return (num / 1e9).toFixed(2) + 'B';
                if (num >= 1e6) return (num / 1e6).toFixed(2) + 'M';
                if (num >= 1e3) return (num / 1e3).toFixed(1) + 'K';
                return num.toFixed(0);
            }

            function updateLegend(c, vol) {
                if (!c) return;
                const priceEl = document.getElementById('lw_legend_price');
                const changeEl = document.getElementById('lw_legend_change');
                const oEl = document.getElementById('lw_ohlc_o');
                const hEl = document.getElementById('lw_ohlc_h');
                const lEl = document.getElementById('lw_ohlc_l');
                const cEl = document.getElementById('lw_ohlc_c');
                const vEl = document.getElementById('lw_ohlc_v');

                if (priceEl) priceEl.textContent = '$' + formatPrice(c.close);
                if (oEl) oEl.textContent = formatPrice(c.open);
                if (hEl) hEl.textContent = formatPrice(c.high);
                if (lEl) lEl.textContent = formatPrice(c.low);
                if (cEl) cEl.textContent = formatPrice(c.close);
                if (vEl && vol !== undefined && vol !== null) vEl.textContent = formatVolume(vol);

                if (changeEl && c.open > 0) {
                    const diff = c.close - c.open;
                    const pct = (diff / c.open) * 100;
                    const sign = diff >= 0 ? '+' : '';
                    changeEl.textContent = `${sign}${pct.toFixed(2)}%`;
                    changeEl.className = 'lw-legend-change mono ' + (diff >= 0 ? 'up' : 'down');
                }
            }

            // Dual-source Kline fetcher: Direct Binance Futures CDN + Local Proxy Fallback
            async function fetchCandles(symbol, interval, limit) {
                // 1. Direct Binance Futures API
                const binanceUrl = `https://fapi.binance.com/fapi/v1/klines?symbol=${encodeURIComponent(symbol)}&interval=${encodeURIComponent(interval)}&limit=${limit}`;
                try {
                    const resp = await fetch(binanceUrl, { mode: 'cors', cache: 'no-store' });
                    if (resp.ok) {
                        const raw = await resp.json();
                        if (Array.isArray(raw) && raw.length > 0) {
                            const candleData = [];
                            const volumeData = [];
                            raw.forEach(c => {
                                const time = Math.floor(c[0] / 1000);
                                const open = parseFloat(c[1]);
                                const high = parseFloat(c[2]);
                                const low = parseFloat(c[3]);
                                const close = parseFloat(c[4]);
                                const vol = parseFloat(c[5]) || 0;
                                candleData.push({ time, open, high, low, close });
                                volumeData.push({
                                    time,
                                    value: vol,
                                    color: close >= open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                                });
                            });
                            return { candleData, volumeData };
                        }
                    }
                } catch (err) {
                    console.warn('Direct Binance Futures kline request failed; using local proxy fallback:', err);
                }

                // 2. Local Proxy Fallback
                const proxyUrl = `api/get_chart_klines.php?symbol=${encodeURIComponent(symbol)}&interval=${encodeURIComponent(interval)}&limit=${limit}`;
                const pResp = await fetch(proxyUrl, { cache: 'no-store' });
                const pData = await pResp.json();
                if (pData && pData.candles && Array.isArray(pData.candles) && pData.candles.length > 0) {
                    const candleData = [];
                    const volumeData = [];
                    pData.candles.forEach(c => {
                        candleData.push({
                            time: c.time,
                            open: c.open,
                            high: c.high,
                            low: c.low,
                            close: c.close
                        });
                        volumeData.push({
                            time: c.time,
                            value: c.volume || 0,
                            color: c.close >= c.open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                        });
                    });
                    return { candleData, volumeData };
                }

                throw new Error('Unable to retrieve candlestick telemetry from live endpoints.');
            }

            // Mode A: Initialize TradingView Lightweight Charts Engine
            async function initLightweightChart() {
                const container = document.getElementById('lw_chart');
                const loadingEl = document.getElementById('lw_loading');
                if (!container || typeof LightweightCharts === 'undefined') return;

                const minMove = 1 / Math.pow(10, CONFIG.precision);

                lwChartInstance = LightweightCharts.createChart(container, {
                    layout: {
                        background: { type: 'solid', color: '#0B0E14' },
                        textColor: '#94A3B8',
                        fontSize: 11,
                        fontFamily: "'JetBrains Mono', 'Plus Jakarta Sans', monospace"
                    },
                    grid: {
                        vertLines: { color: 'rgba(255, 255, 255, 0.04)', style: 1 },
                        horzLines: { color: 'rgba(255, 255, 255, 0.04)', style: 1 }
                    },
                    crosshair: {
                        mode: LightweightCharts.CrosshairMode.Normal,
                        vertLine: {
                            color: 'rgba(56, 189, 248, 0.4)',
                            width: 1,
                            style: 2,
                            labelBackgroundColor: '#0B0E14'
                        },
                        horzLine: {
                            color: 'rgba(56, 189, 248, 0.4)',
                            width: 1,
                            style: 2,
                            labelBackgroundColor: '#0B0E14'
                        }
                    },
                    rightPriceScale: {
                        borderColor: 'rgba(255, 255, 255, 0.08)',
                        visible: true,
                        autoScale: true,
                        scaleMargins: {
                            top: 0.1,
                            bottom: 0.18
                        }
                    },
                    timeScale: {
                        borderColor: 'rgba(255, 255, 255, 0.08)',
                        timeVisible: true,
                        secondsVisible: false
                    },
                    watermark: {
                        visible: true,
                        fontSize: 44,
                        horzAlign: 'center',
                        vertAlign: 'center',
                        color: 'rgba(255, 255, 255, 0.025)',
                        text: `${CONFIG.symbol} ${CONFIG.binanceInterval.toUpperCase()}`
                    }
                });

                // Candlestick Series
                candleSeries = lwChartInstance.addCandlestickSeries({
                    upColor: '#10B981',
                    downColor: '#F43F5E',
                    borderVisible: false,
                    wickUpColor: '#10B981',
                    wickDownColor: '#F43F5E',
                    priceFormat: {
                        type: 'price',
                        precision: CONFIG.precision,
                        minMove: minMove
                    }
                });

                // Volume Overlay Series
                volumeSeries = lwChartInstance.addHistogramSeries({
                    priceFormat: { type: 'volume' },
                    priceScaleId: '', // overlay on same canvas
                    scaleMargins: {
                        top: 0.85,
                        bottom: 0
                    }
                });

                try {
                    const { candleData, volumeData } = await fetchCandles(CONFIG.symbol, CONFIG.binanceInterval, 150);

                    candleSeries.setData(candleData);
                    volumeSeries.setData(volumeData);

                    // =========================================================
                    // Programmatically Draw Exact SMC Trade Boundaries
                    // =========================================================

                    // 1. Stop Loss Line (Red #F43F5E - Solid)
                    if (CONFIG.sl > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.sl,
                            color: '#F43F5E',
                            lineWidth: 2,
                            lineStyle: 0, // Solid
                            axisLabelVisible: true,
                            title: '🛑 STOP LOSS (-1.0R)'
                        });
                    }

                    // 2. Take Profit 1 Line (Green #10B981 - Dashed)
                    if (CONFIG.tp1 > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.tp1,
                            color: '#10B981',
                            lineWidth: 2,
                            lineStyle: 2, // Dashed
                            axisLabelVisible: true,
                            title: '🎯 TARGET 1 (+2.0R)'
                        });
                    }

                    // 3. Take Profit 2 Line (Cyan #06B6D4 - Solid)
                    if (CONFIG.tp2 !== null && CONFIG.tp2 > 0) {
                        candleSeries.createPriceLine({
                            price: CONFIG.tp2,
                            color: '#06B6D4',
                            lineWidth: 2,
                            lineStyle: 0, // Solid
                            axisLabelVisible: true,
                            title: '🎯 TARGET 2 (+3.0R)'
                        });
                    }

                    // 4. Entry Zone Boundaries (Sky Blue #38BDF8)
                    if (CONFIG.entryLow > 0 && CONFIG.entryHigh > 0) {
                        if (CONFIG.entryLow === CONFIG.entryHigh) {
                            candleSeries.createPriceLine({
                                price: CONFIG.entryLow,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 0, // Solid
                                axisLabelVisible: true,
                                title: '⚡ ENTRY'
                            });
                        } else {
                            candleSeries.createPriceLine({
                                price: CONFIG.entryHigh,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 2, // Dashed
                                axisLabelVisible: true,
                                title: '⚡ ENTRY HIGH'
                            });
                            candleSeries.createPriceLine({
                                price: CONFIG.entryLow,
                                color: '#38BDF8',
                                lineWidth: 2,
                                lineStyle: 2, // Dashed
                                axisLabelVisible: true,
                                title: '⚡ ENTRY LOW'
                            });

                            // Mid-entry reference guide
                            const mid = (CONFIG.entryLow + CONFIG.entryHigh) / 2;
                            candleSeries.createPriceLine({
                                price: mid,
                                color: 'rgba(56, 189, 248, 0.65)',
                                lineWidth: 1,
                                lineStyle: 1, // Dotted
                                axisLabelVisible: true,
                                title: '⚡ ENTRY MID'
                            });
                        }
                    }

                    // 5. Position Direction Markers (🔼 LONG or 🔽 SHORT)
                    const markers = [];
                    let entryCandle = null;

                    // Locate bar that tapped entry zone
                    if (CONFIG.entryLow > 0) {
                        const eMin = Math.min(CONFIG.entryLow, CONFIG.entryHigh);
                        const eMax = Math.max(CONFIG.entryLow, CONFIG.entryHigh);
                        for (let i = candleData.length - 1; i >= 0; i--) {
                            const c = candleData[i];
                            if (c.low <= eMax && c.high >= eMin) {
                                entryCandle = c;
                                break;
                            }
                        }
                    }

                    if (!entryCandle && candleData.length > 0) {
                        const fallbackIdx = Math.max(0, candleData.length - 8);
                        entryCandle = candleData[fallbackIdx];
                    }

                    if (entryCandle) {
                        markers.push({
                            time: entryCandle.time,
                            position: CONFIG.direction === 'LONG' ? 'belowBar' : 'aboveBar',
                            color: CONFIG.direction === 'LONG' ? '#10B981' : '#F43F5E',
                            shape: CONFIG.direction === 'LONG' ? 'arrowUp' : 'arrowDown',
                            text: CONFIG.direction === 'LONG' ? '🔼 LONG ENTRY' : '🔽 SHORT ENTRY',
                            size: 2
                        });
                    }

                    // PnL outcome marker if trade completed
                    if (CONFIG.pnlR !== null && candleData.length > 0) {
                        const latest = candleData[candleData.length - 1];
                        if (CONFIG.pnlR > 0) {
                            markers.push({
                                time: latest.time,
                                position: 'aboveBar',
                                color: '#10B981',
                                shape: 'circle',
                                text: `🎯 WINNER (+${CONFIG.pnlR.toFixed(1)}R)`,
                                size: 2
                            });
                        } else if (CONFIG.pnlR < 0) {
                            markers.push({
                                time: latest.time,
                                position: 'belowBar',
                                color: '#F43F5E',
                                shape: 'circle',
                                text: `🛑 STOPPED OUT (${CONFIG.pnlR.toFixed(1)}R)`,
                                size: 2
                            });
                        }
                    }

                    if (markers.length > 0) {
                        markers.sort((a, b) => a.time - b.time);
                        candleSeries.setMarkers(markers);
                    }

                    // Fit chart into view
                    lwChartInstance.timeScale().fitContent();

                    // Initial Legend setup with latest candle
                    if (candleData.length > 0) {
                        latestCandleData = candleData[candleData.length - 1];
                        const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                        updateLegend(latestCandleData, lastVol);
                    }

                    // Crosshair Legend synchronization
                    lwChartInstance.subscribeCrosshairMove(param => {
                        if (!param || !param.time || !param.seriesData) {
                            const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                            updateLegend(latestCandleData, lastVol);
                            return;
                        }
                        const cData = param.seriesData.get(candleSeries);
                        const vData = param.seriesData.get(volumeSeries);
                        if (cData) {
                            updateLegend(cData, vData ? vData.value : null);
                        } else {
                            const lastVol = volumeData.length > 0 ? volumeData[volumeData.length - 1].value : null;
                            updateLegend(latestCandleData, lastVol);
                        }
                    });

                    // Hide loading indicator
                    if (loadingEl) {
                        loadingEl.style.opacity = '0';
                        setTimeout(() => { loadingEl.style.display = 'none'; }, 300);
                    }

                } catch (loadErr) {
                    console.error('Failed to initialize Mode A candlesticks:', loadErr);
                    const textEl = document.getElementById('lw_loading_text');
                    if (textEl) {
                        textEl.innerHTML = `<span style="color:#F43F5E;">⚠️ Telemetry Error:</span> ${loadErr.message}<br><button onclick="location.reload()" style="margin-top:8px;padding:4px 10px;background:#1e293b;border:1px solid #334155;color:#fff;border-radius:4px;cursor:pointer;">Retry</button>`;
                    }
                }

                // Handle Responsive Resizing
                const resizeHandler = () => {
                    if (lwChartInstance && container) {
                        lwChartInstance.resize(container.clientWidth, container.clientHeight);
                    }
                };
                window.addEventListener('resize', resizeHandler);

                if (window.ResizeObserver) {
                    const ro = new ResizeObserver(resizeHandler);
                    ro.observe(container);
                }
            }

            // Mode B: Initialize Standard TradingView Embed Widget
            function initTradingViewWidget() {
                if (tvWidgetInstance) return;
                if (typeof TradingView === 'undefined' || !TradingView.widget) return;
                tvWidgetInstance = new TradingView.widget({
                    "autosize": true,
                    "symbol": CONFIG.tvSymbol,
                    "interval": CONFIG.intervalNumeric,
                    "timezone": "Asia/Colombo",
                    "theme": "dark",
                    "style": "1", // 1 = Candlesticks
                    "locale": "en",
                    "toolbar_bg": "#0B0E14",
                    "enable_publishing": false,
                    "allow_symbol_change": true,
                    "hide_top_toolbar": false,
                    "hide_side_toolbar": false,
                    "hide_legend": false,
                    "save_image": true,
                    "withdateranges": true,
                    "details": true,
                    "hotlist": false,
                    "calendar": false,
                    "container_id": "tradingview_chart"
                });
            }

            // Global Dual-Mode Switcher Controller
            window.switchChartMode = function(mode) {
                const btnA = document.getElementById('btnModeA');
                const btnB = document.getElementById('btnModeB');
                const contA = document.getElementById('lightweight_chart_container');
                const contB = document.getElementById('tradingview_widget_container');

                currentMode = mode;

                if (mode === 'tradingview') {
                    if (btnA) btnA.classList.remove('active');
                    if (btnB) btnB.classList.add('active');
                    if (contA) contA.style.display = 'none';
                    if (contB) contB.style.display = 'block';

                    // Lazy load TV widget on first switch
                    initTradingViewWidget();
                } else {
                    if (btnB) btnB.classList.remove('active');
                    if (btnA) btnA.classList.add('active');
                    if (contB) contB.style.display = 'none';
                    if (contA) contA.style.display = 'block';

                    if (lwChartInstance && contA) {
                        lwChartInstance.resize(contA.clientWidth, contA.clientHeight);
                        lwChartInstance.timeScale().fitContent();
                    }
                }
            };

            // Real-time Candle Tick Polling (Every 4 seconds for Mode A)
            setInterval(async function() {
                if (currentMode !== 'lightweight' || !candleSeries) return;
                try {
                    const tickUrl = `https://fapi.binance.com/fapi/v1/klines?symbol=${encodeURIComponent(CONFIG.symbol)}&interval=${encodeURIComponent(CONFIG.binanceInterval)}&limit=2`;
                    const res = await fetch(tickUrl, { mode: 'cors', cache: 'no-store' });
                    if (res.ok) {
                        const raw = await res.json();
                        if (Array.isArray(raw) && raw.length > 0) {
                            const latest = raw[raw.length - 1];
                            const time = Math.floor(latest[0] / 1000);
                            const open = parseFloat(latest[1]);
                            const high = parseFloat(latest[2]);
                            const low = parseFloat(latest[3]);
                            const close = parseFloat(latest[4]);
                            const vol = parseFloat(latest[5]) || 0;

                            const cObj = { time, open, high, low, close };
                            candleSeries.update(cObj);
                            if (volumeSeries) {
                                volumeSeries.update({
                                    time,
                                    value: vol,
                                    color: close >= open ? 'rgba(16, 185, 129, 0.25)' : 'rgba(244, 63, 94, 0.25)'
                                });
                            }
                            latestCandleData = cObj;
                            updateLegend(cObj, vol);
                        }
                    }
                } catch (e) {
                    // Ignore live tick polling jitter
                }
            }, 4000);

            // Default execution: Mode A (Lightweight Charts)
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initLightweightChart);
            } else {
                initLightweightChart();
            }

            // Expose globally for console inspection or external controls
            window.SMCChart = {
                config: CONFIG,
                getMode: () => currentMode,
                switchMode: window.switchChartMode,
                getChartInstance: () => lwChartInstance
            };
        })();
    </script>