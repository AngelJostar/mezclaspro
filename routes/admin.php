<?php

use App\Http\Controllers\Admin\HospitalController;
use App\Http\Controllers\Admin\LabelReprintController;
use App\Http\Controllers\Admin\InputController;
use App\Http\Controllers\Admin\CatalogoListasController;
use App\Http\Controllers\Admin\CatalogProductController;
use App\Http\Controllers\Admin\MaintenanceQualificationController;
use App\Http\Controllers\Admin\Nutricionales\MedicineController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\Nutricionales\SolicitudController;
use App\Http\Controllers\Admin\UnifiedSolicitudController;
use App\Http\Controllers\Admin\RequestQuotationController;
use App\Http\Controllers\Admin\SolicitudValidationController;
use App\Http\Controllers\Admin\MixtureAdjustmentController;
use App\Http\Controllers\Admin\MixtureMessageController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Admin\TrainingPersonnelController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\DistributionController;
use App\Http\Controllers\Admin\DistributionDeliveryController;
use App\Http\Controllers\Admin\DistributionRouteController;
use App\Http\Controllers\Admin\ProductionSupplyRequestController;
use App\Http\Controllers\Admin\ConsumableInventoryController;
use App\Http\Controllers\Admin\ConsumableCatalogController;
use App\Http\Controllers\Admin\SuperAdministratorController;
use App\Http\Controllers\Admin\ValidationRuleController;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Route; //Importamos para generar nuestras rutas.
use App\Exports\SolicitudesExport;
use App\Http\Controllers\Admin\InstitucionController;
use App\Http\Controllers\Admin\InstitucionBillingController;
use App\Http\Controllers\Admin\InstitutionReportTemplateController;
use App\Http\Controllers\Admin\Nutricionales\NutriMedicineListController;
use App\Http\Controllers\Admin\Nutricionales\NutritionStockController;
use App\Http\Controllers\Admin\Oncologicos\DiluentController;
use App\Http\Controllers\Admin\Oncologicos\DiluentPresentationController;
use App\Http\Controllers\Admin\Oncologicos\InfusorController;
use App\Http\Controllers\Admin\Oncologicos\InventoryController;
use App\Http\Controllers\Admin\Oncologicos\LaboratoryController;
use App\Http\Controllers\Admin\Oncologicos\LaboratoryPurchaseOrderController;
use App\Http\Controllers\Admin\Oncologicos\MedicineCatalogController;
use App\Http\Controllers\Admin\Oncologicos\MedicineController as OncologicosMedicineController;
use App\Http\Controllers\Admin\Oncologicos\MedicinePresentationController;
use App\Http\Controllers\Admin\Oncologicos\MezclaController;
use App\Http\Controllers\Admin\Oncologicos\SolicitudController as OncologicosSolicitudController;
use Maatwebsite\Excel\Facades\Excel;

//Debemos avisarle a laravel que hemos creado un nuevo archivo de rutas en providers
Route::get('/dashboard', function () {
    if (auth()->user()?->hasAnyRole(['Cliente', 'Institucion'])) {
        return redirect()->route('admin.solicitudes.index');
    }

    //     session()->flash('swal', [
    //         'icon'=>"error",
    //         'title'=>"Oops...",
    //         'text'=>"Something went wrong :(!",
    //         'footer'=>'<a href="#">Why do I have this issue?</a>'
    // ]);
    return view('admin.dashboard');
})->name('dashboard');

Route::get('solicitudes', [UnifiedSolicitudController::class, 'index'])
    ->name('solicitudes.index');

Route::get('ventas/hospitales', [\App\Http\Controllers\Admin\SalesHospitalAssignmentController::class, 'index'])
    ->middleware('role_or_permission:Super Admin|menu.instituciones.hospitals')->name('sales.hospitals.index');
Route::put('ventas/hospitales/{hospital}', [\App\Http\Controllers\Admin\SalesHospitalAssignmentController::class, 'update'])
    ->middleware('role_or_permission:Super Admin|menu.instituciones.hospitals')->name('sales.hospitals.update');
Route::post('instituciones/{institucion}/cuenta', [\App\Http\Controllers\Admin\InstitutionAccountController::class, 'store'])
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.list', 'can:usuarios'])->name('instituciones.account.store');
Route::patch('instituciones/{institucion}/cuenta/{field}', [\App\Http\Controllers\Admin\InstitutionAccountController::class, 'update'])
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.list', 'can:usuarios'])->name('instituciones.account.update');
Route::middleware(\App\Http\Middleware\EnsureQuotationServiceEnabled::class)->group(function () {
Route::get('solicitudes/cotizacion', [RequestQuotationController::class, 'index'])
    ->name('solicitudes.cotizacion.index');
Route::get('solicitudes/cotizacion/opciones', [RequestQuotationController::class, 'options'])->name('solicitudes.cotizacion.options');
Route::get('solicitudes/cotizacion/solicitudes-clientes', [\App\Http\Controllers\Admin\HospitalQuotationRequestController::class, 'index'])->name('solicitudes.cotizacion.hospital-requests.index');
Route::get('solicitudes/cotizacion/solicitudes-clientes/klini-en-vivo', [\App\Http\Controllers\Admin\HospitalQuotationRequestController::class, 'liveKlini'])->middleware('throttle:60,1')->name('solicitudes.cotizacion.hospital-requests.live-klini');
Route::get('solicitudes/cotizacion/solicitudes-clientes/{hospitalRequest}/adjunto', [\App\Http\Controllers\Admin\HospitalQuotationRequestController::class, 'attachment'])->name('solicitudes.cotizacion.hospital-requests.attachment');
Route::patch('solicitudes/cotizacion/solicitudes-clientes/{hospitalRequest}/importe-klini', [\App\Http\Controllers\Admin\HospitalQuotationRequestController::class, 'priceKlini'])->middleware('throttle:30,1')->name('solicitudes.cotizacion.hospital-requests.klini-price');
Route::get('solicitudes/cotizacion/exportar', [RequestQuotationController::class, 'export'])->name('solicitudes.cotizacion.export');
Route::post('solicitudes/cotizacion', [RequestQuotationController::class, 'store'])->name('solicitudes.cotizacion.store');
Route::post('solicitudes/cotizacion/revisar', [RequestQuotationController::class, 'preview'])->name('solicitudes.cotizacion.preview');
Route::get('solicitudes/cotizacion/{quotation}', [RequestQuotationController::class, 'show'])->whereNumber('quotation')->name('solicitudes.cotizacion.show');
Route::put('solicitudes/cotizacion/{quotation}', [RequestQuotationController::class, 'update'])->whereNumber('quotation')->name('solicitudes.cotizacion.update');
Route::get('solicitudes/cotizacion/{quotation}/adjunto', [RequestQuotationController::class, 'attachment'])->whereNumber('quotation')->name('solicitudes.cotizacion.attachment');
Route::get('solicitudes/cotizacion/{quotation}/solicitud', [\App\Http\Controllers\Admin\RequestQuotationDocumentController::class, 'index'])
    ->whereNumber('quotation')->name('solicitudes.cotizacion.documents.index');
Route::post('solicitudes/cotizacion/{quotation}/solicitud', [\App\Http\Controllers\Admin\RequestQuotationDocumentController::class, 'store'])
    ->middleware('throttle:30,1')->whereNumber('quotation')->name('solicitudes.cotizacion.documents.store');
Route::get('solicitudes/cotizacion/{quotation}/solicitud/{document}', [\App\Http\Controllers\Admin\RequestQuotationDocumentController::class, 'download'])
    ->whereNumber('quotation')->whereNumber('document')->name('solicitudes.cotizacion.documents.download');
Route::get('solicitudes/cotizacion/{quotation}/pdf', [RequestQuotationController::class, 'pdf'])->whereNumber('quotation')->name('solicitudes.cotizacion.pdf');
Route::post('solicitudes/cotizacion/{quotation}/correo', [RequestQuotationController::class, 'email'])
    ->middleware('throttle:10,1')->whereNumber('quotation')->name('solicitudes.cotizacion.email');
Route::post('solicitudes/cotizacion/{quotation}/autorizar', [RequestQuotationController::class, 'authorizeQuotation'])
    ->whereNumber('quotation')->name('solicitudes.cotizacion.authorize');
Route::get('solicitudes/cotizacion/{quotation}/preparacion', [\App\Http\Controllers\Admin\QuotationPreparationController::class, 'create'])
    ->whereNumber('quotation')->name('solicitudes.cotizacion.preparation');
Route::post('solicitudes/cotizacion/{quotation}/preparacion', [\App\Http\Controllers\Admin\QuotationPreparationController::class, 'store'])
    ->whereNumber('quotation')->name('solicitudes.cotizacion.prepare');
});

Route::get('herramientas', [\App\Http\Controllers\Admin\ClientToolsController::class, 'index'])
    ->middleware('role:Cliente|Institucion')
    ->name('herramientas.index');

Route::get('herramientas/conciliaciones/{submission}/detalle', [\App\Http\Controllers\Admin\ClientToolsController::class, 'detail'])
    ->middleware('role:Cliente|Institucion')->name('herramientas.conciliaciones.detail');
Route::post('herramientas/conciliaciones/{submission}/aceptar', [\App\Http\Controllers\Admin\ClientToolsController::class, 'accept'])
    ->middleware('role:Cliente|Institucion')->name('herramientas.conciliaciones.accept');
Route::get('herramientas/conciliaciones/{submission}/descargar', [\App\Http\Controllers\Admin\ClientToolsController::class, 'download'])
    ->middleware('role:Cliente|Institucion')->name('herramientas.conciliaciones.download');
Route::get('herramientas/conciliaciones/{submission}/solicitar-cambios', [\App\Http\Controllers\Admin\ClientToolsController::class, 'changeRequest'])
    ->middleware('role:Cliente|Institucion')->name('herramientas.conciliaciones.change-request');
