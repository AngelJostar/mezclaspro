# Ficha técnica de MezclasPro

**Fecha de elaboración:** 13 de diciembre de 2026  
**Checkout revisado:** `C:\laragon\www\cbta_app`  
**Rama y commit:** `API`, `420db57` (`varios`), alineado con `origin/API` al momento de la revisión.

> Esta ficha describe el checkout disponible y el contexto técnico entregado. No implica que el código o las migraciones estén desplegados en producción. No contiene credenciales, secretos ni datos de pacientes.

## Propósito y alcance

MezclasPro coordina la operación de mezclas estériles para nutrición parenteral, oncología y antibióticos: solicitudes hospitalarias, validación, cotización y precios, preparación, inspección, entrega, documentos, facturación e inventario.

El sistema está compuesto por una aplicación web Laravel y una aplicación móvil Expo/React Native en un repositorio independiente. Ambos lados comparten contratos API, pero su código, pruebas y despliegues se administran por separado.

## Arquitectura

| Área | Tecnología y ubicación |
| --- | --- |
| Aplicación web | PHP 8.1+, Laravel 10, Blade, Livewire 3, Jetstream/Fortify, Vite 5, Tailwind CSS 3. Código en `app/`, vistas en `resources/views/` y recursos del navegador en `resources/js/` y `resources/css/`. |
| Identidad y autorización | Sesiones web y Sanctum para API; Spatie Laravel Permission 6 para roles/permisos; middleware propios como `active.user`, `capacitacion.access` y `menu.access`. Revisar permisos por cuenta, institución y recurso en cada flujo. |
| Datos | Eloquent, modelos en `app/Models/`, migraciones en `database/migrations/`; MySQL es el entorno predeterminado. Varias pruebas usan SQLite en memoria. |
| API | `routes/api.php`, con prefijos `/api/mobile` y `/api/internal/v1`. El registro de rutas web, API y administración se configura en `app/Providers/RouteServiceProvider.php`; las rutas internas de administración están en `routes/admin.php` bajo `/admin`. |
| Lógica compartida | Reglas de negocio en `app/Services/`, utilidades en `app/Support/`, controladores en `app/Http/Controllers/` y tareas programadas en `app/Console/Kernel.php`. |
| Documentos | Plantillas Blade en `resources/views/pdfs/`; Dompdf para PDF y Laravel Excel para exportaciones. |
| App móvil | Repositorio separado `C:\laragon\www\mezclaspro_mobile`; Expo, React Native y TypeScript. Su API usa los endpoints móviles del backend. Consultar sus `AGENTS.md`, `CLAUDE.md` y `package.json` antes de cambiarla. |
| Producción | Workflow `.github/workflows/deploy-vps.yml` y script `scripts/deploy-vps.sh`. El despliegue automatizado está dirigido a `main`; el checkout revisado está en `API`. El dominio conocido es `https://mezclaspro.mx`, pero no se verificaron conexión, versión ni configuración del servidor. |

## Módulos principales y referencias

### Usuarios, hospitales e instituciones

- Administración de cuentas internas y hospitalarias; acceso hospitalario condicionado por institución y permisos.
- Controladores principales: `app/Http/Controllers/Admin/UserController.php` y los controladores de hospitales/instituciones.
- Alcance de acceso: `User::portalHospitalIds()`, `InstitutionReadOnlyAccess` y `scopeForRequestUser()`; revisar al tocar listas, reportes, documentos, mensajería o API.
- Edición de datos generales del hospital: `HospitalGeneralController`, `InstitutionHospitalFieldController`, `resources/js/hospital-general-editor.js` y `app/Support/HospitalAddress.php`.
- Secciones web referidas en el contexto: Personal y Capacitaciones → Personal; Instituciones y Hospitales en `/admin/users?section=instituciones`.

### Solicitudes, preparación e inspección

- Bandeja de operación en `/admin/solicitudes`; controlador unificado `app/Http/Controllers/Admin/UnifiedSolicitudController.php` y vistas bajo `resources/views/admin/solicitudes/`.
- Nutrición utiliza `App\Models\Nutricionales\Solicitud` con paciente, detalle e insumos. Oncología y antibióticos utilizan `SolicitudOnco`, que puede asociar varias mezclas. Para identificar una fila se requiere categoría, solicitud e ID de mezcla cuando aplique.
- Flujo habitual: recepción/cotización cuando aplica → validación y aprobación → dispensación cuando aplica → preparación → inspección → entrega. Los nombres visibles pueden diferir del estado persistido, por ejemplo **Inspeccionada** para `revisada`.
- Servicios de transición/ajuste/rechazo: `SolicitudOperativeStatusService`, `MixtureAdjustmentService` e `InspectionRejectionService`. Las acciones mantienen validaciones y autorización en controladores/componentes Livewire.
- El checkout contiene `resources/js/preparation-refresh.js` y `resources/views/admin/solicitudes/_table-rows.blade.php`. Según el contexto, la actualización consulta cada 20 segundos en pestaña visible y al volver a ella; usa la ruta existente, cabecera `X-Preparation-Refresh`, vista parcial y ETag. No se asume que esta versión esté en producción.

