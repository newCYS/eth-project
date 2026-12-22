@echo off
setlocal enabledelayedexpansion
title DARTH OBLIVION - Start Lab

wsl --status >nul 2>&1
if %errorlevel% neq 0 (
    echo [ERROR] WSL is not available.
    pause
    exit /b 1
)

set "RANGE_DIR=%~dp0"
if "%RANGE_DIR:~-1%"=="\" set "RANGE_DIR=%RANGE_DIR:~0,-1%"
for /f "usebackq tokens=*" %%i in (`wsl wslpath -u "%RANGE_DIR%"`) do set "WSL_RANGE_DIR=%%i"
if "!WSL_RANGE_DIR!"=="" (
    echo [ERROR] Could not resolve the WSL path for %RANGE_DIR%
    pause
    exit /b 1
)

echo [*] Starting Docker and the DARTH OBLIVION range in WSL (kali-linux)...
wsl -d kali-linux -u root -- bash -lc "service docker start >/dev/null 2>&1 || true; cd '!WSL_RANGE_DIR!' && bash scripts/init-network.sh nftables/segment-isolation.rules && sed -i '/oblivion.local/d' /etc/hosts && echo '10.77.111.10 oblivion.local www.oblivion.local dev.oblivion.local admin.oblivion.local' >> /etc/hosts && docker compose --profile vulnerable up -d"

if %errorlevel% neq 0 (
    echo [ERROR] Failed to start the range.
    pause
    exit /b 1
)

echo.
echo [*] Container status:
wsl -d kali-linux -u root -- bash -lc "cd '!WSL_RANGE_DIR!' && docker compose --profile vulnerable ps"

echo.
echo ==================================================================
echo  Scoreboard / Telemetry : http://localhost:8000
echo  Attack Console         : wsl -d kali-linux -u root -- docker exec -it attacker-01 bash
echo  Teardown               : wsl -d kali-linux -u root -- bash -c "cd '!WSL_RANGE_DIR!' && docker compose --profile vulnerable down -v"
echo ==================================================================
pause