Route::post('herramientas/conciliaciones/{submission}/solicitar-cambios', [\App\Http\Controllers\Admin\ClientToolsController::class, 'requestChanges'])
    ->middleware('role:Cliente|Institucion')->name('herramientas.conciliaciones.request-changes');

Route::get('herramientas/conciliacion/exportar', [\App\Http\Controllers\Admin\HospitalToolsController::class, 'exportConciliation'])
    ->middleware('role:Cliente|Institucion')->name('hospital.conciliacion.exportar');
Route::get('herramientas/conciliacion/resumen', [\App\Http\Controllers\Admin\HospitalToolsController::class, 'previewConciliation'])
    ->middleware('role:Cliente|Institucion')->name('hospital.conciliacion.resumen');
Route::post('herramientas/conciliacion/enviar', [\App\Http\Controllers\Admin\HospitalToolsController::class, 'sendConciliation'])
    ->middleware(['role:Cliente|Institucion', 'throttle:10,1'])->name('hospital.conciliacion.enviar');

Route::get('solicitudes/ajustes/{adjustment}', [MixtureAdjustmentController::class, 'show'])->name('solicitudes.ajustes.show');
Route::get('solicitudes/mensajes/estado', [MixtureMessageController::class, 'summary'])->name('solicitudes.mensajes.summary');
Route::post('solicitudes/validacion-clinica/{kind}', [\App\Http\Controllers\Admin\ClinicalReviewController::class, 'validateRequest'])
    ->where('kind', 'nutricionales|oncologicos|antibioticos')->middleware('throttle:10,1')->name('solicitudes.clinical.validate');
Route::post('solicitudes/validacion-reglas/{kind}', [\App\Http\Controllers\Admin\ClinicalReviewController::class, 'validateRules'])
    ->where('kind', 'nutricionales')->middleware('throttle:120,1')->name('solicitudes.rules.validate');
Route::prefix('solicitudes/mensajes/{kind}/{target}')
    ->where(['kind' => 'nutricionales|oncologicos|antibioticos', 'target' => '[0-9]+'])
    ->group(function () {
        Route::get('/', [MixtureMessageController::class, 'show'])->name('solicitudes.mensajes.show');
        Route::post('/', [MixtureMessageController::class, 'store'])->middleware('throttle:30,1')->name('solicitudes.mensajes.store');
        Route::post('/leidos', [MixtureMessageController::class, 'read'])->name('solicitudes.mensajes.read');
        Route::post('/soporte-clinico', [\App\Http\Controllers\Admin\ClinicalReviewController::class, 'conversation'])
            ->middleware('throttle:10,1')->name('solicitudes.mensajes.clinical');
    });
Route::post('solicitudes/ajustes/{adjustment}/autorizar', [MixtureAdjustmentController::class, 'hospitalAuthorize'])->name('solicitudes.ajustes.authorize');
Route::post('solicitudes/ajustes/{adjustment}/aprobar', [MixtureAdjustmentController::class, 'approve'])->name('solicitudes.ajustes.approve');
Route::post('solicitudes/ajustes/{adjustment}/cancelar', [MixtureAdjustmentController::class, 'cancel'])->name('solicitudes.ajustes.cancel');
Route::post('solicitudes/ajustes/{adjustment}/no-autorizar', [MixtureAdjustmentController::class, 'decline'])->name('solicitudes.ajustes.decline');
Route::post('solicitudes/ajustes/{adjustment}/rechazar', [MixtureAdjustmentController::class, 'reject'])->name('solicitudes.ajustes.reject');

Route::get('solicitudes/exportar', [UnifiedSolicitudController::class, 'exportarExcel'])
    ->name('solicitudes.exportar');

Route::get('solicitudes/validaciones', [SolicitudValidationController::class, 'index'])
    ->name('solicitudes.validaciones.index');

Route::get('solicitudes/validaciones/exportar', [SolicitudValidationController::class, 'exportarExcel'])
    ->name('solicitudes.validaciones.exportar');


Route::get('nutricionales/solicitudes/exportar', [SolicitudController::class, 'exportarExcel'])
    ->name('nutricionales.solicitudes.exportar')
    ->middleware(['can:nutricionales_solicitudes_index']);


Route::patch('/users/{user}/username', [UserController::class, 'updateUsername'])
    ->name('users.username.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/{user}/password', [UserController::class, 'updatePassword'])
    ->name('users.password.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/{user}/training-username', [UserController::class, 'updateTrainingUsername'])
    ->name('users.training-username.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/{user}/training-password', [UserController::class, 'updateTrainingPassword'])
    ->name('users.training-password.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/{user}/role-access', [UserController::class, 'updateRoleAccess'])
    ->name('users.role-access.update')
    ->middleware(['role:Super Admin']);

Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])
    ->name('users.status.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/hospitals/{hospital}/status', [UserController::class, 'updateHospitalStatus'])
    ->name('users.hospitals.status.update')
    ->middleware(['can:usuarios']);

Route::patch('/users/institutions/{institucion}/status', [UserController::class, 'updateInstitutionStatus'])
    ->name('users.institutions.status.update')
    ->middleware(['can:usuarios']);

Route::resource('/users', UserController::class)
    ->except(['show'])
    ->middleware(['can:usuarios']);

Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])
    ->name('users.deactivate')
    ->middleware(['can:usuarios']);

Route::prefix('distribucion')
    ->name('distribution.')
    ->middleware(['can:menu.distribucion'])
    ->group(function () {
        Route::get('/catalogo-rutas', [DistributionRouteController::class, 'index'])->name('routes.index');
        Route::get('/catalogo-rutas/crear', [DistributionRouteController::class, 'create'])->name('routes.create');
        Route::post('/catalogo-rutas', [DistributionRouteController::class, 'store'])->name('routes.store');
        Route::get('/catalogo-rutas/{distributionRoute}/editar', [DistributionRouteController::class, 'edit'])->name('routes.edit');
        Route::get('/catalogo-rutas/{distributionRoute}/hospitales', [\App\Http\Controllers\Admin\DistributionRouteHospitalController::class, 'edit'])->name('routes.hospitals.edit');
        Route::patch('/catalogo-rutas/{distributionRoute}/hospitales', [\App\Http\Controllers\Admin\DistributionRouteHospitalController::class, 'update'])->name('routes.hospitals.update');
        Route::get('/catalogo-rutas/{distributionRoute}/monitoreo', [DistributionRouteController::class, 'monitor'])->name('routes.monitor');
        Route::get('/catalogo-rutas/{distributionRoute}/ubicacion', [DistributionRouteController::class, 'liveLocation'])->name('routes.live-location');
        Route::patch('/catalogo-rutas/{distributionRoute}', [DistributionRouteController::class, 'update'])->name('routes.update');
        Route::delete('/catalogo-rutas/{distributionRoute}', [DistributionRouteController::class, 'destroy'])
            ->name('routes.destroy')
            ->middleware(['role:Super Admin']);
        Route::get('/catalogo-rutas/{distributionRoute}/qr', [DistributionRouteController::class, 'qr'])->name('routes.qr');
        Route::get('/catalogo-mensajeros', [DistributionRouteController::class, 'messengers'])->name('messengers.index');
        Route::get('/programacion-entregas', [DistributionDeliveryController::class, 'index'])->name('deliveries.index');
        Route::post('/programacion-entregas', [DistributionDeliveryController::class, 'store'])->name('deliveries.store');
        Route::patch('/programacion-entregas/mandar-a-ruta', [DistributionDeliveryController::class, 'send'])->name('deliveries.send');
        Route::redirect('/rutas', '/admin/distribucion/catalogo-rutas')->name('routes.legacy');
    });

Route::prefix('centro-de-agentes')->name('agents.')->group(function () {
    Route::get('/informes-nutricionales/{run}/pdf', \App\Http\Controllers\Admin\AgentNutritionReportController::class)->whereNumber('run')->name('nutrition-report');
    Route::get('/', [\App\Http\Controllers\Admin\AgentPortalController::class, 'index'])->name('index');
    Route::get('/manuales/{source}/archivo', [\App\Http\Controllers\Admin\AgentPortalController::class, 'manual'])->whereNumber('source')->name('manual');
    Route::get('/{agent}', [\App\Http\Controllers\Admin\AgentPortalController::class, 'index'])->whereNumber('agent')->name('show');
    Route::put('/{agent}', [\App\Http\Controllers\Admin\AgentPortalController::class, 'update'])->whereNumber('agent')->name('update');
    Route::post('/{agent}/ejecutar', [\App\Http\Controllers\Admin\AgentPortalController::class, 'run'])->whereNumber('agent')->middleware('throttle:10,1')->name('run');
});

Route::prefix('superadministrador')
    ->name('superadministrator.')
    ->middleware(['role:Super Admin'])
    ->group(function () {
        Route::get('/', [SuperAdministratorController::class, 'index'])->name('index');
        Route::get('/vinculos-klini-npt', [\App\Http\Controllers\Admin\KliniNptLinkInboxController::class, 'index'])->name('klini-npt-links.index');
        Route::post('/vinculos-klini-npt/{link}', [\App\Http\Controllers\Admin\KliniNptLinkInboxController::class, 'decide'])->whereUuid('link')->name('klini-npt-links.decide');
        Route::patch('/administradores/{administrator}/destituir', [SuperAdministratorController::class, 'dismiss'])
            ->name('administrators.dismiss');
        Route::patch('/personal/{personnel}/nombrar', [SuperAdministratorController::class, 'appoint'])
            ->name('personnel.appoint');
        Route::patch('/solicitudes-merma/{wasteRequest}/autorizar', [SuperAdministratorController::class, 'approveWasteRequest'])
            ->name('waste-requests.approve');
        Route::patch('/solicitudes-merma/{wasteRequest}/rechazar', [SuperAdministratorController::class, 'rejectWasteRequest'])
            ->name('waste-requests.reject');
        Route::patch('/motores-validacion/reglas/{validationRule}/aprobar', [ValidationRuleController::class, 'approve'])
            ->name('validation-rules.approve');
        Route::patch('/motores-validacion/reglas/{validationRule}/desactivar', [ValidationRuleController::class, 'deactivate'])
            ->name('validation-rules.deactivate');
        Route::resource('/motores-validacion/reglas', ValidationRuleController::class)
            ->except(['show'])
            ->parameters(['reglas' => 'validationRule'])
            ->names('validation-rules');
    });

