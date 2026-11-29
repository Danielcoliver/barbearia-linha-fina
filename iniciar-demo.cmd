@echo off
setlocal
cd /d "%~dp0"
if exist "runtime\php\php.exe" goto portable
where php.exe >nul 2>&1
if errorlevel 1 (
    echo PHP nao encontrado. Siga as instrucoes do README.md.
    pause
    exit /b 1
)
set "PHP=php.exe"
set "PHP_PORTABLE="
goto init

:portable
set "PHP=%CD%\runtime\php\php.exe"
set "PHP_PORTABLE=1"

:init
if /i "%~1"=="--reset-password" (
    call :php scripts\init.php --reset-password
    if errorlevel 1 pause
    exit /b
)
call :php scripts\init.php
if errorlevel 1 (
    pause
    exit /b 1
)
echo.
echo Abra http://127.0.0.1:8080/ quando o servidor iniciar.
echo Encerre com Ctrl+C.
call :php -d display_errors=0 -S 127.0.0.1:8080 -t public
exit /b %errorlevel%

:php
if defined PHP_PORTABLE (
    "%PHP%" -n -d "extension_dir=%CD%\runtime\php\ext" -d extension=pdo_sqlite %*
) else (
    "%PHP%" %*
)
exit /b %errorlevel%
