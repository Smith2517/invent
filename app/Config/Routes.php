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
$router->get('/logout', 'AuthController@logout', [], $auth);
$router->get('/forbidden', 'AuthController@forbidden');

// -----------------------------------------------------
// Dashboard Principal
// -----------------------------------------------------
$router->get('/', 'DashboardController@index', ['DASHBOARD_VIEW'], $auth);

// -----------------------------------------------------
// Reportes Analíticos Detallados
// -----------------------------------------------------
$router->get('/reports', 'ReportController@index', ['REPORT_VIEW'], $auth);
$router->post('/api/reports/buscar', 'ReportController@ajaxSearch', ['REPORT_VIEW'], $auth);

// -----------------------------------------------------
// Rutas de Bienes Patrimoniales (Cambiado de /assets a /bienes para evitar conflicto de carpeta física)
// -----------------------------------------------------
$router->get('/bienes', 'AssetController@index', ['ASSET_VIEW'], $auth);
$router->post('/bienes/eliminar/{id}', 'AssetController@delete', ['ASSET_DELETE'], $auth);
$router->get('/bienes/ficha/{id}', 'AssetController@print', ['ASSET_PRINT'], $auth);
$router->get('/bienes/etiqueta/{id}', 'AssetController@label', ['ASSET_PRINT'], $auth);
$router->get('/bienes/exportar', 'AssetController@export', ['ASSET_EXPORT'], $auth);