Route::prefix('motores-validacion')
    ->name('validation-rules.')
    ->middleware(['validation-rules.view'])
    ->group(function () {
        Route::get('/reglas', [ValidationRuleController::class, 'index'])
            ->name('index');
        Route::get('/reglas/{validationRule}', [ValidationRuleController::class, 'show'])
            ->name('show');
        Route::get('/reglas/{validationRule}/editar', [ValidationRuleController::class, 'edit'])
            ->middleware('validation-rules.edit')
            ->name('edit');
        Route::put('/reglas/{validationRule}', [ValidationRuleController::class, 'update'])
            ->middleware('validation-rules.edit')
            ->name('update');
        Route::patch('/reglas/{validationRule}/desactivar', [ValidationRuleController::class, 'deactivate'])
            ->middleware('validation-rules.edit')
            ->name('deactivate');
        Route::patch('/reglas/{validationRule}/aprobar', [ValidationRuleController::class, 'approve'])
            ->middleware('validation-rules.approve')
            ->name('approve');
    });

Route::resource('/roles', RoleController::class)
    ->except('show')
    ->middleware(['can:roles']);

Route::get('/permissions', [\App\Http\Controllers\Admin\MenuAccessController::class, 'index'])->middleware('can:permisos')->name('permissions.index');
Route::put('/permissions/positions', [\App\Http\Controllers\Admin\MenuAccessController::class, 'saveRoles'])->middleware('can:permisos')->name('permissions.positions.save');
Route::get('/permissions/users/{user}', [\App\Http\Controllers\Admin\MenuAccessController::class, 'user'])->middleware('can:permisos')->name('permissions.user');
Route::put('/permissions/users/{user}', [\App\Http\Controllers\Admin\MenuAccessController::class, 'saveUser'])->middleware('can:permisos')->name('permissions.user.save');
Route::get('/capacitaciones/personal/access-preview', [\App\Http\Controllers\Admin\MenuAccessController::class, 'preview'])->name('capacitaciones.personal.access-preview');
Route::resource('/permissions', PermissionController::class)
    ->except(['show', 'index'])
    ->middleware(['can:permisos']);

Route::resource('/suppliers', SupplierController::class)
    ->except(['destroy'])
    ->middleware(['role_or_permission:Super Admin|menu.proveedores|oncologicos_laboratory_index']);
Route::middleware(['role_or_permission:Super Admin|menu.proveedores|oncologicos_laboratory_index'])->group(function () {
    Route::post('/suppliers/farmasoma/import', [SupplierController::class, 'importFromFarmasoma'])->name('suppliers.farmasoma.import');
    Route::post('/suppliers/{supplier}/farmasoma', [SupplierController::class, 'sendToFarmasoma'])->name('suppliers.farmasoma.send');
});

Route::prefix('/distribucion')
    ->name('distribution.')
    ->middleware(['role_or_permission:Super Admin|menu.distribucion|laboratorios'])
    ->group(function () {
        Route::get('/', [DistributionController::class, 'index'])->name('index');
        Route::get('/mensajeros', [DistributionController::class, 'couriers'])->name('couriers');
        Route::get('/nueva', [DistributionController::class, 'create'])->name('create');
        Route::post('/', [DistributionController::class, 'store'])->name('store');
        Route::get('/{distributionRoute}', [DistributionController::class, 'show'])->name('show');
        Route::get('/{distributionRoute}/editar', [DistributionController::class, 'edit'])->name('edit');
        Route::put('/{distributionRoute}', [DistributionController::class, 'update'])->name('update');
        Route::patch('/{distributionRoute}/estatus', [DistributionController::class, 'updateStatus'])->name('status.update');
        Route::get('/{distributionRoute}/qr', [DistributionController::class, 'qr'])->name('qr');
    });


Route::resource('/hospitals', HospitalController::class)
    ->only(['index', 'edit', 'update', 'destroy'])
    ->middleware(['can:hospitales']);

Route::patch('/hospitals/{hospital}/status', [HospitalController::class, 'toggleStatus'])
    ->name('hospitals.toggle-status')
    ->middleware(['can:hospitales']);

Route::patch('/hospitals/{hospital}/institution', [HospitalController::class, 'changeInstitution'])
    ->name('hospitals.change-institution')
    ->middleware(['can:hospitales']);

Route::resource('nutricionales/medicines', MedicineController::class)
    ->except(['show'])
    ->middleware(['can:medicamentos_nutricionales'])
    ->names('nutricionales.medicines');

Route::resource('nutricionales/inputs', InputController::class)
    ->except(['show'])
    ->middleware(['can:medicamentos_nutricionales'])
    ->names('nutricionales.inputs');

Route::post('nutricionales/inputs/reorder-form-layout', [InputController::class, 'reorderNutritionFields'])
    ->name('nutricionales.inputs.reorder-form-layout')
    ->middleware(['role:Super Admin']);

Route::prefix('catalogo-listas')
    ->name('catalogo-listas.')
    ->group(function () {
        Route::get('/', [CatalogoListasController::class, 'index'])->name('index');
        Route::get('{category}/productos/nuevo', [CatalogProductController::class, 'create'])->name('products.create');
        Route::post('{category}/productos', [CatalogProductController::class, 'store'])->name('products.store');
        Route::patch('{category}/productos/{presentation}/estado', [CatalogProductController::class, 'updateStatus'])
            ->whereNumber('presentation')->middleware('role:Super Admin')->name('products.status');
        Route::patch('{category}/productos/{presentation}/codigo-barras', [CatalogProductController::class, 'updateBarcode'])
            ->whereNumber('presentation')->middleware('role:Super Admin|Admin')->name('products.barcode');
        Route::get('{category}/catalogo', [CatalogoListasController::class, 'catalog'])->name('catalog');
        Route::get('{category}/catalogo/descargar', [CatalogoListasController::class, 'exportCatalog'])->name('catalog.export');
        Route::get('{category}/listas', [CatalogoListasController::class, 'lists'])->name('lists');
        Route::get('{category}/listas/nueva', [CatalogoListasController::class, 'createList'])->name('lists.create');
        Route::post('listas/unificadas', [CatalogoListasController::class, 'storeUnifiedList'])->name('lists.store-unified');
        Route::get('{category}/listas/respaldo/nueva', [CatalogoListasController::class, 'createBackupList'])->name('backup-lists.create');
        Route::get('{category}/listas/{list}/editar', [CatalogoListasController::class, 'editList'])->name('lists.edit');
        Route::get('{category}/listas/{list}/asignaciones', [\App\Http\Controllers\Admin\PriceListAssignmentController::class, 'edit'])
            ->whereNumber('list')->name('lists.assignments.edit');
        Route::patch('{category}/listas/{list}/asignaciones', [\App\Http\Controllers\Admin\PriceListAssignmentController::class, 'update'])
            ->whereNumber('list')->name('lists.assignments.update');
        Route::patch('{category}/listas/{list}/productos/{presentation}/estado', [CatalogoListasController::class, 'updateListProductStatus'])
            ->whereNumber(['list', 'presentation'])->name('lists.products.status');
        Route::post('{category}/listas/{list}/cargos', [CatalogoListasController::class, 'storeAdditionalCharge'])
            ->name('lists.additional-charges.store');
        Route::put('{category}/listas/{list}/cargos/{charge}', [CatalogoListasController::class, 'updateAdditionalCharge'])->name('lists.additional-charges.update');
        Route::delete('{category}/listas/{list}/cargos/{charge}', [CatalogoListasController::class, 'destroyAdditionalCharge'])->name('lists.additional-charges.destroy');
        Route::get('{category}/listas/{list}', [CatalogoListasController::class, 'showList'])->name('lists.show');
    });

Route::get('hospitals/{hospital}/reporte-mezclas-onco', [HospitalController::class, 'exportarMezclasOnco'])
    ->name('hospitals.exportarMezclasOnco')
    ->middleware(['can:hospitales']);

// Route::resource('solicitudes', SolicitudController::class)->parameter('solicitudes', 'solicitud')->except(['destroy'])
//     ->middleware(['can:solicitudes']);

// Ruta para mostrar todas las solicitudes
Route::get('nutricionales/solicitudes', [SolicitudController::class, 'index'])->name('nutricionales.solicitudes.index')
    ->middleware(['can:nutricionales_solicitudes_index']);
// Ruta para mostrar el formulario de creación de solicitud
Route::get('nutricionales/solicitudes/create', [SolicitudController::class, 'create'])->name('nutricionales.solicitudes.create')
    ->middleware(['can:nutricionales_solicitudes_create']);

Route::post('nutricionales/solicitudes/evidencia-validacion/pdf', \App\Http\Controllers\Admin\NutritionEvidencePdfController::class)
    ->name('nutricionales.solicitudes.evidencia-validacion')
    ->middleware('throttle:20,1');

// Ruta para almacenar una nueva solicitud
Route::post('nutricionales/solicitudes', [SolicitudController::class, 'store'])->name('nutricionales.solicitudes.store')
    ->middleware(['can:nutricionales_solicitudes_store']);

// Ruta para mostrar una solicitud específica
Route::get('nutricionales/solicitudes/{solicitud}', [SolicitudController::class, 'show'])->name('nutricionales.solicitudes.show')
    ->middleware(['can:nutricionales_solicitudes_show']);

