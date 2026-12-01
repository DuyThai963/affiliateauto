@echo off
title AffiliateAuto - Local Playwright Auto-Publisher Worker
setlocal
set PATH=D:\laragon\laragon\bin\nodejs\node-v22;%PATH%
set PUBLISHER_DRIVER=tiktok

echo ==================================================================
echo  AFFILIATEAUTO - LOCAL PLAYWRIGHT AUTO-PUBLISHER WORKER
echo  Che do: Tu dong mo Chromium ngam dang video len TikTok theo lich
echo  Ket noi chung Neon DB voi Render Production. Nhan Ctrl+C de dung.
echo ==================================================================
echo.

start "AffiliateAuto Queue Publisher" "D:\laragon\laragon\bin\php\php-8.4.1-Win32-vs17-x64\php.exe" artisan queue:work --queue=publishing --sleep=3 --tries=2 --timeout=360

:loop
echo [%date% %time%] Dang quet Google Sheet & lich dang gio vang...
"D:\laragon\laragon\bin\php\php-8.4.1-Win32-vs17-x64\php.exe" artisan app:sync-google-sheet-muse
"D:\laragon\laragon\bin\php\php-8.4.1-Win32-vs17-x64\php.exe" artisan schedule:dispatch-posts
timeout /t 300 /nobreak >nul
goto loop
