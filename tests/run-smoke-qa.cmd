@echo off
setlocal
set "APPU_DB_NAME=db_appu_qa"
"C:\xampp\php\php.exe" "%~dp0connection-exit-code.php"
if errorlevel 1 exit /b %errorlevel%
"C:\xampp\php\php.exe" "%~dp0reporting-migration-order.php"
if errorlevel 1 exit /b %errorlevel%
call "%~dp0run-smoke.cmd"
exit /b %errorlevel%
