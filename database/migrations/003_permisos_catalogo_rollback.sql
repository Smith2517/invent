-- 003 rollback · §2.2 · Quitar CATALOG_* (role_permissions se borra en cascada)
DELETE FROM `permissions` WHERE `code` IN ('CATALOG_VIEW', 'CATALOG_CREATE', 'CATALOG_EDIT', 'CATALOG_DELETE');
