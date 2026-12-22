@echo off
setlocal enabledelayedexpansion
title DARTH OBLIVION // Cyber Training Range

echo ==================================================================
echo         DARTH OBLIVION // AUTONOMOUS CYBER TRAINING LAB
echo ==================================================================
echo.

:: 1. Verify WSL availability
wsl --status >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] Windows Subsystem for Linux (WSL) is not running or not installed.
    echo Please ensure WSL2 is enabled with Docker support.
    pause
    exit /b 1
)

:: 2. Identify WSL distribution (defaulting to kali-linux, fallback to default)
set WSL_DISTRO=kali-linux
wsl -d %WSL_DISTRO% -- echo ok >nul 2>&1
if %errorlevel% neq 0 (
    set WSL_CMD=wsl -u root
) else (
    set WSL_CMD=wsl -d %WSL_DISTRO% -u root
)

:: Derive WSL path from script directory
for /f "usebackq tokens=*" %%i in (`wsl wslpath -u "%~dp0"`) do set "WSL_RANGE_DIR=%%i"
:: Strip trailing slash if present
if "%WSL_RANGE_DIR:~-1%"=="/" set "WSL_RANGE_DIR=%WSL_RANGE_DIR:~0,-1%"

echo [*] Initializing DARTH OBLIVION inside WSL environment (%WSL_RANGE_DIR%)...
%WSL_CMD% bash -c "cd '%WSL_RANGE_DIR%' && sed -i 's/\r$//' scripts/*.sh && bash scripts/start-all.sh"

if %errorlevel% neq 0 (
    echo.
    echo [ERROR] An error occurred while bootstrapping the range.
    pause
    exit /b 1
)

:: 3. Launch scoreboard in default browser
echo.
echo [*] Launching Telemetry & Scoring website in browser...
timeout /t 2 /nobreak >nul
start http://localhost:8000

:: 4. Interactive Operations Menu
:MENU
echo.
echo ==================================================================
echo                 RANGE OPERATIONS CONTROL MENU
echo ==================================================================
echo  [1] Open Attack Console (Interactive Bash inside ATTACKER-01)
echo  [2] Re-open Telemetry & Scoring Web Portal (http://localhost:8000)
echo  [3] Open Target Web Portal (http://www.oblivion.local)
echo  [4] Run Automated Range Verification Audit
echo  [5] Toggle to Blue-Team Patched Profile (i-srv01-patched)
echo  [6] Toggle to Red-Team Vulnerable Profile (i-srv01 / CVE-2026-123158)
echo  [7] Stream Real-Time Range Logs
echo  [8] Stop and Reset Entire Range
echo  [0] Exit Menu (Leave Range Running in Background)
echo ==================================================================
set /p CHOICE="Select an option [0-8]: "

if "%CHOICE%"=="1" (
    echo [*] Spawning ATTACKER-01 terminal...
    %WSL_CMD% docker exec -it attacker-01 bash
    goto MENU
)
if "%CHOICE%"=="2" (
    start http://localhost:8000
    goto MENU
)
if "%CHOICE%"=="3" (
    start http://www.oblivion.local
    goto MENU
)
if "%CHOICE%"=="4" (
    echo [*] Executing automated verification script inside ATTACKER-01...
    %WSL_CMD% docker exec attacker-01 python3 /scripts/range-verifier.py
    pause
    goto MENU
)
if "%CHOICE%"=="5" (
    echo [*] Switching to patched profile...
    %WSL_CMD% bash -c "cd '%WSL_RANGE_DIR%' && docker compose --profile vulnerable stop i-srv01 && docker compose --profile patched up -d --build i-srv01-patched"
    echo [+] Patched profile active.
    pause
    goto MENU
)
if "%CHOICE%"=="6" (
    echo [*] Switching to vulnerable profile (CVE-2026-123158)...
    %WSL_CMD% bash -c "cd '%WSL_RANGE_DIR%' && docker compose --profile patched stop i-srv01-patched && docker compose --profile vulnerable up -d --build i-srv01"
    echo [+] Vulnerable profile active.
    pause
    goto MENU
)
if "%CHOICE%"=="7" (
    echo [*] Streaming logs (Press Ctrl+C to return to menu)...
    %WSL_CMD% bash -c "cd '%WSL_RANGE_DIR%' && docker compose logs -f"
    goto MENU
)
if "%CHOICE%"=="8" (
    echo [*] Tearing down range containers and networks...
    %WSL_CMD% bash -c "cd '%WSL_RANGE_DIR%' && docker compose --profile vulnerable --profile patched down -v --remove-orphans"
    echo [+] Range stopped.
    pause
    exit /b 0
)
if "%CHOICE%"=="0" (
    echo [+] Exiting menu. Range containers remain active in background.
    exit /b 0
)

echo [!] Invalid selection.
goto MENU