### Validación clínica

- Reglas deterministas de composición y parámetros en `app/Services/ValidationRules/`: `ClinicalRuleEvaluator`, `MathematicalRuleEngine` y `CompositionRuleEngine`; administración en `Admin/ValidationRuleController.php`.
- Normalización, evidencias, revisiones e integración con agentes en `app/Services/Clinical/`.
- Para nutrición parenteral, conservar la separación adulto/pediatría y cantidad/unidad capturada frente a volumen convertido. Referencias: `NutritionComponentQuantity`, `NutritionDiluentService` y migración `2026_11_30_000001_add_capture_to_solicitud_inputs.php`.
- Los resultados de apoyo no sustituyen validación y aprobación del responsable sanitario. Confirmar manual vigente, configuración de agentes y reglas efectivamente activas antes de cualquier conclusión sobre producción.

### Catálogo, precios e inventario

- Catálogo y listas de precios: `CatalogoListasController`, `CatalogProductController`, `resources/views/admin/catalogo-listas/`, `PriceListWarehouseConfigurationService`, `PriceListDocumentConfigurationService` e `InstitutionBillingPricingService`.
- El trabajo local incluye cambios de búsqueda del editor y captura/conversión de precio por frasco o por mL. La modalidad **Cobrar por** es independiente de la unidad de captura; conservar precios/cotizaciones históricos según sus datos guardados.
- Inventario para nutricionales, oncológicos y antibióticos: `Admin/Nutricionales/NutritionStockController.php`, `Admin/Oncologicos/InventoryController.php`, `resources/js/inventory-entry.js`, `resources/js/barcode-scanner.js` y `resources/views/components/barcode-field.blade.php`.
- El catálogo registra códigos por presentación comercial, conservando ceros iniciales. En una entrada se busca la presentación; si el código no existe, debe registrarse primero en el catálogo. Lote, caducidad y cantidad corresponden a cada recepción.
- Referencias de inventario y compras: `OncologicMedicationInventoryService`, `MedicineRemainderService` y `automatic-purchase-orders.md`. La migración local de códigos de barras es `2026_12_10_120000_add_barcode_to_catalog_presentations.php`.

### Remisiones, entregas y etiquetas

- Plantillas de remisión y envío: `resources/views/pdfs/nutricionales/`, `resources/views/pdfs/oncologicos/` y `resources/views/pdfs/partials/remission-hospital.blade.php`.
- Soporte de volúmenes omitidos y componentes nutricionales: `app/Support/NutritionComponentVolume.php`; formato de fecha centralizado en `app/Support/DocumentDate.php`.
- Etiquetas y reimpresiones autorizadas: `LabelPrintingService`, `LabelReprintRequest` y migración `2026_11_30_000002_create_label_reprint_requests_table.php`. Las solicitudes extra requieren autorización según rol y puesto configurados.
- La regla de negocio descrita contempla tres impresiones iniciales y autorización individual para reimpresiones posteriores. Verificar permisos efectivos antes de modificarla.

### Cotizaciones, facturación y distribución

- Cotizaciones/precios fijados al iniciar preparación: `RequestQuotationController`, `RequestQuotationCaptureService`, `QuotationPreparationService` y `QuotationPreparationPricing`.
- Facturación, conciliación, pagos e informes institucionales: `InstitucionBillingController`, servicios `Conciliation*`, `HospitalInvoiceLedger` y `Institution*Report*`.
- Entregas y rutas: controladores `Distribution*`, calendario, `MobileDeliveryTracking` y endpoints de rutas móviles. Procesos programados se registran en `app/Console/Kernel.php`.

### API y aplicación móvil

- API móvil: `routes/api.php`, prefijo `/api/mobile`, controladores `app/Http/Controllers/Api/Mobile/`. Incluye autenticación, portal hospitalario, solicitudes/cotizaciones, ventas, entregas, notificaciones y rutas de repartidor; usa Sanctum y middleware de acceso/limitación según endpoint.
- La app móvil está en `C:\laragon\www\mezclaspro_mobile`. `package.json` define `expo start`, `expo run:android`, `expo run:ios` y `expo start --web`; `index.ts` es el punto de entrada indicado.
- API de integración: prefijo `/api/internal/v1`, protegida con Sanctum; rutas en `routes/api.php`, controladores `app/Http/Controllers/Api/Internal/` y servicios en `app/Services/Integrations/`. Incluye catálogos por unidad médica, prevalidación, solicitudes externas, remisiones y documentos.
- Acceso móvil a captura web: `MobileHospitalMixtureAccessController`; revisar conjuntamente `routes/api.php`, `routes/web.php` y sus pruebas al cambiar el contrato.

## Estado local verificado

