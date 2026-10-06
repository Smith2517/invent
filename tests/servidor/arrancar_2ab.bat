@echo off
REM Entrega (i) 2A+2B contra db_patrimonio_test
REM Abrir en el navegador: http://127.0.0.1:8092/invent/
set INVENT_ROOT=C:\xampp\worktrees\invent-2ab
set INVENT_PORT=8092
title Invent 2A+2B :8092 (db_patrimonio_test)
C:\xampp\php\php.exe -S 127.0.0.1:8092 -t "%INVENT_ROOT%\public" "C:\xampp\worktrees\servidor\router.php"
