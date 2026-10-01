-- 001 rollback · §1.7 · Quitar 'Chatarra' de inventory_verifications.asset_status
-- Seguridad: se activa modo estricto SÓLO en esta sesión para que el ALTER falle
-- (Data truncated) si existe alguna verificación con 'Chatarra', en lugar de convertirla en ''.
-- Si falla: revisar esas filas y decidir su estado manualmente antes de reintentar.

SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION';

ALTER TABLE `inventory_verifications`
    MODIFY `asset_status` ENUM('Bueno','Regular','Malo') NOT NULL DEFAULT 'Bueno';
