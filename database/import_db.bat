@echo off
chcp 65001 >nul
title FASTFOOD - Database Setup

set "PHP_EXE="
set "choice="
set "confirm="

for /d %%D in ("D:\laragon\bin\php\php-*") do (
    if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
)
if not defined PHP_EXE (
    for /d %%D in ("C:\laragon\bin\php\php-*") do (
        if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
    )
)
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE if exist "D:\xampp\php\php.exe" set "PHP_EXE=D:\xampp\php\php.exe"
if not defined PHP_EXE (
    where php >nul 2>&1 && set "PHP_EXE=php"
)

if exist "C:\xampp\mysql\bin\mysql.exe" (
    set "PATH=C:\xampp\mysql\bin;%PATH%"
) else if exist "D:\xampp\mysql\bin\mysql.exe" (
    set "PATH=D:\xampp\mysql\bin;%PATH%"
)

if not defined PHP_EXE (
    echo [LOI] Khong tim thay php.exe trong Laragon, XAMPP hoac PATH!
    pause
    exit /b 1
)

echo ====================================================
echo   FASTFOOD - CONG CU KHOI TAO VA CAP NHAT DATABASE
echo ====================================================
echo.
echo   [1] Cap nhat / Chay bo sung migration (Giu nguyen du lieu)
echo   [2] Cai dat lai tu dau - Xoa DB cu va import moi hoan toan
echo   [0] Thoat
echo.
set /p choice=Nhap lua chon cua ban (mac dinh 1): 

if "%choice%"=="0" exit /b 0
if "%choice%"=="2" goto fresh_setup

"%PHP_EXE%" "%~dp0setup_db.php"
goto finish

:fresh_setup
echo.
set /p confirm=Ban chac chan muon XOA du lieu cu va cai lai tu dau? (y/N):
if /i not "%confirm%"=="y" goto cancelled
"%PHP_EXE%" "%~dp0setup_db.php" --fresh
goto finish

:cancelled
echo Da huy thao tac.

:finish
echo.
pause
