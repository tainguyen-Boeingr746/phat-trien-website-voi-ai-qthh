@echo off
chcp 65001 >nul
title FASTFOOD - Import & Update Database

set "PHP_EXE="

for /d %%D in ("D:\laragon\bin\php\php-*") do (
    if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
)
if not defined PHP_EXE (
    for /d %%D in ("C:\laragon\bin\php\php-*") do (
        if exist "%%D\php.exe" set "PHP_EXE=%%D\php.exe"
    )
)
if not defined PHP_EXE (
    where php >nul 2>&1 && set "PHP_EXE=php"
)

if not defined PHP_EXE (
    echo [LOI] Khong tim thay php.exe trong Laragon hoac PATH!
    pause
    exit /b 1
)

echo ====================================================
echo   FASTFOOD - CONG CU KHOI TAO & CAP NHAT DATABASE
echo ====================================================
echo.
echo   [1] Cap nhat / Chay bo sung migration (Giu nguyen du lieu)
echo   [2] Cai dat lai tu dau (Xoa DB cu & Import moi hoan toan)
echo   [0] Thoat
echo.
set /p choice=Nhap lua chon cua ban (mac dinh 1): 

if "%choice%"=="0" exit /b 0
if "%choice%"=="2" (
    echo.
    set /p confirm=Ban chac chan muon XOA du lieu cu va cai lai tu dau? (y/N): 
    if /i "%confirm%"=="y" (
        "%PHP_EXE%" "%~dp0setup_db.php" --fresh
    ) else (
        echo Da huy thao tac.
    )
) else (
    "%PHP_EXE%" "%~dp0setup_db.php"
)

echo.
pause
