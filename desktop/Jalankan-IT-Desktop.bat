@echo off
cd /d "%~dp0"
if exist "node_modules\electron\dist\electron.exe" (
    start "" "node_modules\electron\dist\electron.exe" "%~dp0"
) else (
    echo Mengunduh runtime Electron...
    node node_modules\electron\install.js
    start "" "node_modules\electron\dist\electron.exe" "%~dp0"
)
