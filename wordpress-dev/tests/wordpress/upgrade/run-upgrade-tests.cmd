@echo off
setlocal
if not "%OLG_RUN_WP_TESTS%"=="1" (
    echo Set OLG_RUN_WP_TESTS=1 explicitly for the disposable database.
    exit /b 1
)
if not "%OLG_RUN_WP_UPGRADE_TESTS%"=="1" (
    echo Set OLG_RUN_WP_UPGRADE_TESTS=1 explicitly to test real schema changes.
    exit /b 1
)
if not defined OLG_WP_DEV_ROOT (
    echo Set OLG_WP_DEV_ROOT to a separate wordpress-develop checkout.
    exit /b 1
)
if not exist "%OLG_WP_DEV_ROOT%\vendor\bin\phpunit.bat" (
    echo Run Composer install in the external wordpress-develop checkout.
    exit /b 1
)
where php >nul 2>nul
if errorlevel 1 (
    echo PHP CLI not found. Add your WAMP PHP directory to PATH.
    exit /b 1
)
call "%OLG_WP_DEV_ROOT%\vendor\bin\phpunit.bat" --configuration "%~dp0phpunit.xml.dist" --do-not-cache-result %*
exit /b %errorlevel%
