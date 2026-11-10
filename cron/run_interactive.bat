@echo off
setlocal enabledelayedexpansion
title Binance SMC Bot - Autonomous Scanner Runner
color 0B

echo ======================================================================
echo       BINANCE USDT-M FUTURES SMC BOT - BACKGROUND RUNNER
echo ======================================================================
echo.

:: Detect PHP Executable Path
set "PHP_EXE="

if exist "C:\wamp64\bin\php\php8.2.30\php.exe" (
    set "PHP_EXE=C:\wamp64\bin\php\php8.2.30\php.exe"
) else if exist "C:\wamp64\bin\php\php8.3.28\php.exe" (
    set "PHP_EXE=C:\wamp64\bin\php\php8.3.28\php.exe"
) else if exist "C:\wamp64\bin\php\php8.4.15\php.exe" (
    set "PHP_EXE=C:\wamp64\bin\php\php8.4.15\php.exe"
) else (
    for /d %%D in (C:\wamp64\bin\php\php*) do (
        if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
    )
)

if "%PHP_EXE%"=="" (
    where php >nul 2>nul
    if %ERRORLEVEL% equ 0 (
        set "PHP_EXE=php"
    ) else (
        color 0C
        echo [ERROR] PHP executable could not be located in WAMP or system PATH.
        echo Please verify your WAMP installation at C:\wamp64\bin\php\
        pause
        exit /b 1
    )
)

pushd "%~dp0.."
set "PROJECT_DIR=%CD%"
popd
set "SCANNER_SCRIPT=%PROJECT_DIR%\cron\scan_cron.php"

echo [CONFIG] PHP Binary:      %PHP_EXE%
echo [CONFIG] Project Root:    %PROJECT_DIR%
echo [CONFIG] Scanner Script:  %SCANNER_SCRIPT%
echo [CONFIG] Scan Interval:   60 seconds
echo.
echo Press Ctrl+C at any time to halt the runner.
echo ======================================================================
echo.

:loop
echo [%date% %time%] Launching scheduled SMC market scan...
"%PHP_EXE%" "%SCANNER_SCRIPT%"
echo [%date% %time%] Scan complete. Sleeping for 60 seconds...
echo.
powershell -NoProfile -Command "Start-Sleep -Seconds 60"
goto loop
