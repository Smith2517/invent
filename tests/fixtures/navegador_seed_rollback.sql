-- Deshace tests/fixtures/navegador_seed.sql (SOLO db_patrimonio_test)
-- Borra físicamente los registros ZZ-PRUEBA y lo que el checklist haya generado sobre ellos.

DELIMITER //
BEGIN NOT ATOMIC
  IF DATABASE() <> 'db_patrimonio_test' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ABORTADO: este script sólo se ejecuta en db_patrimonio_test';
  END IF;
END //
DELIMITER ;

SET @ids := (SELECT GROUP_CONCAT(id) FROM assets WHERE custom_code LIKE 'ZZ-PRUEBA%');
DELETE FROM inventory_verifications WHERE FIND_IN_SET(asset_id, @ids);
DELETE FROM movements             WHERE FIND_IN_SET(asset_id, @ids);
DELETE FROM asset_photos          WHERE FIND_IN_SET(asset_id, @ids);
DELETE FROM assets                WHERE custom_code LIKE 'ZZ-PRUEBA%';
DELETE FROM responsibles          WHERE dni = 'ZZ000001';
DELETE FROM cost_centers          WHERE code = 'ZZ-PRUEBA';
DELETE FROM discharge_reasons     WHERE code = 'ZZ-PRUEBA';
DELETE FROM subgroups             WHERE code = 'ZZ-PRUEBA';
DELETE FROM `groups`              WHERE code = 'ZZ-PRUEBA';
DELETE FROM offices               WHERE code = 'ZZ-PRUEBA';
DELETE FROM locations             WHERE code = 'ZZ-PRUEBA';
DELETE FROM funding_sources       WHERE code = 'ZZ-PRUEBA';
DELETE FROM sunass_classes        WHERE code = 'ZZ-PRUEBA';
DELETE FROM accounting_accounts   WHERE code = 'ZZ-PRUEBA';
DELETE FROM role_permissions      WHERE role_id IN (SELECT id FROM roles WHERE name LIKE 'ZZ-PRUEBA%');
DELETE FROM roles                 WHERE name LIKE 'ZZ-PRUEBA%';
DELETE FROM users                 WHERE username = 'zz_prueba_xss';

SELECT 'Datos de prueba retirados' AS resultado,
       (SELECT COUNT(*) FROM assets WHERE custom_code LIKE 'ZZ-PRUEBA%') AS bienes_restantes;
