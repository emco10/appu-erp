@echo off
setlocal
set "APPU_DB_NAME=db_appu_qa"
"C:\xampp\php\php.exe" "%~dp0smoke-result-guard-test.php"
if errorlevel 1 exit /b %errorlevel%
"C:\xampp\php\php.exe" "%~dp0reporting-migration-order.php"
if errorlevel 1 exit /b %errorlevel%
"C:\xampp\php\php.exe" "%~dp0reporting-flow-collation.php"
if errorlevel 1 exit /b %errorlevel%
"C:\xampp\php\php.exe" "%~dp0reporting-orders-volume.php"
if errorlevel 1 exit /b %errorlevel%
set "APPU_SMOKE_LOG=%TEMP%\appu-smoke-%RANDOM%-%RANDOM%.log"
call "%~dp0run-smoke.cmd" > "%APPU_SMOKE_LOG%" 2>&1
set "APPU_SMOKE_EXIT=%errorlevel%"
type "%APPU_SMOKE_LOG%"
"C:\xampp\php\php.exe" "%~dp0smoke-result-guard.php" "%APPU_SMOKE_LOG%" "%APPU_SMOKE_EXIT%"
set "APPU_SMOKE_RESULT=%errorlevel%"
del "%APPU_SMOKE_LOG%"
exit /b %APPU_SMOKE_RESULT%
