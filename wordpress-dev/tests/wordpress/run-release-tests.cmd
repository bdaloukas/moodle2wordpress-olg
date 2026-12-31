@echo off
setlocal
if not "%OLG_RUN_WP_TESTS%"=="1" (
    echo Set OLG_RUN_WP_TESTS=1 explicitly for the disposable database.
    exit /b 1
)
if not "%OLG_RUN_WP_UPGRADE_TESTS%"=="1" (
    echo Set OLG_RUN_WP_UPGRADE_TESTS=1 explicitly for historical upgrade tests.
    exit /b 1
)
if not "%~1"=="" (
    echo This release runner requires both complete suites without filters.
    exit /b 1
)
call "%~dp0run-tests.cmd"
if errorlevel 1 exit /b 1
call "%~dp0upgrade\run-upgrade-tests.cmd"
if errorlevel 1 exit /b 1
echo RELEASE TESTS COMPLETE: both native WordPress suites passed.
exit /b 0
