-- 001 · §1.7 · Agregar 'Chatarra' al estado de conservación constatado en inventario
-- Fecha: 2026-10-01 · Rama: fix/diagnostico-2026-10
-- Efecto: inventory_verifications.asset_status acepta los mismos valores que assets.asset_status.
--         Hasta ahora, verificar un bien en estado 'Chatarra' guardaba '' sin error (sql_mode no estricto).
-- No modifica datos existentes.

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo','Chatarra') NOT NULL DEFAULT 'Bueno';
