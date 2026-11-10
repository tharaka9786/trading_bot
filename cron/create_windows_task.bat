@echo off
setlocal enabledelayedexpansion
title Binance SMC Bot - Windows Task Scheduler Setup
color 0B

echo ======================================================================
echo    BINANCE SMC BOT - WINDOWS TASK SCHEDULER INSTALLER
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
        pause
        exit /b 1
    )
)

pushd "%~dp0.."
set "PROJECT_DIR=%CD%"
popd
set "SCANNER_SCRIPT=%PROJECT_DIR%\cron\scan_cron.php"
set "TASK_NAME=Binance_SMC_Bot_Scanner"

echo Target Task Name: %TASK_NAME%
echo PHP Executable:   %PHP_EXE%
echo Target Script:    %SCANNER_SCRIPT%
echo Schedule:         Every 15 minutes
echo.

:: Create Task Scheduler Job
set "TASK_CMD=\"%PHP_EXE%\" \"%SCANNER_SCRIPT%\""

schtasks /create /tn "%TASK_NAME%" /tr "%TASK_CMD%" /sc MINUTE /mo 15 /f

if %ERRORLEVEL% equ 0 (
    echo.
    echo ======================================================================
    echo [SUCCESS] Windows Task "%TASK_NAME%" created successfully!
    echo It will trigger the SMC Market Scanner every 15 minutes in the background.
    echo.
    echo To delete the scheduled task anytime, run:
    echo schtasks /delete /tn "%TASK_NAME%" /f
    echo ======================================================================
) else (
    echo.
    echo [ERROR] Failed to create scheduled task. Try right-clicking and running as Administrator.
)

echo.
pause
exit /b %ERRORLEVEL%

