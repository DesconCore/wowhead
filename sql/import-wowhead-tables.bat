@echo off
setlocal
cd /d "%~dp0"
title Import Wowhead tables into their own wowhead database

echo ============================================================
echo  Import the wowhead_* tables (step 2, separate database)
echo ============================================================
echo.
echo Before running this:
echo   1. Extract sql\wowhead_r2.7z so these two files are in
echo      this same sql folder:
echo        wowhead_r2.sql
echo        wowhead_r2_data.sql
echo   2. Know your MySQL user, password and port. The port is
echo      only a number, usually 3306 or 3307.
echo.
echo This creates a separate database (default name: wowhead)
echo if it does not exist yet, and imports the wowhead_* tables
echo into it. Nothing is imported into the AzerothCore world
echo database, and no core table such as item_template or
echo creature_template is touched.
echo Your password is asked by MySQL itself and is not saved.
echo.

if not exist "wowhead_r2.sql" goto missing
if not exist "wowhead_r2_data.sql" goto missing
if not exist "updates\wowhead_r7_ext_cost.sql" goto missing
if not exist "updates\wowhead_r24_titles.sql" goto missing
if not exist "azerothcore_site_titles_fix.sql" goto missing

set "MYSQL=..\..\mysql\bin\mysql.exe"
if not exist "%MYSQL%" (
    echo mysql.exe was not found at %MYSQL%
    set /p "MYSQL=Type the full path to mysql.exe: "
)
if not exist "%MYSQL%" (
    echo.
    echo mysql.exe not found. Nothing was imported.
    pause
    exit /b 1
)

set /p "DBUSER=MySQL user [root]: "
if "%DBUSER%"=="" set "DBUSER=root"
set /p "DBPORT=MySQL port [3306]: "
if "%DBPORT%"=="" set "DBPORT=3306"
set /p "DBNAME=Wowhead database [wowhead]: "
if "%DBNAME%"=="" set "DBNAME=wowhead"

echo %DBPORT%| findstr /R "^[0-9][0-9]*$" >nul || goto badport
echo %DBNAME%| findstr /R "^[A-Za-z0-9_][A-Za-z0-9_]*$" >nul || goto badname

echo.
echo Creating database %DBNAME% if it does not exist yet ...
"%MYSQL%" -h 127.0.0.1 -P %DBPORT% -u "%DBUSER%" -p -e "CREATE DATABASE IF NOT EXISTS `%DBNAME%` CHARACTER SET utf8mb4;"
if errorlevel 1 goto failed

echo.
echo Importing into %DBNAME% on port %DBPORT%.
echo The data file is large (about 248 MB), this can take a while.
echo MySQL will ask for the password once per file.
echo.

call :import "wowhead_r2.sql" || goto failed
call :import "wowhead_r2_data.sql" || goto failed
call :import "updates\wowhead_r7_ext_cost.sql" || goto failed
call :import "updates\wowhead_r24_titles.sql" || goto failed
call :import "azerothcore_site_titles_fix.sql" || goto failed

echo.
echo Done. The wowhead_* tables are imported into %DBNAME%
echo at revision 24, separate from the AzerothCore databases.
echo Make sure DatabaseConfig.php has the same name in the
echo wowhead block, then open http://localhost/wowhead/ and
echo press Ctrl+F5. The db_version / site_titles errors should
echo be gone from _debug\tmp.dbg (delete the old log first to
echo check cleanly).
pause
exit /b 0

:import
echo Importing %~1 ...
"%MYSQL%" -h 127.0.0.1 -P %DBPORT% -u "%DBUSER%" -p "%DBNAME%" < "%~1"
exit /b %ERRORLEVEL%

:missing
echo.
echo A required SQL file is missing from this sql folder.
echo Extract sql\wowhead_r2.7z here first, then run this again.
echo Nothing was imported.
pause
exit /b 1

:badport
echo.
echo The port must be only a number, for example 3306.
echo Nothing was imported. Run this again.
pause
exit /b 1

:badname
echo.
echo The database name can only use letters, numbers and _ .
echo Nothing was imported. Run this again.
pause
exit /b 1

:failed
echo.
echo Import stopped because MySQL reported an error above.
echo Fix that error first; do not keep re-running blindly.
echo Tables imported before the error stay in %DBNAME%, and
echo every file only touches wowhead_* tables there, so your
echo AzerothCore databases were not changed.
pause
exit /b 1
