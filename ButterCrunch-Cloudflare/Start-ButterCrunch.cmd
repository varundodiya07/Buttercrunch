@echo off
setlocal
title ButterCrunch - Private mobile preview
cd /d "%~dp0"
set "PHP_EXE=C:\xampp\php\php.exe"
if not exist "%PHP_EXE%" (
 echo Could not find XAMPP PHP at C:\xampp\php\php.exe.
 pause
 exit /b 1
)
"%PHP_EXE%" "%~dp0preview.php"
if errorlevel 1 pause
endlocal
