@echo off
setlocal
cd /d "%~dp0"
set "PHP=C:\xampp\php\php.exe"
set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%PHP%" (
  echo [X] PHP XAMPP tidak dijumpai di %PHP%
  pause & exit /b 1
)
echo [0] Pasang fail rahsia localhost (asal dari hosting disimpan sebagai saserco-rahsia.ASAL-DARI-HOSTING.php)...
if exist "saserco-rahsia.zzlocal.php" (
  if exist "saserco-rahsia.php" if not exist "saserco-rahsia.ASAL-DARI-HOSTING.php" ren "saserco-rahsia.php" "saserco-rahsia.ASAL-DARI-HOSTING.php"
  copy /y "saserco-rahsia.zzlocal.php" "saserco-rahsia.php" >nul
  "%PHP%" "%~dp0jana_kunci.php" "saserco-rahsia.php"
)
if not exist "%MYSQL%" (
  echo [X] MySQL XAMPP tidak dijumpai di %MYSQL%
  pause & exit /b 1
)
"%MYSQL%" -u root -e "SELECT 1" >nul 2>nul
if errorlevel 1 (
  echo [X] MySQL belum berjalan. Buka XAMPP Control Panel dan tekan Start pada MySQL.
  pause & exit /b 1
)
echo [1] Cipta semula pangkalan data zz_saserco (data dummy sahaja)...
"%MYSQL%" -u root -e "DROP DATABASE IF EXISTS `zz_saserco`; CREATE DATABASE `zz_saserco` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if errorlevel 1 ( echo [X] Gagal cipta DB & pause & exit /b 1 )
echo [2] Cipta jadual + data dummy...
"%PHP%" zz_demo_seed.php
if errorlevel 1 ( echo [X] Setup gagal - lihat mesej di atas. & pause & exit /b 1 )
echo.
echo SIAP. Pastikan Apache Start, kemudian buka http://localhost/zz_saserco/teamsucoop.site/
start "" notepad "%CD%\zz_LOGIN-INFO.txt"
start "" http://localhost/zz_saserco/teamsucoop.site/
pause