La salida de `git status --short --branch` indica `API...origin/API`, con 31 archivos versionados modificados y archivos nuevos sin seguimiento. El último commit es `420db57 varios`. `git diff --stat` reportó **413 inserciones y 566 eliminaciones** en los archivos versionados; no incluye contenido de archivos nuevos.

Los cambios pendientes se agrupan así:

- **Catálogo/precios:** controladores, servicio y vistas del editor de listas; filtros por columnas y campos de precio.
- **Inventario/barcode:** controlador de stock nutricional, JS y vistas de ingreso, campo de barcode y prueba de navegador/feature.
- **Solicitudes/preparación:** `UnifiedSolicitudController`, vista principal, nueva vista parcial de filas, JS de actualización y pruebas relacionadas.
- **Documentos:** vistas PDF nutricionales y oncológicas, utilidades nuevas `DocumentDate.php` y `NutritionComponentVolume.php`, plantillas parciales nuevas y pruebas de remisiones.
- **Interfaz de personal y confirmaciones:** vista de gestión de usuarios y módulos JavaScript de confirmación/modal.
- **Archivos nuevos de soporte/prueba:** script de captura de precio, pruebas de preparación e inventario nutricional por código de barras, además de `docs/contexto-tecnico-mezclaspro.md`.
- **Artefactos temporales:** `tmp/barcode-editor-1440.png` y `tmp/barcode-editor-390.png` también figuran sin seguimiento.

Conservar estos cambios al continuar. No se revisó su diff completo ni se ejecutaron pruebas durante la elaboración de esta ficha; usar las pruebas focalizadas de cada módulo antes de integrar o publicar.

## Desarrollo local

Desde PowerShell:

```powershell
Set-Location C:\laragon\www\cbta_app
composer install
npm ci
npm run dev
```

Para compilar assets:

```powershell
npm run build
```

El proyecto declara PHP `^8.1`; el contexto reporta uso de PHP 8.3 durante pruebas previas. Usar los lockfiles (`composer.lock`, `package-lock.json`) como fuente de dependencias. No versionar ni copiar configuraciones locales con secretos.

## Pruebas

- Suites en `tests/Feature`, `tests/Unit`, `tests/Browser` y `tests/Deployment`.
- Revisar `phpunit.xml`: puede configurar una base de datos distinta a la SQLite en memoria. Para aislar pruebas, el contexto anterior indica usar `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `CACHE_DRIVER=array` y `SESSION_DRIVER=array`, verificando que la invocación no cargue configuración incompatible.
- Ejecutar primero pruebas específicas del cambio, por ejemplo las de listas/precios, inventario por código de barras, actualización de preparación o plantillas de remisión. Las pruebas de navegador usan Playwright/Edge en el entorno descrito por el contexto.
- El workflow actual ejecuta una selección de pruebas clínicas y de despliegue, valida el script y compila Vite. No equivale a ejecutar toda la suite.
- La documentación de contexto reporta resultados previos de pruebas específicas, pero esos resultados no fueron reejecutados en esta tarea y no verifican por sí solos el estado actual.

## Despliegue y comprobación en producción

El workflow `.github/workflows/deploy-vps.yml` se activa para `main` (push, PR y ejecución manual); solo el job de despliegue ejecuta con `main`. Por tanto, los cambios locales en `API` no se publican automáticamente por estar en esta rama.

El script `scripts/deploy-vps.sh` requiere un checkout de producción en `main`, limpio y alineado con el commit más reciente de `origin/main`. El proceso activa mantenimiento, hace avance rápido, instala Composer sin dependencias de desarrollo, instala dependencias npm, compila Vite, limpia cachés, ejecuta migraciones, actualiza agentes/manual clínico, prepara cachés y sale de mantenimiento. No fuerza checkout ni recrea la base de datos; si falla, puede dejar el sitio en mantenimiento para revisión.

Antes de integrar/publicar, comprobar las políticas del repositorio, CI y revisión de cambios; confirmar qué rama y commit se liberarán. En el servidor, verificar la versión y el estado de migraciones con `php artisan migrate:status` y seguir el procedimiento aprobado. No asumir que una migración está aplicada ni ejecutar manualmente acciones de producción sin conocer el flujo de autorización y respaldo vigente.

Después del despliegue, verificar en producción, según el alcance liberado:

1. Commit/rama realmente desplegados y resultado del workflow.
2. Estado de migraciones y disponibilidad de las rutas implicadas.
3. Assets de Vite/manifiesto cargados; páginas, permisos y formularios clave.
4. Flujos de solicitudes/preparación, inventario y escáner físico cuando apliquen.
5. PDFs de remisión/entrega, fechas, volúmenes y componentes omitidos.
6. Contrato API y versión móvil compatible, si se desplegó alguno de los dos lados.
7. Procesos programados, cola y configuración clínica/agentes solo si el cambio los afecta.

No se verificó el servidor ni se hicieron solicitudes a `mezclaspro.mx` para esta ficha. La existencia del workflow y del commit remoto no demuestra qué versión está activa en producción.
