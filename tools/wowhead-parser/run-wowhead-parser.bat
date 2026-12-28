@echo off
setlocal
cd /d "%~dp0"
title WowheadParser for WotLK / AzerothCore

rem Find php.exe: PATH first, then the USBWebServer layout
rem (root\wowhead\tools\wowhead-parser -> ..\..\..\php\php.exe).
set "PHP="
where php >nul 2>nul && set "PHP=php"
if not defined PHP if exist "..\..\..\php\php.exe" set "PHP=..\..\..\php\php.exe"
if not defined PHP if exist "..\..\php\php.exe" set "PHP=..\..\php\php.exe"
if not defined PHP (
    echo php.exe was not found.
    echo Install USBWebServer or add PHP to PATH, then run this again.
    pause
    exit /b 1
)

if "%~1"=="" (
    echo WowheadParser for WotLK / AzerothCore
    echo.
    echo Examples:  npc 36597   item 49623   object 207472
    echo            quest 24545   item-set 884
    echo.
    set /p "ARGS=Type and ID: "
    if "%ARGS%"=="" (
        echo Nothing to do.
        pause
        exit /b 0
    )
    "%PHP%" WowheadParser.php %ARGS%
) else (
    "%PHP%" WowheadParser.php %*
)

echo.
echo The generated .sql file is in this folder.
echo Review it, back up the database, then import it yourself.
pause
endlocal
