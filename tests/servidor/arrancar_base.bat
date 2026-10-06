@echo off
REM Línea base (HEAD anterior a 2A+2B = codigo publicado hoy) contra db_patrimonio_test
REM Abrir en el navegador: http://127.0.0.1:8091/invent/
set INVENT_ROOT=C:\xampp\worktrees\invent-base
set INVENT_PORT=8091
title Invent BASE :8091 (db_patrimonio_test)
C:\xampp\php\php.exe -S 127.0.0.1:8091 -t "%INVENT_ROOT%\public" "C:\xampp\worktrees\servidor\router.php"
