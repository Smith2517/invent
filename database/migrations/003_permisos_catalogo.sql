-- 003 · §2.2 · Permisos propios para catálogos (CATALOG_*), separados de la matriz de roles (ROLE_*)
-- Fecha: 2026-10-02 · Rama: fix/diagnostico-2026-10-2c
-- Efecto: crea CATALOG_VIEW/CREATE/EDIT/DELETE y los asigna a cada rol que hoy tiene el ROLE_* equivalente,
--         así nadie gana ni pierde acceso. Desde aquí ROLE_* sólo gobierna /roles.
INSERT INTO `permissions` (`code`, `description`, `module`) VALUES
    ('CATALOG_VIEW',   'Ver catálogos y parámetros',      'Catálogos'),
    ('CATALOG_CREATE', 'Crear registros de catálogos',    'Catálogos'),
    ('CATALOG_EDIT',   'Editar registros de catálogos',   'Catálogos'),
    ('CATALOG_DELETE', 'Eliminar registros de catálogos', 'Catálogos');

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT rp.role_id, pc.id
FROM `role_permissions` rp
JOIN `permissions` pr ON pr.id = rp.permission_id
JOIN `permissions` pc ON pc.code = REPLACE(pr.code, 'ROLE_', 'CATALOG_')
WHERE pr.code IN ('ROLE_VIEW', 'ROLE_CREATE', 'ROLE_EDIT', 'ROLE_DELETE');
