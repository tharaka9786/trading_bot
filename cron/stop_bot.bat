@echo off
title Binance SMC Bot - Process Stopper
color 0E

echo ======================================================================
echo         STOPPING BINANCE SMC BOT BACKGROUND PROCESSES
echo ======================================================================
echo.

powershell -NoProfile -ExecutionPolicy Bypass -Command "$stopped = 0; Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like '*scan_cron.php*' -or $_.CommandLine -like '*run_interactive.bat*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue; Write-Host ('[STOPPED] Terminated Process PID: ' + $_.ProcessId + ' (' + $_.Name + ')'); $stopped++ }; if ($stopped -eq 0) { Write-Host '[INFO] No active background scanner processes were found running.' -ForegroundColor Yellow; } else { Write-Host ('[SUCCESS] Successfully terminated ' + $stopped + ' scanner process(es).') -ForegroundColor Green; }"

echo.
echo ======================================================================
echo Process check complete.
ping -n 3 127.0.0.1 >nul
exit /b 0
