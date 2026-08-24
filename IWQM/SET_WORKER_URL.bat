@echo off
if "%~1"=="" (
  echo Usage:
  echo   SET_WORKER_URL.bat https://iwqm-receiver.YOURNAME.workers.dev
  pause
  exit /b 1
)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0SET_WORKER_URL.ps1" -WorkerUrl "%~1"
if errorlevel 1 (
  echo.
  echo Failed to update Worker URL.
  pause
  exit /b 1
)
echo.
echo Done.
pause