// Ruta para mostrar el formulario de edición de una solicitud
Route::get('nutricionales/solicitudes/{solicitud}/edit', [SolicitudController::class, 'edit'])->name('nutricionales.solicitudes.edit')
    ->middleware(['can:nutricionales_solicitudes_edit']);

// Ruta para actualizar una solicitud específica
Route::put('nutricionales/solicitudes/{solicitud}', [SolicitudController::class, 'update'])->name('nutricionales.solicitudes.update')
    ->middleware(['can:nutricionales_solicitudes_update']);

// // Ruta para eliminar una solicitud específica
// Route::delete('nutricionales/solicitudes/{solicitud}', [SolicitudController::class, 'destroy'])->name('nutricionales.solicitudes.destroy')
// ->middleware(['can:solicitudes_destroy']);


// También puedes excluir la ruta de eliminación
// Route::resource('solicitudes', SolicitudController::class)->parameter('solicitudes', 'solicitud')->except(['destroy']);

Route::get('nutricionales/solicitudes/solicitud/{solicitud}', [SolicitudController::class, 'solicitud'])->name('nutricionales.solicitudes.solicitud')
    ->middleware(['can:nutricionales_solicitudes_index']);



Route::get('nutricionales/solicitudes/orden-de-preparacion/{solicitud}', [SolicitudController::class, 'ordenPreparacion'])->name('nutricionales.solicitudes.ordenPreparacion')
    ->middleware(['can:nutricionales_solicitudes_index']);

Route::get('nutricionales/solicitudes/remision/{solicitud}', [SolicitudController::class, 'remision'])->name('nutricionales.solicitudes.remision')
    ->middleware(['can:nutricionales_solicitudes_index']);

Route::get('nutricionales/solicitudes/envio/{solicitud}', [SolicitudController::class, 'envio'])->name('nutricionales.solicitudes.envio')
    ->middleware(['can:nutricionales_solicitudes_index']);

Route::get('nutricionales/solicitudes/etiqueta/{solicitud}', [SolicitudController::class, 'etiqueta'])->name('nutricionales.solicitudes.etiqueta')
    ->middleware(['can:nutricionales_solicitudes_index']);
Route::post('nutricionales/solicitudes/etiqueta/{solicitud}/imprimir', [SolicitudController::class, 'imprimirEtiqueta'])->name('nutricionales.solicitudes.etiqueta.imprimir')
    ->middleware(['can:nutricionales_solicitudes_index']);

Route::prefix('etiquetas/{type}/{document}/reimpresiones')->name('labels.reprints.')
    ->where(['type' => 'nutrition_request|oncology_mixture', 'document' => '[0-9]+'])
    ->group(function () {
        Route::post('/', [LabelReprintController::class, 'store'])->name('store');
        Route::post('{reprint}/autorizar', [LabelReprintController::class, 'approve'])
            ->whereNumber('reprint')->middleware('throttle:10,1')->name('approve');
    });

Route::get('nutricionales/solicitudes/inspeccion/{solicitud}', [SolicitudController::class, 'inspeccion'])->name('nutricionales.solicitudes.inspeccion')
    ->middleware(['can:nutricionales_solicitudes_index']);

Route::resource('nutricionales/nutri-medicine-lists', NutriMedicineListController::class)
    ->names('nutricionales.nutri-medicine-lists');

Route::get('nutricionales/stocks/select-laboratory', [NutritionStockController::class, 'selectLaboratory'])
    ->name('nutricionales.stocks.selectLaboratory');

Route::get('nutricionales/stocks', [NutritionStockController::class, 'index'])
    ->name('nutricionales.stocks.index');

Route::get('nutricionales/stocks/exportar', [NutritionStockController::class, 'exportarExcel'])
    ->name('nutricionales.stocks.exportar');

Route::post('nutricionales/stocks/bulk-update', [NutritionStockController::class, 'bulkUpdate'])
    ->name('nutricionales.stocks.bulkUpdate');

Route::get('nutricionales/stocks/ingreso', [NutritionStockController::class, 'ingresoForm'])
    ->name('nutricionales.stocks.ingreso');

Route::post('nutricionales/stocks/ingreso', [NutritionStockController::class, 'registrarIngreso'])
    ->name('nutricionales.stocks.registrarIngreso');

Route::get('nutricionales/stocks/{stock}/edit', [NutritionStockController::class, 'edit'])
    ->name('nutricionales.stocks.edit');

Route::put('nutricionales/stocks/{stock}', [NutritionStockController::class, 'update'])
    ->name('nutricionales.stocks.update');

Route::post('nutricionales/stocks/{stock}/merge-duplicate', [NutritionStockController::class, 'mergeDuplicate'])
    ->name('nutricionales.stocks.mergeDuplicate');

Route::post('nutricionales/stocks/{stock}/deplete', [NutritionStockController::class, 'deplete'])
    ->name('nutricionales.stocks.deplete');


Route::get('nutricionales/stocks/{stock}/merma', [NutritionStockController::class, 'mermaForm'])
    ->name('nutricionales.stocks.merma');

Route::post('nutricionales/stocks/{stock}/merma', [NutritionStockController::class, 'registrarMerma'])
    ->name('nutricionales.stocks.registrarMerma');

Route::get('nutricionales/stocks/{stock}/movimientos', [NutritionStockController::class, 'movimientos'])
    ->name('nutricionales.stocks.movimientos');

Route::post('nutricionales/solicitudes/{solicitud}/preparar', [SolicitudController::class, 'preparar'])
    ->name('nutricionales.solicitudes.preparar');

Route::post('nutricionales/solicitudes/{solicitud}/revisar', [SolicitudController::class, 'revisar'])
    ->name('nutricionales.solicitudes.revisar');

Route::post('nutricionales/solicitudes/{solicitud}/entregar', [SolicitudController::class, 'entregar'])
    ->name('nutricionales.solicitudes.entregar');


Route::post(
    'nutricionales/stocks/save-active-presentations',
    [NutritionStockController::class, 'saveActivePresentations']
)->name('nutricionales.stocks.saveActivePresentations');


Route::post('nutricionales/solicitudes/{solicitud}/cancelar', [SolicitudController::class, 'cancelar'])
    ->name('nutricionales.solicitudes.cancelar');



// RUTAS PARA ONCOLOGICOS

Route::get('oncologicos/solicitudes/exportar', [OncologicosSolicitudController::class, 'exportarExcel'])
    ->name('oncologicos.solicitudes.exportar')
    ->middleware(['can:oncologicos_solicitudes_index']);

Route::get('oncologicos/solicitudes', [OncologicosSolicitudController::class, 'index'])->name('oncologicos.solicitudes.index')
    ->middleware(['can:oncologicos_solicitudes_index']);

Route::get('oncologicos/solicitudes/create', [OncologicosSolicitudController::class, 'create'])->name('oncologicos.solicitudes.create')
    ->middleware(['can:oncologicos_solicitudes_create']);

Route::post('oncologicos/solicitudes', [OncologicosSolicitudController::class, 'store'])->name('oncologicos.solicitudes.store')
    ->middleware(['can:oncologicos_solicitudes_store']);

Route::get('oncologicos/solicitudes/{id}', [OncologicosSolicitudController::class, 'show'])->name('oncologicos.solicitudes.show')
    ->middleware(['can:oncologicos_solicitudes_show']);

Route::get('oncologicos/solicitudes/{id}/edit', [OncologicosSolicitudController::class, 'edit'])->name('oncologicos.solicitudes.edit')
    ->middleware(['can:oncologicos_solicitudes_edit']);

Route::put('oncologicos/solicitudes/{id}', [OncologicosSolicitudController::class, 'update'])->name('oncologicos.solicitudes.update')
    ->middleware(['can:oncologicos_solicitudes_update']);

Route::post('/solicitudes/{solicitud}/cancelar', [OncologicosSolicitudController::class, 'cancelar'])->name('oncologicos.solicitudes.cancelar');

Route::get('antibioticos/solicitudes', [OncologicosSolicitudController::class, 'index'])
    ->defaults('request_type', 'antibioticos')
    ->name('antibioticos.solicitudes.index')
    ->middleware(['can:oncologicos_solicitudes_index']);

//RUTAS PARA MEZCLAS ONCOLOGICAS

Route::get('oncologicos/solicitudes/mezclas/{mezcla}', [MezclaController::class, 'index'])->name('oncologicos.mezclas.index')
    ->middleware(['can:oncologicos_mezclas_index']);
Route::get('oncologicos/mezclas/{mezcla}', [MezclaController::class, 'show'])->name('oncologicos.mezclas.show')
    ->middleware(['can:oncologicos_mezclas_show']);
Route::get('oncologicos/mezclas/{mezcla}/edit', [MezclaController::class, 'edit'])->name('oncologicos.mezclas.edit')
    ->middleware(['can:oncologicos_mezclas_edit']);
Route::put('oncologicos/mezclas/{mezcla}', [MezclaController::class, 'update'])->name('oncologicos.mezclas.update')
    ->middleware(['can:oncologicos_mezclas_update']);

// PDF para solicitud de mezcla oncologicas

Route::get('oncologicos/mezclas/orden-de-preparacion/{mezcla}', [MezclaController::class, 'ordenPreparacion'])->name('oncologicos.mezclas.ordenPreparacion')
    ->middleware(['can:oncologicos_mezclas_index']);

Route::get('oncologicos/mezclas/inspeccion/{mezcla}', [MezclaController::class, 'inspeccion'])->name('oncologicos.mezclas.inspeccion')
    ->middleware(['can:oncologicos_mezclas_index']);

Route::get('oncologicos/mezclas/etiqueta/{mezcla}', [MezclaController::class, 'etiqueta'])->name('oncologicos.mezclas.etiqueta')
    ->middleware(['can:oncologicos_mezclas_index']);
