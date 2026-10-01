-- 002 rollback · §1.9 · Volver assets.type a VARCHAR(50)
-- Seguridad: modo estricto (sin NO_ZERO_DATE: hay fechas 0000-00-00 heredadas) SÓLO en esta sesión para que el ALTER falle (Data too long)
-- si alguna denominación supera 50 caracteres, en lugar de truncarla.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `assets`
    MODIFY `type` VARCHAR(50) NOT NULL;
