<?php
/**
 * Definición de Rutas del Enrutador Dinámico
 * 
 * Parámetros del Router:
 * $router->get($ruta, $controladorAccion, $permisosRequeridos, $middlewaresExtra);
 * $router->post($ruta, $controladorAccion, $permisosRequeridos, $middlewaresExtra);
 */

// Middlewares comunes
$auth = [\App\Middlewares\AuthMiddleware::class];

// -----------------------------------------------------
// Rutas Públicas y de Autenticación
// -----------------------------------------------------
$router->get('/login', 'AuthController@login');
$router->post('/login', 'AuthController@loginPost');
$router->post('/logout', 'AuthController@logout', [], $auth);   // §2.11: POST + CSRF
$router->get('/forbidden', 'AuthController@forbidden');

// -----------------------------------------------------
// Dashboard Principal
// -----------------------------------------------------
$router->get('/', 'DashboardController@index', ['DASHBOARD_VIEW'], $auth);
// Fase 7: indicadores por bloque (padrón actual, ingresos por mes de un año, inventario de una campaña, movimientos de un período)
$router->get('/api/dashboard/padron', 'DashboardController@ajaxPadron', ['DASHBOARD_VIEW'], $auth);
$router->get('/api/dashboard/ingresos', 'DashboardController@ajaxEntries', ['DASHBOARD_VIEW'], $auth);
$router->get('/api/dashboard/inventario', 'DashboardController@ajaxInventory', ['DASHBOARD_VIEW', 'INVENTORY_VIEW'], $auth);
$router->get('/api/dashboard/movimientos', 'DashboardController@ajaxMovements', ['DASHBOARD_VIEW', 'ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Reportes Analíticos Detallados
// -----------------------------------------------------
$router->get('/reports', 'ReportController@index', ['REPORT_VIEW'], $auth);
$router->post('/api/reports/buscar', 'ReportController@ajaxSearch', ['REPORT_VIEW'], $auth);
// Fase 6: consultas de inventario por campaña, movimientos y bajas; exportación CSV/PDF con los mismos filtros
$router->post('/api/reports/inventario', 'ReportController@ajaxInventory', ['REPORT_VIEW', 'INVENTORY_VIEW'], $auth);
$router->post('/api/reports/movimientos', 'ReportController@ajaxMovements', ['REPORT_VIEW', 'ASSET_VIEW'], $auth);
$router->post('/api/reports/bajas', 'ReportController@ajaxDischarges', ['REPORT_VIEW', 'ASSET_VIEW'], $auth);
$router->get('/reports/csv/{tipo}', 'ReportController@exportCsv', ['REPORT_VIEW', 'REPORT_EXCEL'], $auth);
$router->get('/reports/pdf/{tipo}', 'ReportController@exportPdf', ['REPORT_VIEW', 'REPORT_PDF'], $auth);
// 2026-11-11: Excel .xlsx con formato (reemplaza al CSV en la pantalla de Reportes; la ruta CSV se conserva)
$router->get('/reports/excel/{tipo}', 'ReportController@exportExcel', ['REPORT_VIEW', 'REPORT_EXCEL'], $auth);

// -----------------------------------------------------
// Rutas de Bienes Patrimoniales (Cambiado de /assets a /bienes para evitar conflicto de carpeta física)
// -----------------------------------------------------
$router->get('/bienes', 'AssetController@index', ['ASSET_VIEW'], $auth);
// Fase 8: la "eliminación" es la BAJA explícita (estado DADO_DE_BAJA + datos de baja + movimiento); se conserva la ruta
$router->post('/bienes/eliminar/{id}', 'AssetController@delete', ['ASSET_DELETE'], $auth);
// Fase 8: archivar / reactivar (permiso nuevo ASSET_ARCHIVE, migración 007)
$router->post('/bienes/archivar/{id}', 'AssetController@archive', ['ASSET_ARCHIVE'], $auth);
$router->post('/bienes/reactivar/{id}', 'AssetController@reactivate', ['ASSET_ARCHIVE'], $auth);
$router->get('/bienes/ficha/{id}', 'AssetController@print', ['ASSET_PRINT'], $auth);
$router->get('/bienes/etiqueta/{id}', 'AssetController@label', ['ASSET_PRINT'], $auth);
$router->get('/bienes/exportar', 'AssetController@export', ['ASSET_EXPORT'], $auth);

// -----------------------------------------------------
// Rutas de Toma de Inventario Físico Anual (Escáner y Campañas)
// -----------------------------------------------------
$router->get('/inventario', 'InventoryController@index', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/campana/crear', 'InventoryController@ajaxCreateCampaign', ['INVENTORY_CREATE'], $auth);
// Fase 4: edición y cierre de campañas (permiso de gestión de campañas)
$router->post('/api/inventario/campana/actualizar/{id}', 'InventoryController@ajaxUpdateCampaign', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/campana/cerrar/{id}', 'InventoryController@ajaxCloseCampaign', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/campana/seleccionar/{id}', 'InventoryController@ajaxSetCampaign', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/buscar-bien', 'InventoryController@ajaxScanSearch', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/buscar-catalogo', 'InventoryController@ajaxSearchCatalog', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/verificar', 'InventoryController@ajaxVerify', ['INVENTORY_EDIT'], $auth);
// Fase 4: anular/revertir exige INVENTORY_DELETE ("Revertir verificaciones de inventario"); antes, INVENTORY_EDIT
$router->post('/api/inventario/revertir', 'InventoryController@ajaxRevert', ['INVENTORY_DELETE'], $auth);
$router->post('/api/inventario/datatable', 'InventoryController@ajaxDatatable', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/datatable', 'InventoryController@ajaxDatatable', ['INVENTORY_VIEW'], $auth);
// INVENT Mobile: asignación EXCLUSIVA de bienes por campaña (sólo restringe la app; requiere las migraciones 014 y 015)
$router->get('/inventario/asignaciones', 'CampaignAssignmentController@index', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/asignaciones/detalle/{id}', 'CampaignAssignmentController@ajaxDetail', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/asignaciones/resumen', 'CampaignAssignmentController@ajaxSummary', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/asignaciones/bienes', 'CampaignAssignmentController@ajaxSearch', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/asignaciones/responsable', 'CampaignAssignmentController@ajaxUserAssets', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/asignaciones/revisar', 'CampaignAssignmentController@ajaxPreview', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/asignaciones/asignar', 'CampaignAssignmentController@ajaxAssign', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/asignaciones/retirar', 'CampaignAssignmentController@ajaxWithdraw', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/asignaciones/reasignar', 'CampaignAssignmentController@ajaxReassign', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/asignaciones/revocar/{id}', 'CampaignAssignmentController@ajaxRevoke', ['INVENTORY_CREATE'], $auth);
$router->get('/api/inventario/asignaciones/historial', 'CampaignAssignmentController@ajaxHistory', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/asignaciones/responsables', 'CampaignAssignmentController@ajaxAddResponsibles', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/asignaciones/quitar-responsable', 'CampaignAssignmentController@ajaxRemoveResponsible', ['INVENTORY_CREATE'], $auth);
// Panel web de campañas: listado con indicadores y detalle (crear/editar/cerrar: /api/inventario/campana/*)
$router->get('/inventario/campanas', 'CampaignController@index', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/campanas', 'CampaignController@ajaxList', ['INVENTORY_VIEW'], $auth);
$router->get('/inventario/campanas/{id}', 'CampaignController@show', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/campanas/{id}/resumen', 'CampaignController@ajaxSummary', ['INVENTORY_VIEW'], $auth);

// Endpoints AJAX para CRUD en Modales
$router->get('/api/bienes/detalle/{id}', 'AssetController@ajaxDetail', ['ASSET_VIEW'], $auth);
// Fase 5: historial de movimientos de un bien (sólo lectura)
$router->get('/api/bienes/historial/{id}', 'AssetController@ajaxHistory', ['ASSET_VIEW'], $auth);
$router->post('/api/bienes/guardar', 'AssetController@ajaxSave', ['ASSET_CREATE'], $auth);
$router->post('/api/bienes/actualizar/{id}', 'AssetController@ajaxUpdate', ['ASSET_EDIT'], $auth);
$router->post('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);
$router->get('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);

// APIs AJAX Auxiliares para Bienes
$router->get('/api/bienes/buscar-por-codigo', 'AssetController@ajaxGetIdByCode', ['ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Fase 13 · RETIRADAS: las pantallas y APIs de los catálogos administrativos de AVALON (grupos y subgrupos, fuentes de
// financiamiento, centros de costo, plan de cuentas y clases SUNASS) y del catálogo propio de motivos de archivamiento.
// Fuera del uso funcional desde la Fase 8 (y la 009); sin referencias en el código operativo. Sus TABLAS y DATOS se
// conservan sin cambios en la base de datos: ver docs/FASE13_LIMPIEZA_ESTRUCTURA_ADMINISTRATIVA.md.
// -----------------------------------------------------

// -----------------------------------------------------
// Fase 8: catálogos operativos (categorías de bienes)
// -----------------------------------------------------
$router->get('/asset-categories', 'AssetCategoryController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/asset-categories/detalle/{id}', 'AssetCategoryController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/asset-categories/guardar', 'AssetCategoryController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-categories/actualizar/{id}', 'AssetCategoryController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-categories/eliminar/{id}', 'AssetCategoryController@ajaxDelete', ['CATALOG_DELETE'], $auth);

// -----------------------------------------------------
// Rutas de Responsables de Custodio
// -----------------------------------------------------
$router->get('/responsibles', 'ResponsibleController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/responsibles/detalle/{id}', 'ResponsibleController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/responsibles/guardar', 'ResponsibleController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/responsibles/actualizar/{id}', 'ResponsibleController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/responsibles/eliminar/{id}', 'ResponsibleController@ajaxDelete', ['CATALOG_EDIT'], $auth);
$router->get('/api/responsibles/lookup', 'ResponsibleController@ajaxLookup', ['ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Rutas de Oficinas / Áreas
// -----------------------------------------------------
$router->get('/offices', 'OfficeController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/offices/detalle/{id}', 'OfficeController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/offices/guardar', 'OfficeController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/offices/actualizar/{id}', 'OfficeController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/offices/eliminar/{id}', 'OfficeController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Locales / Localidades
// -----------------------------------------------------
$router->get('/locations', 'LocationController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/locations/detalle/{id}', 'LocationController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/locations/guardar', 'LocationController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/locations/actualizar/{id}', 'LocationController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/locations/eliminar/{id}', 'LocationController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// -----------------------------------------------------
// Causales de Baja (también motivos de archivamiento: migración 009)
// -----------------------------------------------------
$router->get('/discharge-reasons', 'DischargeReasonController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/discharge-reasons/detalle/{id}', 'DischargeReasonController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/discharge-reasons/guardar', 'DischargeReasonController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/discharge-reasons/actualizar/{id}', 'DischargeReasonController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/discharge-reasons/eliminar/{id}', 'DischargeReasonController@ajaxDelete', ['CATALOG_DELETE'], $auth);
$router->get('/api/discharge-reasons/lookup', 'DischargeReasonController@ajaxLookup', ['ASSET_VIEW'], $auth);


// -----------------------------------------------------
// Rutas de Usuarios y Roles (Modal/AJAX)
// -----------------------------------------------------
$router->get('/roles', 'RoleController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/roles/detalle/{id}', 'RoleController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/roles/actualizar/{id}', 'RoleController@ajaxUpdate', ['ROLE_EDIT'], $auth);

$router->get('/users', 'UserController@index', ['USER_VIEW'], $auth);
$router->get('/api/users/detalle/{id}', 'UserController@ajaxDetail', ['USER_VIEW'], $auth);
$router->post('/api/users/guardar', 'UserController@ajaxSave', ['USER_CREATE'], $auth);
$router->post('/api/users/actualizar/{id}', 'UserController@ajaxUpdate', ['USER_EDIT'], $auth);
$router->post('/api/users/eliminar/{id}', 'UserController@ajaxDelete', ['USER_DELETE'], $auth);

// -----------------------------------------------------
// INVENT Mobile · API REST móvil (Fase 2). Autenticación por token Bearer (MobileAuthMiddleware), sin sesión ni CSRF
// (Router::post exceptúa sólo el prefijo /api/mobile/). Los permisos (INVENTORY_VIEW, USER_EDIT…) y la asignación de
// campañas se comprueban en cada controlador. Requiere las migraciones 014 y 015 COMPLETAS (MobileSchema): sin ellas, 503 MOBILE_API_UNAVAILABLE; a medias, 503 MOBILE_API_INCOMPLETE.
// -----------------------------------------------------
$mobile = [\App\Middlewares\MobileAuthMiddleware::class];
$router->post('/api/mobile/auth/login', 'MobileAuthController@login');
$router->post('/api/mobile/auth/refresh', 'MobileAuthController@refresh');
$router->post('/api/mobile/auth/logout', 'MobileAuthController@logout', [], $mobile);
$router->get('/api/mobile/me', 'MobileAuthController@me', [], $mobile);
$router->post('/api/mobile/devices/register', 'MobileDeviceController@register', [], $mobile);
$router->get('/api/mobile/devices', 'MobileDeviceController@index', [], $mobile);
$router->post('/api/mobile/devices/{id}/revoke', 'MobileDeviceController@revoke', [], $mobile);
$router->get('/api/mobile/campaigns', 'MobileCampaignController@index', [], $mobile);
$router->get('/api/mobile/campaigns/{id}/download', 'MobileCampaignController@download', [], $mobile);
$router->get('/api/mobile/campaigns/{id}/assets/{assetId}', 'MobileCampaignController@asset', [], $mobile);
// Fase 3: búsqueda de un código escaneado y sincronización de verificaciones (requiere además la migración 015)
$router->get('/api/mobile/campaigns/{id}/lookup', 'MobileCampaignController@lookup', [], $mobile);
$router->post('/api/mobile/sync/operations', 'MobileSyncController@operations', [], $mobile);
$router->get('/api/mobile/sync/operations/{opUuid}', 'MobileSyncController@status', [], $mobile);
$router->post('/api/mobile/sync/operations/{opUuid}/photos', 'MobileSyncController@photo', [], $mobile);
