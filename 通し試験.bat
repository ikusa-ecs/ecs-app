@echo off
rem ===== ECS toshi shiken (browser run-through) =====
rem Double click this file. A browser (Edge) moves by itself and checks:
rem   - every screen opens without JS errors or server errors
rem   - register a project, edit date/count/note, press kakutei, reopen -> really saved
rem   - the bug report button works
rem SAFE: it uses a COPY of your local database (storage\e2e\e2e.sqlite).
rem       Real data and production are never touched. Nothing is sent outside.
cd /d "%~dp0tests\e2e"

if not exist node_modules (
  echo First time setup...
  call npm install --no-audit --no-fund
)

echo.
echo ==========================================
echo  Toshi shiken wo hajimemasu. 15-20 pun kakarimasu.
echo  (Honmono no data ni wa sawarimasen)
echo ==========================================
echo.

call npx playwright test
if errorlevel 1 (
  echo.
  echo ##########################################
  echo  NG : doko ka kowarete imasu.
  echo       Kekka wa kono gamen to storage\e2e\report\index.html
  echo ##########################################
) else (
  echo.
  echo ==========================================
  echo  OK : zenbu tooshimashita.
  echo ==========================================
)
echo.
pause
