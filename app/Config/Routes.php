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

// Endpoints AJAX para CRUD en Modales
$router->get('/api/bienes/detalle/{id}', 'AssetController@ajaxDetail', ['ASSET_VIEW'], $auth);
// Fase 5: historial de movimientos de un bien (sólo lectura)
$router->get('/api/bienes/historial/{id}', 'AssetController@ajaxHistory', ['ASSET_VIEW'], $auth);
$router->post('/api/bienes/guardar', 'AssetController@ajaxSave', ['ASSET_CREATE'], $auth);
$router->post('/api/bienes/actualizar/{id}', 'AssetController@ajaxUpdate', ['ASSET_EDIT'], $auth);
$router->post('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);
$router->get('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);

// APIs AJAX Auxiliares para Bienes
$router->get('/api/subgroups/by-group/{group_id}', 'SubgroupController@byGroup', ['ASSET_VIEW'], $auth);
$router->get('/api/bienes/buscar-por-codigo', 'AssetController@ajaxGetIdByCode', ['ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Fase 8 · RETIRADAS DEL USO FUNCIONAL (datos administrativos de AVALON): grupos y subgrupos, fuentes de financiamiento,
// centros de costo, cuentas contables y clases SUNASS ya no figuran en el menú, el formulario de bienes, los filtros, los
// reportes ni el dashboard. Las rutas y su código se conservan (no destructivo) hasta la fase de limpieza: ver INFORME_FASE_8.
// -----------------------------------------------------
// Rutas de Gestión de Parámetros de Bienes (Grupos y Subgrupos)
// -----------------------------------------------------
// Rutas de Grupos
$router->get('/groups', 'GroupController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/groups/detalle/{id}', 'GroupController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/groups/guardar', 'GroupController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/groups/actualizar/{id}', 'GroupController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/groups/eliminar/{id}', 'GroupController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// Rutas de Subgrupos
$router->get('/api/subgroups/detalle/{id}', 'SubgroupController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/subgroups/guardar', 'SubgroupController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/subgroups/actualizar/{id}', 'SubgroupController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/subgroups/eliminar/{id}', 'SubgroupController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// -----------------------------------------------------
// Fase 8: catálogos operativos (categorías de bienes y motivos de archivamiento)
// -----------------------------------------------------
$router->get('/asset-categories', 'AssetCategoryController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/asset-categories/detalle/{id}', 'AssetCategoryController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/asset-categories/guardar', 'AssetCategoryController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-categories/actualizar/{id}', 'AssetCategoryController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-categories/eliminar/{id}', 'AssetCategoryController@ajaxDelete', ['CATALOG_DELETE'], $auth);
$router->get('/archive-reasons', 'ArchiveReasonController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/archive-reasons/detalle/{id}', 'ArchiveReasonController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/archive-reasons/guardar', 'ArchiveReasonController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/archive-reasons/actualizar/{id}', 'ArchiveReasonController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/archive-reasons/eliminar/{id}', 'ArchiveReasonController@ajaxDelete', ['CATALOG_DELETE'], $auth);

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
// Rutas de Fuentes de Financiamiento
// -----------------------------------------------------
$router->get('/funding-sources', 'FundingSourceController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/funding-sources/detalle/{id}', 'FundingSourceController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/funding-sources/guardar', 'FundingSourceController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/funding-sources/actualizar/{id}', 'FundingSourceController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/funding-sources/eliminar/{id}', 'FundingSourceController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Locales / Localidades
// -----------------------------------------------------
$router->get('/locations', 'LocationController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/locations/detalle/{id}', 'LocationController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/locations/guardar', 'LocationController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/locations/actualizar/{id}', 'LocationController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/locations/eliminar/{id}', 'LocationController@ajaxDelete', ['CATALOG_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Catálogos Contables y Regulatorios
// -----------------------------------------------------
// Centros de Costo
$router->get('/cost-centers', 'CostCenterController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/cost-centers/detalle/{id}', 'CostCenterController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/cost-centers/guardar', 'CostCenterController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/cost-centers/actualizar/{id}', 'CostCenterController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/cost-centers/eliminar/{id}', 'CostCenterController@ajaxDelete', ['CATALOG_DELETE'], $auth);
$router->get('/api/cost-centers/lookup', 'CostCenterController@ajaxLookup', ['ASSET_VIEW'], $auth);

// Cuentas Contables del Activo
$router->get('/asset-accounts', 'AssetAccountController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/asset-accounts/detalle/{id}', 'AssetAccountController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/asset-accounts/guardar', 'AssetAccountController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-accounts/actualizar/{id}', 'AssetAccountController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/asset-accounts/eliminar/{id}', 'AssetAccountController@ajaxDelete', ['CATALOG_DELETE'], $auth);
$router->get('/api/asset-accounts/lookup', 'AssetAccountController@ajaxLookup', ['ASSET_VIEW'], $auth);
$router->post('/api/asset-accounts/datatable', 'AssetAccountController@ajaxDatatable', ['CATALOG_VIEW'], $auth);
$router->get('/api/asset-accounts/datatable', 'AssetAccountController@ajaxDatatable', ['CATALOG_VIEW'], $auth);
$router->post('/api/asset-accounts/lookup-datatable', 'AssetAccountController@ajaxLookupDatatable', ['ASSET_VIEW'], $auth);
$router->get('/api/asset-accounts/lookup-datatable', 'AssetAccountController@ajaxLookupDatatable', ['ASSET_VIEW'], $auth);

// Clases SUNASS
$router->get('/sunass-classes', 'SunassClassController@index', ['CATALOG_VIEW'], $auth);
$router->get('/api/sunass-classes/detalle/{id}', 'SunassClassController@ajaxDetail', ['CATALOG_VIEW'], $auth);
$router->post('/api/sunass-classes/guardar', 'SunassClassController@ajaxSave', ['CATALOG_EDIT'], $auth);
$router->post('/api/sunass-classes/actualizar/{id}', 'SunassClassController@ajaxUpdate', ['CATALOG_EDIT'], $auth);
$router->post('/api/sunass-classes/eliminar/{id}', 'SunassClassController@ajaxDelete', ['CATALOG_DELETE'], $auth);
$router->get('/api/sunass-classes/lookup', 'SunassClassController@ajaxLookup', ['ASSET_VIEW'], $auth);

// Causales de Baja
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
