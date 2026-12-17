@echo off
cd /d "%~dp0"
if exist "var\php\php.exe" (
    "var\php\php.exe" -S 127.0.0.1:8080 router.php
) else (
    php -S 127.0.0.1:8080 router.php
)
