@echo off
setlocal
cd /d "%~dp0"
title Import Wowhead tables into AzerothCore world database

echo ============================================================
echo  Import the wowhead_* tables (step 2)
echo ============================================================
echo.
echo Before running this:
echo   1. Back up your world database.
echo   2. Extract sql\wowhead_r2.7z so these two files are in
echo      this same sql folder:
echo        wowhead_r2.sql
echo        wowhead_r2_data.sql
echo.
echo This only creates/drops tables whose names start with
echo wowhead_ . It does not touch AzerothCore tables such as
echo item_template or creature_template.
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

set /p "DBUSER=MySQL user: "
set /p "DBPORT=MySQL port [3307]: "
if "%DBPORT%"=="" set "DBPORT=3307"
set /p "DBNAME=World database [acore_world]: "
if "%DBNAME%"=="" set "DBNAME=acore_world"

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
echo Done. The wowhead_* tables are imported at revision 24.
echo Open http://localhost/wowhead/ and press Ctrl+F5.
echo The db_version / site_titles errors should be gone from
echo _debug\tmp.dbg (delete the old log first to check cleanly).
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

:failed
echo.
echo Import stopped because MySQL reported an error above.
echo Fix that error first; do not keep re-running blindly.
echo Tables imported before the error stay imported, and every
echo file only touches wowhead_* tables, so your AzerothCore
echo world data was not changed.
pause
exit /b 1
