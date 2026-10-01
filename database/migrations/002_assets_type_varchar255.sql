-- 002 · §1.9 · Ampliar la denominación del bien (assets.type) de VARCHAR(50) a VARCHAR(255)
-- Fecha: 2026-10-01 · Rama: fix/diagnostico-2026-10
-- Efecto: evita que nuevas denominaciones se trunquen en silencio (sql_mode no estricto).
-- NO corrige las 26 denominaciones ya truncadas: listarlas con
--   php database/tools/listar_denominaciones_50.php > denominaciones_50.csv
-- y cotejarlas con el Excel de origen antes de cualquier corrección de datos.

ALTER TABLE `assets`
    MODIFY `type` VARCHAR(255) NOT NULL;