// -----------------------------------------------------
// Rutas de Toma de Inventario Físico Anual (Escáner y Campañas)
// -----------------------------------------------------
$router->get('/inventario', 'InventoryController@index', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/campana/crear', 'InventoryController@ajaxCreateCampaign', ['INVENTORY_CREATE'], $auth);
$router->post('/api/inventario/campana/seleccionar/{id}', 'InventoryController@ajaxSetCampaign', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/buscar-bien', 'InventoryController@ajaxScanSearch', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/buscar-catalogo', 'InventoryController@ajaxSearchCatalog', ['INVENTORY_VIEW'], $auth);
$router->post('/api/inventario/verificar', 'InventoryController@ajaxVerify', ['INVENTORY_EDIT'], $auth);
$router->post('/api/inventario/revertir', 'InventoryController@ajaxRevert', ['INVENTORY_EDIT'], $auth);
$router->post('/api/inventario/datatable', 'InventoryController@ajaxDatatable', ['INVENTORY_VIEW'], $auth);
$router->get('/api/inventario/datatable', 'InventoryController@ajaxDatatable', ['INVENTORY_VIEW'], $auth);

// Endpoints AJAX para CRUD en Modales
$router->get('/api/bienes/detalle/{id}', 'AssetController@ajaxDetail', ['ASSET_VIEW'], $auth);
$router->post('/api/bienes/guardar', 'AssetController@ajaxSave', ['ASSET_CREATE'], $auth);
$router->post('/api/bienes/actualizar/{id}', 'AssetController@ajaxUpdate', ['ASSET_EDIT'], $auth);
$router->post('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);
$router->get('/api/bienes/datatable', 'AssetController@ajaxDatatable', ['ASSET_VIEW'], $auth);

// APIs AJAX Auxiliares para Bienes
$router->get('/api/subgroups/by-group/{group_id}', 'SubgroupController@byGroup', ['ASSET_VIEW'], $auth);
$router->get('/api/bienes/buscar-por-codigo', 'AssetController@ajaxGetIdByCode', ['ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Rutas de Gestión de Parámetros de Bienes (Grupos y Subgrupos)
// -----------------------------------------------------
// Rutas de Grupos
$router->get('/groups', 'GroupController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/groups/detalle/{id}', 'GroupController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/groups/guardar', 'GroupController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/groups/actualizar/{id}', 'GroupController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/groups/eliminar/{id}', 'GroupController@ajaxDelete', ['ROLE_EDIT'], $auth);

// Rutas de Subgrupos
$router->get('/api/subgroups/detalle/{id}', 'SubgroupController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/subgroups/guardar', 'SubgroupController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/subgroups/actualizar/{id}', 'SubgroupController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/subgroups/eliminar/{id}', 'SubgroupController@ajaxDelete', ['ROLE_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Responsables de Custodio
// -----------------------------------------------------
$router->get('/responsibles', 'ResponsibleController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/responsibles/detalle/{id}', 'ResponsibleController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/responsibles/guardar', 'ResponsibleController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/responsibles/actualizar/{id}', 'ResponsibleController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/responsibles/eliminar/{id}', 'ResponsibleController@ajaxDelete', ['ROLE_EDIT'], $auth);
$router->get('/api/responsibles/lookup', 'ResponsibleController@ajaxLookup', ['ASSET_VIEW'], $auth);

// -----------------------------------------------------
// Rutas de Oficinas / Áreas
// -----------------------------------------------------
$router->get('/offices', 'OfficeController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/offices/detalle/{id}', 'OfficeController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/offices/guardar', 'OfficeController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/offices/actualizar/{id}', 'OfficeController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/offices/eliminar/{id}', 'OfficeController@ajaxDelete', ['ROLE_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Fuentes de Financiamiento
// -----------------------------------------------------
$router->get('/funding-sources', 'FundingSourceController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/funding-sources/detalle/{id}', 'FundingSourceController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/funding-sources/guardar', 'FundingSourceController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/funding-sources/actualizar/{id}', 'FundingSourceController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/funding-sources/eliminar/{id}', 'FundingSourceController@ajaxDelete', ['ROLE_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Locales / Localidades
// -----------------------------------------------------
$router->get('/locations', 'LocationController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/locations/detalle/{id}', 'LocationController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/locations/guardar', 'LocationController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/locations/actualizar/{id}', 'LocationController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/locations/eliminar/{id}', 'LocationController@ajaxDelete', ['ROLE_EDIT'], $auth);

// -----------------------------------------------------
// Rutas de Catálogos Contables y Regulatorios
// -----------------------------------------------------
// Centros de Costo
$router->get('/cost-centers', 'CostCenterController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/cost-centers/detalle/{id}', 'CostCenterController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/cost-centers/guardar', 'CostCenterController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/cost-centers/actualizar/{id}', 'CostCenterController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/cost-centers/eliminar/{id}', 'CostCenterController@ajaxDelete', ['ROLE_DELETE'], $auth);
$router->get('/api/cost-centers/lookup', 'CostCenterController@ajaxLookup', ['ASSET_VIEW'], $auth);

// Cuentas Contables del Activo
$router->get('/asset-accounts', 'AssetAccountController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/asset-accounts/detalle/{id}', 'AssetAccountController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/asset-accounts/guardar', 'AssetAccountController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/asset-accounts/actualizar/{id}', 'AssetAccountController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/asset-accounts/eliminar/{id}', 'AssetAccountController@ajaxDelete', ['ROLE_DELETE'], $auth);
$router->get('/api/asset-accounts/lookup', 'AssetAccountController@ajaxLookup', ['ASSET_VIEW'], $auth);
$router->post('/api/asset-accounts/datatable', 'AssetAccountController@ajaxDatatable', ['ROLE_VIEW'], $auth);
$router->get('/api/asset-accounts/datatable', 'AssetAccountController@ajaxDatatable', ['ROLE_VIEW'], $auth);
$router->post('/api/asset-accounts/lookup-datatable', 'AssetAccountController@ajaxLookupDatatable', ['ASSET_VIEW'], $auth);
$router->get('/api/asset-accounts/lookup-datatable', 'AssetAccountController@ajaxLookupDatatable', ['ASSET_VIEW'], $auth);

// Clases SUNASS
$router->get('/sunass-classes', 'SunassClassController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/sunass-classes/detalle/{id}', 'SunassClassController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/sunass-classes/guardar', 'SunassClassController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/sunass-classes/actualizar/{id}', 'SunassClassController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/sunass-classes/eliminar/{id}', 'SunassClassController@ajaxDelete', ['ROLE_DELETE'], $auth);
$router->get('/api/sunass-classes/lookup', 'SunassClassController@ajaxLookup', ['ASSET_VIEW'], $auth);

// Causales de Baja
$router->get('/discharge-reasons', 'DischargeReasonController@index', ['ROLE_VIEW'], $auth);
$router->get('/api/discharge-reasons/detalle/{id}', 'DischargeReasonController@ajaxDetail', ['ROLE_VIEW'], $auth);
$router->post('/api/discharge-reasons/guardar', 'DischargeReasonController@ajaxSave', ['ROLE_EDIT'], $auth);
$router->post('/api/discharge-reasons/actualizar/{id}', 'DischargeReasonController@ajaxUpdate', ['ROLE_EDIT'], $auth);
$router->post('/api/discharge-reasons/eliminar/{id}', 'DischargeReasonController@ajaxDelete', ['ROLE_DELETE'], $auth);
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
