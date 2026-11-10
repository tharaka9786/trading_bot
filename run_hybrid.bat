@echo off
title Binance SMC Bot - Hybrid Dual-Cadence Daemon
color 0A

echo ===============================================================================
echo   BINANCE SMC INTELLIGENCE // HYBRID DUAL-CADENCE SCANNER & EVALUATOR
echo ===============================================================================
echo.
echo Starting continuous dual-cadence execution:
echo   - Cadence A: 60s Pattern Scanner (17 pairs x 15m/1h parallel klines)
echo   - Cadence B: 5s Ultra-Fast Outcome Evaluator (Batch ticker Weight=1)
echo.

:loop
echo [%date% %time%] Launching PHP Hybrid Daemon...
"C:\wamp64\bin\php\php8.2.30\php.exe" "C:\wamp64\www\Trading_bot\run_hybrid_daemon.php"

echo.
echo [%date% %time%] WARNING: Daemon process stopped or encountered fatal crash!
echo Restarting in 5 seconds... (Press Ctrl+C to stop)
timeout /t 5 /nobreak >nul
goto loop