Route::post('oncologicos/mezclas/etiqueta/{mezcla}/imprimir', [MezclaController::class, 'imprimirEtiqueta'])->name('oncologicos.mezclas.etiqueta.imprimir')
    ->middleware(['can:oncologicos_mezclas_index']);

Route::get('oncologicos/mezclas/solicitud-completa/{solicitud}', [OncologicosSolicitudController::class, 'solicitud'])->name('oncologicos.mezclas.solicitudCompleta')
    ->middleware(['can:oncologicos_mezclas_index']);

Route::get('oncologicos/mezclas/envio/{solicitud}', [OncologicosSolicitudController::class, 'envio'])->name('oncologicos.mezclas.envio')
    ->middleware(['can:oncologicos_mezclas_index']);

Route::get('oncologicos/mezclas/remision/{solicitud}', [OncologicosSolicitudController::class, 'remision'])->name('oncologicos.mezclas.remision')
    ->middleware(['can:oncologicos_mezclas_index']);


//DILUENTS
// Listado
Route::get('oncologicos/diluents', [DiluentController::class, 'index'])
    ->name('oncologicos.diluents.index')
    ->middleware(['can:oncologicos_diluents_index']);

// Crear
Route::get('oncologicos/diluents/crear', [DiluentController::class, 'create'])
    ->name('oncologicos.diluents.create')
    ->middleware(['can:oncologicos_diluents_create']);

Route::post('oncologicos/diluents', [DiluentController::class, 'store'])
    ->name('oncologicos.diluents.store')
    ->middleware(['can:oncologicos_diluents_store']);
// Editar
Route::get('oncologicos/diluents/{diluent}/editar', [DiluentController::class, 'edit'])
    ->name('oncologicos.diluents.edit')
    ->middleware(['can:oncologicos_diluents_edit']);

Route::put('oncologicos/diluents/{diluent}', [DiluentController::class, 'update'])
    ->name('oncologicos.diluents.update')
    ->middleware(['can:oncologicos_diluents_update']);

// Eliminar
Route::delete('oncologicos/diluents/{diluent}', [DiluentController::class, 'destroy'])
    ->name('oncologicos.diluents.destroy')
    ->middleware(['can:oncologicos_diluents_destroy']);

//END DILUENTS

Route::post('oncologicos/diluents/{diluent}/catalogo-presentaciones', [DiluentController::class, 'storeCatalogPresentation'])
    ->name('oncologicos.diluents.catalog-presentations.store')
    ->middleware(['can:oncologicos_diluents_store']);

//SUBCRUD DE DILUYENTES
// LISTAR presentaciones de un diluyente
Route::get('oncologicos/diluents/{diluent}/presentaciones', [DiluentPresentationController::class, 'index'])
    ->name('oncologicos.diluent_presentations.index')
    ->middleware(['can:oncologicos_diluents_index']);

// CREAR
Route::get('oncologicos/diluents/{diluent}/presentaciones/crear', [DiluentPresentationController::class, 'create'])
    ->name('oncologicos.diluent_presentations.create')
    ->middleware(['can:oncologicos_diluents_create']);

Route::post('oncologicos/diluents/{diluent}/presentaciones', [DiluentPresentationController::class, 'store'])
    ->name('oncologicos.diluent_presentations.store')
    ->middleware(['can:oncologicos_diluents_store']);

// EDITAR
Route::get('oncologicos/diluents/{diluent}/presentaciones/{presentation}/editar', [DiluentPresentationController::class, 'edit'])
    ->name('oncologicos.diluent_presentations.edit')
    ->middleware(['can:oncologicos_diluents_edit']);

Route::put('oncologicos/diluents/{diluent}/presentaciones/{presentation}', [DiluentPresentationController::class, 'update'])
    ->name('oncologicos.diluent_presentations.update')
    ->middleware(['can:oncologicos_diluents_update']);

// ELIMINAR
Route::delete('oncologicos/diluents/{diluent}/presentaciones/{presentation}', [DiluentPresentationController::class, 'destroy'])
    ->name('oncologicos.diluent_presentations.destroy')
    ->middleware(['can:oncologicos_diluents_destroy']);

//END SUBCRUDDILUYENTES

Route::resource('oncologicos/medicines/catalog', MedicineCatalogController::class)
    ->middleware(['can:medicamentos_oncologicos'])
    ->names('oncologicos.medicines.catalog');


Route::resource('oncologicos/medicines', OncologicosMedicineController::class)
    ->except(['show'])
    ->middleware(['can:medicamentos_oncologicos'])
    ->names('oncologicos.medicines');

Route::get('oncologicos/medicines/{medicineList}/exportar', [OncologicosMedicineController::class, 'exportarExcel'])
    ->name('oncologicos.medicines.exportar')
    ->middleware(['can:medicamentos_oncologicos']);


// RUTAS PARA ONCOLÓGICOS / INFUSORES
Route::prefix('oncologicos')->name('oncologicos.')->group(function () {
    Route::resource('infusores', InfusorController::class)
        ->except(['show'])
        ->parameters(['infusores' => 'infusor']) // <-- fuerza {infusor}
        ->names('infusores'); // genera index, create, store, show, edit, update, destroy
});

//RUTAS PARA PRESENTACIONES

Route::patch(
    'oncologicos/medicines/catalog/{catalog}/presentations/{presentation}/habilitar',
    [MedicinePresentationController::class, 'restore']
)
    ->name('oncologicos.medicines.catalog.presentations.restore')
    ->middleware(['can:medicamentos_oncologicos']);

Route::resource('oncologicos/medicines/catalog.presentations', MedicinePresentationController::class)
    ->except(['show'])
    ->middleware(['can:medicamentos_oncologicos'])
    ->names('oncologicos.medicines.catalog.presentations');


Route::redirect('/clientes', '/admin/instituciones')
    ->name('legacy.clientes.index')
    ->middleware(['role:Super Admin']);

Route::redirect('/clientes/create', '/admin/instituciones/create')
    ->name('legacy.clientes.create')
    ->middleware(['role:Super Admin']);

Route::resource('/instituciones', InstitucionController::class)
    ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
    ->parameters(['instituciones' => 'institucion'])
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.list']);

Route::middleware('role_or_permission:Super Admin|menu.instituciones.list')->group(function () {
    Route::get('instituciones/{institucion}/fields/{field}', [\App\Http\Controllers\Admin\InstitutionFieldController::class, 'edit'])
        ->whereIn('field', ['nombre', 'razon_social'])->name('instituciones.fields.edit');
    Route::patch('instituciones/{institucion}/fields/{field}', [\App\Http\Controllers\Admin\InstitutionFieldController::class, 'update'])
        ->whereIn('field', ['nombre', 'razon_social'])->name('instituciones.fields.update');
    Route::patch('instituciones/{institucion}/users/{user}/{field}', [\App\Http\Controllers\Admin\InstitutionFieldController::class, 'updateCredential'])
        ->whereIn('field', ['username', 'password'])->middleware('can:usuarios')->name('instituciones.credentials.update');
    Route::get('instituciones/{institucion}/mixtures', [\App\Http\Controllers\Admin\InstitutionMixturesController::class, 'edit'])
        ->name('instituciones.mixtures.edit');
    Route::patch('instituciones/{institucion}/mixtures', [\App\Http\Controllers\Admin\InstitutionMixturesController::class, 'update'])
        ->name('instituciones.mixtures.update');
});

