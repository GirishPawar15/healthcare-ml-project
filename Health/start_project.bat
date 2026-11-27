@echo off
title MedCore Health - Healthcare Management Platform
color 0b

echo ======================================================================
echo           MEDCORE HEALTH - HEALTHCARE PLATFORM LAUNCHER
echo ======================================================================
echo.

:: 1. Ensure MySQL / MariaDB is running
echo  [1/3] Checking MySQL database service on port 3307...
netstat -ano | findstr ":3307" >nul 2>&1
if %errorlevel% neq 0 (
    echo       Starting MariaDB service on port 3307...
    start "" /b "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    timeout /t 2 /nobreak >nul
) else (
    echo       MariaDB service is already active on port 3307.
)

:: 2. Start Multi-Cancer AI microservice
echo.
echo  [2/3] Starting Multi-Cancer ML inference service on http://127.0.0.1:8000 ...
start "" /b "%~dp0healthcare_platform\ai_service\venv\Scripts\python.exe" -m uvicorn app:app --app-dir "%~dp0healthcare_platform\ai_service" --host 127.0.0.1 --port 8000

:: 3. Start Web server
echo.
echo  [3/3] Starting web server on http://localhost:8080 ...
echo.
echo  * The website will open in your default browser automatically.
echo  * Keep this window OPEN while using the website.
echo  * To stop the server, simply close this window.
echo.

:: Automatically open browser after 2 seconds in the background
start "" /b cmd /c "timeout /t 2 /nobreak >nul && start http://localhost:8080"

:: Start PHP Built-in Server
"%~dp0php\php.exe" -c "%~dp0php\php.ini" -S localhost:8080 -t "%~dp0healthcare_platform"

pause
