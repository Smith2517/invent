-- Datos de prueba para el checklist de navegador (docs/CHECKLIST_NAVEGADOR.md)
-- SOLO para db_patrimonio_test. Se insertan "en crudo" (como lo haría el script de importación),
-- sin pasar por Request::sanitize(), para reproducir §2.6 (doble escape) y §5.1 (XSS en el DOM).
-- La carga XSS es inofensiva: sólo muestra alert('XSS-<lugar>'). Todos los registros llevan el prefijo ZZ-PRUEBA.
-- Deshacer con: tests/fixtures/navegador_seed_rollback.sql

-- Salvaguarda: aborta si no es la copia
DELIMITER //
BEGIN NOT ATOMIC
  IF DATABASE() <> 'db_patrimonio_test' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ABORTADO: este script sólo se ejecuta en db_patrimonio_test';
  END IF;
END //
DELIMITER ;

-- Causal de baja (catálogo usado por el modal de búsqueda de assets/index.php:2400-2405)
INSERT INTO discharge_reasons (code, name, correlative, status)
VALUES ('ZZ-PRUEBA', 'Causal <img src=x onerror=alert(''XSS-causal'')> "comillas" & Ñandú', '99', 1);

-- Centro de costo (modal de búsqueda, assets/index.php:2342-2349)
INSERT INTO cost_centers (code, name, branch, status)
VALUES ('ZZ-PRUEBA', 'CC <img src=x onerror=alert(''XSS-cc'')> O''Brien & Cía', 'Sede "Prueba"', 1);

-- Responsable (modal de búsqueda y padrón)
INSERT INTO responsibles (dni, names, surnames, position, office_id, status)
VALUES ('ZZ000001', 'Ana <b>Negrita</b>', 'O''Brien & Pérez', 'Cargo "con comillas"', 1, 1);

-- Bien con caracteres especiales (reportes, inventario, PDF, CSV, etiqueta)
INSERT INTO assets (custom_code, subgroup_id, type, entry_date, asset_status, brand, model, characteristics,
                    responsible_id, office_id, location_id, funding_source_id, observations, status)
SELECT 'ZZ-PRUEBA-001', 1, 'Escritorio 1.20" <img src=x onerror=alert(''XSS-bien'')> & silla', '2026-10-01', 'Bueno',
       'Marca "A&B"', 'Mod. <i>X</i>', 'Características: ñ Ó á é í ó ú – “curvas” €',
       (SELECT id FROM responsibles WHERE dni = 'ZZ000001'), 1, 1, 7, 'Obs. O''Higgins & <script>alert(''XSS-obs'')</script>', 1;

-- Resto de catálogos (ruta crítica del checklist: cada listado y modal debe mostrarlos como texto)
INSERT INTO `groups` (code, description, status)
VALUES ('ZZ-PRUEBA', 'Grupo <img src=x onerror=alert(''XSS-grupo'')> & "Cía"', 1);
INSERT INTO subgroups (group_id, code, description, status)
SELECT id, 'ZZ-PRUEBA', 'Subgrupo <img src=x onerror=alert(''XSS-subgrupo'')> O''Neil', 1 FROM `groups` WHERE code = 'ZZ-PRUEBA';
INSERT INTO offices (code, name, status)
VALUES ('ZZ-PRUEBA', 'Oficina <img src=x onerror=alert(''XSS-oficina'')> & Área', 1);
INSERT INTO locations (code, name, address, status)
VALUES ('ZZ-PRUEBA', 'Local <img src=x onerror=alert(''XSS-local'')>', 'Jr. "Prueba" 123 & Av. O''Higgins', 1);
INSERT INTO funding_sources (code, name, source_type, status)
VALUES ('ZZ-PRUEBA', 'Fuente <img src=x onerror=alert(''XSS-fuente'')> & RDR', 'ZZ', 1);
INSERT INTO sunass_classes (code, name, status)
VALUES ('ZZ-PRUEBA', 'Clase <img src=x onerror=alert(''XSS-sunass'')> "Agua" & Desagüe', 1);
INSERT INTO accounting_accounts (code, name, element_desc, status)
VALUES ('ZZ-PRUEBA', 'Cuenta <img src=x onerror=alert(''XSS-cuenta'')> & Activo', 'Elemento "ZZ"', 1);
INSERT INTO roles (name, description, status)
VALUES ('ZZ-PRUEBA <img src=x onerror=alert(''XSS-rol'')>', 'Rol de prueba & "comillas"', 1);
-- Usuario sin acceso posible (hash de una contraseña aleatoria descartada); rol Consulta (3)
INSERT INTO users (username, password, email, full_name, role_id, status)
VALUES ('zz_prueba_xss', '$2y$10$abcdefghijklmnopqrstuuNoUsableHashNoUsableHashNoUsabl', 'zz_prueba_xss@prueba.invalid',
        'Usuario <img src=x onerror=alert(''XSS-usuario'')> O''Brien', 3, 0);

SELECT 'Datos de prueba cargados' AS resultado,
       (SELECT COUNT(*) FROM assets WHERE custom_code LIKE 'ZZ-PRUEBA%') AS bienes,
       (SELECT COUNT(*) FROM responsibles WHERE dni = 'ZZ000001') AS responsables,
       (SELECT COUNT(*) FROM cost_centers WHERE code = 'ZZ-PRUEBA') AS centros_costo,
       (SELECT COUNT(*) FROM discharge_reasons WHERE code = 'ZZ-PRUEBA') AS causales,
       (SELECT COUNT(*) FROM `groups` WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM subgroups WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM offices WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM locations WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM funding_sources WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM sunass_classes WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM accounting_accounts WHERE code = 'ZZ-PRUEBA')
     + (SELECT COUNT(*) FROM roles WHERE name LIKE 'ZZ-PRUEBA%')
     + (SELECT COUNT(*) FROM users WHERE username = 'zz_prueba_xss') AS otros_catalogos_9;