$administrationReportsMiddleware = ['role_or_permission:Super Admin|Administracion y facturacion|menu.administracion.reports'];
Route::get('instituciones-reportes/conciliacion-periodos/detalle', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'detail'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.detail');
Route::get('instituciones-reportes/conciliacion-periodos/estado', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'status'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.status');
Route::get('instituciones-reportes/conciliacion-periodos/remisiones', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'candidates'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.candidates');
Route::post('instituciones-reportes/conciliacion-periodos', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'store'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.store');
Route::post('instituciones-reportes/conciliacion-periodos/aceptar', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'accept'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.accept');
Route::post('instituciones-reportes/conciliacion-periodos/autorizar-cambios', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'authorizeChanges'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.authorize-changes');
Route::post('instituciones-reportes/conciliacion-periodos/enviar', [\App\Http\Controllers\Admin\ConciliationPeriodController::class, 'send'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliacion-periodos.send');
Route::get('instituciones-reportes/agente-conciliacion', [\App\Http\Controllers\Admin\ConciliationAgentController::class, 'show'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.agent');
Route::post('instituciones-reportes/agente-conciliacion', [\App\Http\Controllers\Admin\ConciliationAgentController::class, 'run'])
    ->middleware(array_merge($administrationReportsMiddleware, ['throttle:10,1']))->name('instituciones.conciliaciones.agent.run');
Route::get('instituciones-reportes/conciliaciones/{submission}', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'show'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.show');
Route::get('instituciones-reportes/conciliaciones/{submission}/descargar', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'download'])
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.download');
Route::patch('instituciones-reportes/conciliaciones/{submission}/mezclas/{kind}/{target}/conciliable', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'conciliable'])
    ->whereIn('kind', ['nutricionales', 'oncologicos', 'antibioticos'])->whereNumber('target')
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.conciliable');
Route::patch('instituciones-reportes/conciliaciones/{submission}/mezclas/{kind}/{target}/precio', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'price'])
    ->whereIn('kind', ['nutricionales', 'oncologicos', 'antibioticos'])->whereNumber('target')
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.price');
Route::patch('instituciones-reportes/conciliaciones/mezclas/{kind}/{target}/conciliable', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'requestConciliable'])
    ->whereIn('kind', ['nutricionales', 'oncologicos', 'antibioticos'])->whereNumber('target')
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.request-conciliable');
Route::patch('instituciones-reportes/conciliaciones/mezclas/{kind}/{target}/precio', [\App\Http\Controllers\Admin\ConciliationSubmissionController::class, 'requestPrice'])
    ->whereIn('kind', ['nutricionales', 'oncologicos', 'antibioticos'])->whereNumber('target')
    ->middleware($administrationReportsMiddleware)->name('instituciones.conciliaciones.request-price');
$billingPendingMiddleware = ['role_or_permission:Super Admin|Administracion y facturacion|menu.facturacion.pending'];
$billingReceivableMiddleware = ['role_or_permission:Super Admin|Administracion y facturacion|menu.facturacion.receivable'];
$billingHistoryMiddleware = ['role_or_permission:Super Admin|Administracion y facturacion|menu.facturacion.history'];
$billingMovementsMiddleware = ['role_or_permission:Super Admin|Administracion y facturacion|menu.facturacion.movements'];

Route::get('instituciones-reportes', [InstitucionController::class, 'reportes'])
    ->name('instituciones.reportes')
    ->middleware($administrationReportsMiddleware);

Route::post('instituciones-reportes/plantillas', [InstitutionReportTemplateController::class, 'storeCustom'])
    ->name('instituciones.reportes.plantillas.store')
    ->middleware($administrationReportsMiddleware);

Route::put('instituciones-reportes/plantillas/{customTemplate}', [InstitutionReportTemplateController::class, 'updateCustom'])
    ->name('instituciones.reportes.plantillas.update')
    ->middleware($administrationReportsMiddleware);

Route::patch('instituciones-reportes/plantillas/{customTemplate}/publicacion', [InstitutionReportTemplateController::class, 'publishCustom'])
    ->name('instituciones.reportes.plantillas.publish')
    ->middleware($administrationReportsMiddleware);

Route::get(
    'instituciones-reportes/plantillas/{customTemplate}/instituciones/{institucion}/descargar',
    [InstitutionReportTemplateController::class, 'downloadCustom']
)
    ->name('instituciones.reportes.plantillas.download')
    ->middleware($administrationReportsMiddleware);

Route::delete('instituciones-reportes/plantillas/{customTemplate}', [InstitutionReportTemplateController::class, 'destroyCustom'])
    ->name('instituciones.reportes.plantillas.destroy')
    ->middleware($administrationReportsMiddleware);

Route::put('instituciones-reportes/formatos/{reportTemplate}', [InstitutionReportTemplateController::class, 'update'])
    ->name('instituciones.reportes.formatos.update')
    ->middleware($administrationReportsMiddleware);

Route::patch('instituciones-reportes/formatos/{reportTemplate}/nombre', [InstitutionReportTemplateController::class, 'rename'])
    ->name('instituciones.reportes.formatos.rename')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones-reportes/facturacion', [InstitucionBillingController::class, 'index'])
    ->name('instituciones.billing.index')
    ->middleware($billingPendingMiddleware);

Route::get('instituciones-reportes/facturacion/por-cobrar', [InstitucionBillingController::class, 'receivable'])
    ->name('instituciones.billing.receivable')
    ->middleware($billingReceivableMiddleware);

Route::get('instituciones-reportes/facturacion/historial', [InstitucionBillingController::class, 'history'])
    ->name('instituciones.billing.history')
    ->middleware($billingHistoryMiddleware);

Route::get('instituciones-reportes/facturacion/bitacora', [InstitucionBillingController::class, 'movementLog'])
    ->name('instituciones.billing.movements')
    ->middleware($billingMovementsMiddleware);

// Keep saved links working without changing their original access requirements.
foreach ([
    ['path' => '', 'section' => 'index', 'middleware' => $billingPendingMiddleware],
    ['path' => '/por-cobrar', 'section' => 'receivable', 'middleware' => $billingReceivableMiddleware],
    ['path' => '/historial', 'section' => 'history', 'middleware' => $billingHistoryMiddleware],
    ['path' => '/bitacora', 'section' => 'movements', 'middleware' => $billingMovementsMiddleware],
] as $legacyBillingRoute) {
    Route::get('instituciones-facturacion'.$legacyBillingRoute['path'],
        fn (\Illuminate\Http\Request $request) => redirect()->route('admin.instituciones.billing.'.$legacyBillingRoute['section'], $request->query()))
        ->name('instituciones.billing.'.$legacyBillingRoute['section'].'.legacy')
        ->middleware($legacyBillingRoute['middleware']);
}

Route::get('instituciones-facturacion/exportar', [InstitucionBillingController::class, 'exportarExcel'])
    ->name('instituciones.billing.export')
    ->middleware($billingPendingMiddleware);

Route::post('instituciones-facturacion/exportar-ampliado', [InstitucionBillingController::class, 'exportarExcelAmpliado'])
    ->name('instituciones.billing.expanded-export')
    ->middleware($billingPendingMiddleware);

Route::post('instituciones-facturacion', [InstitucionBillingController::class, 'store'])
    ->name('instituciones.billing.store')
    ->middleware($billingPendingMiddleware);

Route::post('instituciones-facturacion/pagos-hospital/{payment}/revisar', [\App\Http\Controllers\Admin\HospitalInvoicePaymentReviewController::class, 'update'])
    ->name('instituciones.billing.payment-review')->middleware($billingPendingMiddleware);

Route::post('instituciones-facturacion/{billing}/mover', [InstitucionBillingController::class, 'moveFromHistory'])
    ->name('instituciones.billing.move')
    ->middleware($billingHistoryMiddleware);

Route::get('mantenimiento-calificaciones', [\App\Http\Controllers\Admin\MaintenanceWorkspaceController::class, 'index'])
    ->name('maintenance-qualifications.index')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::prefix('mantenimiento-calificaciones')->name('maintenance-qualifications.')
    ->middleware('role_or_permission:Super Admin|menu.maintenance-qualifications')->group(function () {
        $controller = \App\Http\Controllers\Admin\MaintenanceWorkspaceController::class;
        Route::get('calendario-anual', [MaintenanceQualificationController::class, 'index'])->name('annual');
        Route::post('servicios', [$controller, 'saveService'])->name('services.store');
        Route::patch('servicios/{maintenanceService}', [$controller, 'saveService'])->name('services.update');
        Route::post('proveedores', [$controller, 'saveProvider'])->name('providers.store');
        Route::patch('proveedores/{maintenanceProvider}', [$controller, 'saveProvider'])->name('providers.update');
        Route::post('programacion', [$controller, 'saveAppointment'])->name('appointments.store');
        Route::patch('programacion/{maintenanceAppointment}', [$controller, 'saveAppointment'])->name('appointments.update');
        Route::post('programacion/{maintenanceAppointment}/cerrar', [$controller, 'closeReport'])->name('appointments.close');
        Route::get('programacion-exportar', [$controller, 'export'])->name('export');
        Route::post('documentos/{kind}/{id}', [$controller, 'upload'])->whereIn('kind', ['provider', 'appointment'])->whereNumber('id')->name('documents.store');
        Route::get('documentos/{maintenanceDocument}', [$controller, 'document'])->name('documents.show');
    });

Route::get('mantenimiento-calificaciones/catalogo', [MaintenanceQualificationController::class, 'catalog'])
    ->name('maintenance-qualifications.catalog')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::get('mantenimiento-calificaciones/lista-precios', [MaintenanceQualificationController::class, 'priceList'])
    ->name('maintenance-qualifications.price-list')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::post('mantenimiento-calificaciones/catalogo', [MaintenanceQualificationController::class, 'store'])
    ->name('maintenance-qualifications.catalog.store')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::patch('mantenimiento-calificaciones/catalogo/{maintenanceService}', [MaintenanceQualificationController::class, 'update'])
    ->name('maintenance-qualifications.catalog.update')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::delete('mantenimiento-calificaciones/catalogo/{maintenanceService}', [MaintenanceQualificationController::class, 'destroy'])
    ->name('maintenance-qualifications.catalog.destroy')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::post('mantenimiento-calificaciones/lista-precios/{maintenanceService}/cotizaciones', [MaintenanceQualificationController::class, 'storeQuote'])
    ->name('maintenance-qualifications.price-list.quotes.store')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::patch('mantenimiento-calificaciones/lista-precios/cotizaciones/{maintenanceServiceQuote}', [MaintenanceQualificationController::class, 'updateQuote'])
    ->name('maintenance-qualifications.price-list.quotes.update')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::delete('mantenimiento-calificaciones/lista-precios/cotizaciones/{maintenanceServiceQuote}', [MaintenanceQualificationController::class, 'destroyQuote'])
    ->name('maintenance-qualifications.price-list.quotes.destroy')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::get('mantenimiento-calificaciones/catalogo-servicios', [MaintenanceQualificationController::class, 'source'])
    ->name('maintenance-qualifications.source')
    ->middleware(['role_or_permission:Super Admin|menu.maintenance-qualifications']);

Route::view('capacitaciones', 'admin.capacitaciones.index')
    ->name('capacitaciones.index');

Route::view('capacitaciones/programas', 'admin.capacitaciones.index')
    ->name('capacitaciones.programas');

Route::get('capacitaciones/continua', [\App\Http\Controllers\Admin\TrainingContinuousController::class, 'index'])
    ->name('capacitaciones.continua.index');
Route::get('capacitaciones/continua/{program}/modulos/{module}/capitulos/{chapter}/video',
    [\App\Http\Controllers\Admin\TrainingContinuousController::class, 'video'])->name('capacitaciones.continua.video');

Route::prefix('capacitaciones/programas/catalogo')->name('capacitaciones.programas.catalogo.')
    ->middleware('role:Super Admin|Admin')->group(function () {
        $controller = \App\Http\Controllers\Admin\TrainingProgramController::class;
        Route::post('/', [$controller, 'store'])->name('store');
        Route::post('/importar', [$controller, 'importLegacy'])->name('import');
        Route::patch('/{program}', [$controller, 'update'])->name('update');
        Route::delete('/{program}', [$controller, 'destroy'])->name('destroy');
        $content = \App\Http\Controllers\Admin\TrainingContentController::class;
        Route::post('/{program}/modulos', [$content, 'saveModule'])->name('modules.store');
        Route::patch('/{program}/modulos/{module}', [$content, 'saveModule'])->name('modules.update');
        Route::delete('/{program}/modulos/{module}', [$content, 'deleteModule'])->name('modules.destroy');
        Route::patch('/{program}/modulos/{module}/capitulos/ordenar', [$content, 'reorderChapters'])->name('chapters.reorder');
        Route::post('/{program}/modulos/{module}/capitulos/{chapter?}', [$content, 'saveChapter'])->name('chapters.save');
        Route::delete('/{program}/modulos/{module}/capitulos/{chapter}', [$content, 'deleteChapter'])->name('chapters.destroy');
        Route::post('/{program}/tareas', [$content, 'saveTask'])->name('tasks.store');
        Route::patch('/{program}/tareas/{task}', [$content, 'saveTask'])->name('tasks.update');
        Route::post('/{program}/examenes/importar', [$content, 'importExams'])->name('exams.import');
        Route::put('/{program}/examenes/{exam}', [$content, 'saveExam'])->name('exams.save');
    });
Route::get('capacitaciones/programas/{program}/modulos/{module}/capitulos/{chapter}/video',
    [\App\Http\Controllers\Admin\TrainingContentController::class, 'video'])->name('capacitaciones.programas.video');

Route::get('capacitaciones/alumnos', [TrainingPersonnelController::class, 'students'])
    ->name('capacitaciones.alumnos');
Route::post('capacitaciones/alumnos/concluir', [TrainingPersonnelController::class, 'concludeTraining'])
    ->name('capacitaciones.alumnos.conclude')->middleware('role:Super Admin|Admin');

Route::post('capacitaciones/alumnos/asignar', [\App\Http\Controllers\Admin\TrainingAssignmentController::class, 'store'])
    ->name('capacitaciones.alumnos.assign')->middleware('role:Super Admin|Admin');
Route::get('capacitaciones/asignaciones', [\App\Http\Controllers\Admin\TrainingAssignmentController::class, 'index'])
    ->name('capacitaciones.asignaciones.index');
Route::post('capacitaciones/asignaciones/{assignment}/iniciar', [\App\Http\Controllers\Admin\TrainingAssignmentController::class, 'start'])
    ->name('capacitaciones.asignaciones.start');
Route::get('capacitaciones/asignaciones/{assignment}/modulos/{module}/capitulos/{chapter}/video',
    [\App\Http\Controllers\Admin\TrainingAssignmentController::class, 'video'])->name('capacitaciones.asignaciones.video');
Route::post('capacitaciones/asignaciones/{assignment}/modulos/{module}/capitulos/{chapter}/completar',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'chapter'])->name('capacitaciones.asignaciones.chapter');
Route::post('capacitaciones/asignaciones/{assignment}/modulos/{module}/tareas/{task}',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'task'])->name('capacitaciones.asignaciones.task');
Route::get('capacitaciones/asignaciones/{assignment}/entregas/{submission}/archivo',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'file'])->name('capacitaciones.asignaciones.task.file');
Route::post('capacitaciones/asignaciones/{assignment}/entregas/{submission}/revisar',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'review'])->name('capacitaciones.asignaciones.task.review')->middleware('role:Admin|Super Admin');
Route::post('capacitaciones/asignaciones/{assignment}/modulos/{module}/examenes/{exam}',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'exam'])->name('capacitaciones.asignaciones.exam');
Route::post('capacitaciones/asignaciones/{assignment}/intentos/{attempt}/entregar',
    [\App\Http\Controllers\Admin\TrainingLearningController::class, 'submitExam'])->name('capacitaciones.asignaciones.exam.submit');

Route::get('capacitaciones/personal', [TrainingPersonnelController::class, 'index'])
    ->name('capacitaciones.personal');

Route::post('capacitaciones/personal', [TrainingPersonnelController::class, 'store'])
    ->name('capacitaciones.personal.store');

Route::get('capacitaciones/personal/programas-disponibles', [TrainingPersonnelController::class, 'trainingPrograms'])
    ->name('capacitaciones.personal.programs')
    ->middleware('role_or_permission:Super Admin|Admin|menu.capacitaciones.personal');

Route::get('capacitaciones/personal/{personnel}/edit', [TrainingPersonnelController::class, 'edit'])
    ->name('capacitaciones.personal.edit')
    ->middleware('role_or_permission:Super Admin|Admin|menu.capacitaciones.personal');

Route::patch('capacitaciones/personal/{personnel}', [TrainingPersonnelController::class, 'update'])
    ->name('capacitaciones.personal.update')
    ->middleware('role_or_permission:Super Admin|Admin|menu.capacitaciones.personal');

Route::get('capacitaciones/personal/{personnel}/hospitales', [\App\Http\Controllers\Admin\SalesHospitalAssignmentController::class, 'personnel'])
    ->middleware('role_or_permission:Super Admin|Admin|menu.capacitaciones.personal')->name('capacitaciones.personal.hospitals');
Route::put('capacitaciones/personal/{personnel}/hospitales', [\App\Http\Controllers\Admin\SalesHospitalAssignmentController::class, 'savePersonnel'])
    ->middleware('role_or_permission:Super Admin|Admin|menu.capacitaciones.personal')->name('capacitaciones.personal.hospitals.save');

Route::get('instituciones/{institucion}/hospitals', [InstitucionController::class, 'hospitales'])
    ->name('instituciones.hospitals')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::middleware('role_or_permission:Super Admin|menu.instituciones.list|menu.instituciones.hospitals')->group(function () {
    Route::get('instituciones/{institucion}/services', [\App\Http\Controllers\Admin\EnabledServicesController::class, 'edit'])
        ->name('instituciones.hospitals.services.institution.edit');
    Route::patch('instituciones/{institucion}/services', [\App\Http\Controllers\Admin\EnabledServicesController::class, 'update'])
        ->name('instituciones.hospitals.services.institution.update');
    Route::get('instituciones/{institucion}/hospitals/{hospital}/services', [\App\Http\Controllers\Admin\EnabledServicesController::class, 'edit'])
        ->name('instituciones.hospitals.services.hospital.edit');
    Route::patch('instituciones/{institucion}/hospitals/{hospital}/services', [\App\Http\Controllers\Admin\EnabledServicesController::class, 'update'])
        ->name('instituciones.hospitals.services.hospital.update');
});

Route::get('instituciones/{institucion}/hospitals/exportar', [InstitucionController::class, 'exportarHospitalesRelacionados'])
    ->name('instituciones.hospitals.export')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::get('instituciones/{institucion}/hospitals/{hospital}/fields/{field}', [\App\Http\Controllers\Admin\InstitutionHospitalFieldController::class, 'edit'])
    ->whereIn('field', ['services', 'routes', 'sellers', 'laboratory'])
    ->name('instituciones.hospitals.fields.edit')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::patch('instituciones/{institucion}/hospitals/{hospital}/fields/{field}', [\App\Http\Controllers\Admin\InstitutionHospitalFieldController::class, 'update'])
    ->whereIn('field', ['services', 'routes', 'sellers', 'laboratory'])
    ->name('instituciones.hospitals.fields.update')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::get('instituciones/{institucion}/hospitals/create', [HospitalController::class, 'createForInstitution'])
    ->name('instituciones.hospitals.create')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::get('instituciones/{institucion}/hospitals/{hospital}/informacion-general', [\App\Http\Controllers\Admin\HospitalGeneralController::class, 'edit'])
    ->name('instituciones.hospitals.general.edit')->middleware('role_or_permission:Super Admin|menu.instituciones.hospitals');
Route::put('instituciones/{institucion}/hospitals/{hospital}/informacion-general', [\App\Http\Controllers\Admin\HospitalGeneralController::class, 'update'])
    ->name('instituciones.hospitals.general.update')->middleware('role_or_permission:Super Admin|menu.instituciones.hospitals');

Route::get('instituciones/{institucion}/hospitals/{hospital}/address', [\App\Http\Controllers\Admin\HospitalAddressController::class, 'edit'])
    ->name('instituciones.hospitals.address.edit')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);
Route::patch('instituciones/{institucion}/hospitals/{hospital}/address', [\App\Http\Controllers\Admin\HospitalAddressController::class, 'update'])
    ->name('instituciones.hospitals.address.update')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::post('instituciones/{institucion}/hospitals', [HospitalController::class, 'storeForInstitution'])
    ->name('instituciones.hospitals.store')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::put('instituciones/{institucion}/hospitals', [InstitucionController::class, 'actualizarHospitales'])
    ->name('instituciones.hospitals.update')
    ->middleware(['role_or_permission:Super Admin|menu.instituciones.hospitals']);

Route::get('clientes/{cliente}/edit', function ($cliente) {
    return redirect()->route('admin.instituciones.edit', ['institucion' => $cliente]);
})->name('legacy.clientes.edit')->middleware(['role:Super Admin']);

Route::get('instituciones/{institucion}/exportar-mezclas-onco', [InstitucionController::class, 'exportarMezclasOnco'])
    ->name('instituciones.exportarMezclasOnco')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones/{institucion}/exportar-general', [InstitucionController::class, 'exportarReporteGeneral'])
    ->name('instituciones.exportarGeneral')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones/{institucion}/exportar-hospital', [InstitucionController::class, 'exportarReporteHospital'])
    ->name('instituciones.exportarHospital')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones/{institucion}/exportar-hospital-detalle', [InstitucionController::class, 'exportarReporteHospitalDetalle'])
    ->name('instituciones.exportarHospitalDetalle')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones/{institucion}/exportar-reporte-diario-paciente', [InstitucionController::class, 'exportarReporteDiarioPaciente'])
    ->name('instituciones.exportarReporteDiarioPaciente')
    ->middleware($administrationReportsMiddleware);

Route::get('instituciones/{institucion}/exportar-reporte-mensual-insumos', [InstitucionController::class, 'exportarReporteMensualInsumos'])
    ->name('instituciones.exportarReporteMensualInsumos')
    ->middleware($administrationReportsMiddleware);

Route::get('clientes/{cliente}/exportar-mezclas-onco', function ($cliente) {
    return redirect()->route('admin.instituciones.exportarMezclasOnco', ['institucion' => $cliente]);
})->name('legacy.clientes.exportar-mezclas-onco')->middleware(['role:Super Admin']);


// ===============================
// INVENTARIO GLOBAL ONCOLÓGICO
// ===============================

Route::prefix('oncologicos/inventory')
    ->name('oncologicos.inventory.')
    ->middleware(['can:medicamentos_oncologicos'])
    ->group(function () {

        Route::get('/', [InventoryController::class, 'index'])
            ->name('index');

        Route::get('/ingreso', [InventoryController::class, 'ingresoForm'])
            ->name('ingresoForm');

        Route::post('/ingreso', [InventoryController::class, 'registrarIngreso'])
            ->name('registrarIngreso');

        Route::get('/exportar', [InventoryController::class, 'exportarExcel'])
            ->name('exportar');

        Route::get('/lotes/{batch}/movimientos', [InventoryController::class, 'movimientos'])
            ->name('movimientos');

        Route::get('/lotes/{batch}/editar', [InventoryController::class, 'editBatch'])
            ->name('editBatch');

        Route::put('/lotes/{batch}', [InventoryController::class, 'updateBatch'])
            ->name('updateBatch');

        Route::get('/lotes/{batch}/merma', [InventoryController::class, 'mermaForm'])
            ->name('merma');

        Route::post('/lotes/{batch}/merma', [InventoryController::class, 'registrarMerma'])
            ->name('registrarMerma');

        Route::post('/lotes/{batch}/remanente/merma', [InventoryController::class, 'descartarRemanente'])
            ->name('descartarRemanente');

        Route::get('/select-laboratory', [InventoryController::class, 'selectLaboratory'])
            ->name('selectLaboratory');

        Route::post('/select-laboratory', [InventoryController::class, 'setLaboratory'])
            ->name('setLaboratory');
    });

// ===============================
// LABORATORIOS (SUCURSALES)
// ===============================

// Listado
Route::get('/oncologicos/laboratory', [LaboratoryController::class, 'index'])
    ->name('oncologicos.laboratory.index')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/almacenes', [WarehouseController::class, 'index'])
    ->name('warehouses.index')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/almacenes/crear', [WarehouseController::class, 'create'])
    ->name('warehouses.create')
    ->middleware(['can:oncologicos_laboratory_create']);

Route::post('/almacenes', [WarehouseController::class, 'store'])
    ->name('warehouses.store')
    ->middleware(['can:oncologicos_laboratory_create']);

Route::get('/almacenes/{warehouse}/editar', [WarehouseController::class, 'edit'])
    ->name('warehouses.edit')
    ->middleware(['can:oncologicos_laboratory_edit']);

Route::put('/almacenes/{warehouse}', [WarehouseController::class, 'update'])
    ->name('warehouses.update')
    ->middleware(['can:oncologicos_laboratory_update']);

Route::delete('/almacenes/{warehouse}', [WarehouseController::class, 'destroy'])
    ->name('warehouses.destroy')
    ->middleware(['can:oncologicos_laboratory_destroy']);

Route::get('/almacenes/ordenes-de-compra', [WarehouseController::class, 'purchaseOrders'])
    ->name('warehouses.purchase-orders.index')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/compras/nueva', [WarehouseController::class, 'newPurchaseOrder'])
    ->name('purchases.create')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/compras/stock-minimo', [WarehouseController::class, 'minimumStock'])
    ->name('purchases.minimum-stock')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/compras/stock-minimo/ordenes/{laboratory}/{purchaseOrder}', [WarehouseController::class, 'automaticPurchaseOrder'])
    ->name('purchases.minimum-stock.orders.show')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::patch('/compras/stock-minimo/{laboratory}/{type}/{presentation}', [WarehouseController::class, 'updateMinimumStock'])
    ->whereNumber('presentation')->name('purchases.minimum-stock.update')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/almacenes/{warehouse}/insumos', [WarehouseController::class, 'suppliesInventory'])
    ->name('warehouses.supplies.index')
    ->middleware(['can:oncologicos_laboratory_index']);
Route::get('/almacenes/{warehouse}/insumos/ingresar', [WarehouseController::class, 'createSupplyLot'])
    ->name('warehouses.supplies.create')
    ->middleware(['can:oncologicos_laboratory_create']);
Route::post('/almacenes/{warehouse}/insumos/ingresar', [WarehouseController::class, 'storeSupplyLot'])
    ->name('warehouses.supplies.store')
    ->middleware(['can:oncologicos_laboratory_create']);

Route::get('/almacenes/{warehouse}/consumibles', [ConsumableInventoryController::class, 'index'])->name('warehouses.consumables.index')->middleware(['can:oncologicos_laboratory_index']);
Route::get('/almacenes/{warehouse}/consumibles/crear', [ConsumableInventoryController::class, 'create'])->name('warehouses.consumables.create')->middleware(['can:oncologicos_laboratory_create']);
Route::post('/almacenes/{warehouse}/consumibles', [ConsumableInventoryController::class, 'store'])->name('warehouses.consumables.store')->middleware(['can:oncologicos_laboratory_create']);

Route::get('/catalogo-listas/consumibles/crear', [ConsumableCatalogController::class, 'create'])->name('consumables.catalog.create')->middleware(['can:oncologicos_laboratory_create']);
Route::post('/catalogo-listas/consumibles', [ConsumableCatalogController::class, 'store'])->name('consumables.catalog.store')->middleware(['can:oncologicos_laboratory_create']);
Route::get('/catalogo-listas/consumibles/{item}/editar', [ConsumableCatalogController::class, 'edit'])->name('consumables.catalog.edit')->middleware(['can:oncologicos_laboratory_edit']);
Route::put('/catalogo-listas/consumibles/{item}', [ConsumableCatalogController::class, 'update'])->name('consumables.catalog.update')->middleware(['can:oncologicos_laboratory_edit']);

Route::prefix('insumos/solicitudes-produccion')->name('production-supplies.')->middleware(['can:oncologicos_laboratory_index'])->group(function () {
    Route::get('/', [ProductionSupplyRequestController::class, 'index'])->name('index');
    Route::get('/crear', [ProductionSupplyRequestController::class, 'create'])->name('create');
    Route::post('/', [ProductionSupplyRequestController::class, 'store'])->name('store');
    Route::get('/{productionSupplyRequest}', [ProductionSupplyRequestController::class, 'show'])->name('show');
    Route::patch('/{productionSupplyRequest}/aprobar', [ProductionSupplyRequestController::class, 'approve'])->name('approve');
    Route::patch('/{productionSupplyRequest}/rechazar', [ProductionSupplyRequestController::class, 'reject'])->name('reject');
    Route::patch('/{productionSupplyRequest}/surtir', [ProductionSupplyRequestController::class, 'supply'])->name('supply');
    Route::patch('/{productionSupplyRequest}/recibir', [ProductionSupplyRequestController::class, 'receive'])->name('receive');
});

// Crear
Route::get('/oncologicos/laboratory/crear', [LaboratoryController::class, 'create'])
    ->name('oncologicos.laboratory.create')
    ->middleware(['can:oncologicos_laboratory_create']);

Route::post('/oncologicos/laboratory', [LaboratoryController::class, 'store'])
    ->name('oncologicos.laboratory.store')
    ->middleware(['can:oncologicos_laboratory_store']);

Route::get('/oncologicos/laboratory/{laboratory}/ordenes-de-compra/nueva', [LaboratoryPurchaseOrderController::class, 'create'])
    ->name('oncologicos.laboratory.purchase-orders.create')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::post('/oncologicos/laboratory/{laboratory}/ordenes-de-compra', [LaboratoryPurchaseOrderController::class, 'store'])
    ->name('oncologicos.laboratory.purchase-orders.store')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/oncologicos/laboratory/{laboratory}/ordenes-de-compra/productos', [LaboratoryPurchaseOrderController::class, 'products'])
    ->name('oncologicos.laboratory.purchase-orders.products')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::get('/oncologicos/laboratory/{laboratory}/ordenes-de-compra/{purchaseOrder}/descargar', [LaboratoryPurchaseOrderController::class, 'download'])
    ->name('oncologicos.laboratory.purchase-orders.download')
    ->middleware(['can:oncologicos_laboratory_index']);

Route::post('/oncologicos/laboratory/{laboratory}/ordenes-de-compra/{purchaseOrder}/sincronizar', [LaboratoryPurchaseOrderController::class, 'sync'])
    ->name('oncologicos.laboratory.purchase-orders.sync')
    ->middleware(['can:oncologicos_laboratory_index']);

// Editar
Route::get('/oncologicos/laboratory/{laboratory}/editar', [LaboratoryController::class, 'edit'])
    ->name('oncologicos.laboratory.edit')
    ->middleware(['can:oncologicos_laboratory_edit']);

Route::put('/oncologicos/laboratory/{laboratory}', [LaboratoryController::class, 'update'])
    ->name('oncologicos.laboratory.update')
    ->middleware(['can:oncologicos_laboratory_update']);

// Eliminar
Route::delete('/oncologicos/laboratory/{laboratory}', [LaboratoryController::class, 'destroy'])
    ->name('oncologicos.laboratory.destroy')
    ->middleware(['can:oncologicos_laboratory_destroy']);
