# MezclasPro · contexto técnico para continuar el proyecto

Actualizado el 13-dic-26. Este documento resume el repositorio web, la relación con la app móvil y los cambios que estaban en el entorno local al preparar el traspaso.

## Punto de partida

- **MezclasPro** gestiona el ciclo de las mezclas estériles de CMP/Prodifem, desde las solicitudes de hospitales hasta validación, preparación, inspección, entrega, inventario y cobro. Maneja nutrición parenteral, oncología y antibióticos.
- **Repositorio web** `AngelJostar/mezclaspro`, en `C:\laragon\www\cbta_app` con Laragon. El dominio de producción conocido es `https://mezclaspro.mx`. Confirma el host local y la ruta de despliegue en el entorno antes de usarlos.
- **Rama web al 13-dic-26** `API`, en el commit `420db57`. En la comprobación local, `HEAD`, `origin/API` y `origin/ggh28` apuntaban al mismo commit. El directorio tenía cambios locales sin commit, incluidos archivos nuevos. La presencia de un commit en el remoto no confirma qué versión corre en producción.
- **App móvil** en otro repositorio local, `C:\laragon\www\mezclaspro_mobile`. En la comprobación estaba en `main`, alineada con la referencia local `origin/main`. Usa Expo, React Native y TypeScript. Los cambios en Laravel y los cambios en la app se integran y despliegan por separado.
- Al abrir un chat nuevo, selecciona el mismo repositorio o el mismo directorio de trabajo para continuar con los cambios locales. Una copia recién clonada de `API` contiene los commits publicados y requiere incorporar por separado los cambios sin commit.

## Arquitectura y puntos de entrada

| Área | Implementación |
| --- | --- |
| Web | PHP, Laravel 10, Blade, Livewire 3 y Jetstream/Fortify. Vite 5, Tailwind CSS 3 y módulos JavaScript en `resources/js/`. |
| Autenticación y permisos | Sesión web, Laravel Sanctum para API y Spatie Laravel Permission 6. Revisar también los middleware propios de cuenta activa, acceso institucional y permisos de menú. |
| Persistencia | MySQL como entorno predeterminado. Modelos Eloquent en `app/Models/` y migraciones en `database/migrations/`. Numerosas pruebas usan SQLite en memoria. |
| Documentos | Blade y Dompdf para PDF, Laravel Excel para exportaciones. Vistas en `resources/views/pdfs/`. |
| Rutas | `routes/admin.php` para la operación bajo `/admin`, `routes/web.php` para entradas web y `routes/api.php` para API. El registro de grupos está en `app/Providers/RouteServiceProvider.php`. |
| Servicios | Reglas de negocio compartidas en `app/Services/`, utilidades en `app/Support/`, procesos programados en `app/Console/Kernel.php`. |
| Recursos del navegador | `resources/js/app.js` y `resources/css/app.css` alimentan Vite. `public/build` se genera mediante `npm run build`. |

## Flujos principales y archivos de referencia

### Usuarios, hospitales e instituciones

- Los usuarios internos administran su acceso desde **Personal y Capacitaciones → Personal**. El controlador de usuarios redirige a Personal cuando se solicita la sección de Prodifem de `/admin/users`.
- Las cuentas hospitalarias se administran en **Instituciones y Hospitales**, en `/admin/users?section=instituciones`, con el permiso `usuarios`. Los accesos al software y a capacitación tienen credenciales distintas.
- `Admin/UserController.php` y el componente Blade `inline-user-credential-editor` gestionan credenciales. En Personal, el JavaScript está en `resources/views/admin/capacitaciones/partials/personnel-user-management.blade.php`.
- `Cliente` e `Institucion` tienen alcance hospitalario y restricciones de permisos. Revisar `User::portalHospitalIds()`, `InstitutionReadOnlyAccess` y `scopeForRequestUser()` antes de modificar listas, reportes, mensajería, documentos o rutas API.
- La ficha hospitalaria guarda campos estructurados y conserva direcciones históricas de texto libre mediante `Hospital::full_address` y `app/Support/HospitalAddress.php`. El commit `420db57` incorpora la edición de datos generales del hospital. Entradas relevantes: `HospitalGeneralController`, `InstitutionHospitalFieldController` y `resources/js/hospital-general-editor.js`.

### Solicitudes, mezclas y preparación

- **Solicitudes → Preparación** abre `/admin/solicitudes`. La lista unificada la construye `app/Http/Controllers/Admin/UnifiedSolicitudController.php`. También sirve al portal web del hospital con los filtros y permisos correspondientes a la cuenta.
- En Nutrición, el registro de trabajo es `App\Models\Nutricionales\Solicitud`, asociado con paciente, detalle e insumos. En Oncología y Antibióticos, `SolicitudOnco` puede tener varias `Mezcla`. Para identificar un renglón usa categoría, solicitud e ID de mezcla, según corresponda.
- El flujo operativo abarca aprobación, dispensación donde aplica, preparación, inspección y entrega. La interfaz puede mostrar **Inspeccionada** para el estado almacenado como `revisada`. Las transiciones, ajustes y rechazos se apoyan en `SolicitudOperativeStatusService`, `MixtureAdjustmentService` e `InspectionRejectionService`. Los controladores y componentes Livewire siguen aplicando sus permisos y validaciones al ejecutar acciones.
- La actualización web local de Preparación consulta cada **20 segundos** por pestaña visible y al volver a la pestaña. Mantiene filtros y formularios abiertos. Reutiliza la misma ruta con la cabecera `X-Preparation-Refresh`, una vista parcial de renglones y un ETag. El ETag evita reenviar HTML idéntico, aunque la consulta y el render todavía se ejecutan en el servidor. Se probó con personal, cuentas de hospital e institución. La app nativa tiene sus propios mecanismos de consulta.

### Validación clínica y Centro de agentes

- La validación determinista de composición y parámetros matemáticos se implementa en `app/Services/ValidationRules/`. Revisar `ClinicalRuleEvaluator`, `MathematicalRuleEngine`, `CompositionRuleEngine` y `Admin/ValidationRuleController.php`. Las reglas versionadas tienen flujo de edición, revisión y activación sujeto a permisos.
- `app/Services/Clinical/` contiene la normalización del caso, evidencias, revisiones y adaptadores de OpenAI. Los agentes dan soporte y usan fuentes autorizadas. Las decisiones clínicas, los parámetros aprobados y la selección del manual vigente deben verificarse con el responsable sanitario y la configuración efectiva.
- Para nutrición parenteral, conservar la separación entre **adulto y pediatría**, y entre cantidad capturada, unidad capturada y volumen convertido. `NutritionComponentQuantity` y `NutritionDiluentService` son puntos de partida. La migración `2026_11_30_000001_add_capture_to_solicitud_inputs.php` agregó campos para guardar la captura en su unidad original. Las sugerencias deben expresarse en esa unidad.
- En el flujo de captura, el usuario valida al terminar de editar y puede aplicar sugerencias a los campos. Al trabajar con aforo, revisar el volumen total y la interacción entre parámetros para evitar sugerencias contradictorias. En vistas hospitalarias, preservar la confidencialidad de los códigos internos de reglas y combinaciones.
- Supervisar la biblioteca de manuales y la configuración de agentes según los permisos. Empezar con [soporte clínico](clinical-support.md), [Centro de agentes](agent-center.md) y [referencias clínicas](../resources/clinical/README.md). Los manuales versionados del repositorio y la configuración de producción pueden tener estados distintos.

### Catálogo, precios e inventario

- **Catálogo y Listas de Precios** se apoya en `CatalogoListasController`, `CatalogProductController`, `resources/views/admin/catalogo-listas/`, `PriceListWarehouseConfigurationService` y `PriceListDocumentConfigurationService`.
- Los precios nutricionales admiten captura por frasco y por mL en los cambios locales. El equivalente usa el volumen de la presentación, y el precio por mL se guarda con la precisión de la lista. La opción **Cobrar por** selecciona la modalidad de cobro y es independiente del campo usado para capturar el precio. `InstitutionBillingPricingService` concentra la lógica de cobro. Conservar las cotizaciones y precios históricos mediante sus datos guardados cuando corresponda.
- **Códigos de barras**. Se registran en el catálogo por presentación comercial. Se pueden escanear o escribir y se deben conservar los ceros iniciales. En entradas de almacén, escanear o escribir busca una presentación existente. Un código desconocido deja el producto vacío y pide registrarlo en el catálogo. Los datos propios de la entrega del proveedor, como lote, caducidad y cantidad, se capturan por entrada.
- El flujo de entrada comparte JS en `resources/js/inventory-entry.js` y lector/cámara en `barcode-scanner.js`. Backend en `Admin/Oncologicos/InventoryController.php` y `Admin/Nutricionales/NutritionStockController.php`. El alcance incluye nutricionales, oncológicos y antibióticos. Se probaron lector simulado y búsqueda por teclado. Quedaba pendiente una prueba con el lector físico.
- La migración `2026_12_10_120000_add_barcode_to_catalog_presentations.php` agrega columnas de código de barras. Si Vite reporta que no encuentra `@zxing/browser`, instala las dependencias del lockfile con `npm ci` y reconstruye.
- Inventario vinculado a central y almacén, presentaciones, lotes y movimientos. Para cambios de consumo o mermas, revisar `OncologicMedicationInventoryService`, `MedicineRemainderService` y los controladores de stock. Para mínimo de existencias y compras, ver [órdenes de compra automáticas](automatic-purchase-orders.md).

### Remisiones, registro de entrega y etiquetas

- Las remisiones nutricionales y oncológicas se componen en `resources/views/pdfs/nutricionales/` y `resources/views/pdfs/oncologicos/`. Antibióticos comparte los formatos oncológicos. El bloque de hospital y dirección de remisión se reutiliza desde `resources/views/pdfs/partials/remission-hospital.blade.php`.
- En la remisión nutricional se muestra el volumen individual en mL y una sola vez el volumen final registrado debajo de la tabla. Cuando aplica, se usa el sobrellenado registrado. Los servicios y los insumos sin volumen muestran un guion.
- La remisión nutricional y el registro de entrega omiten componentes ausentes. Ejemplo: agua inyectable de **0 mL**. El agua efectivamente usada como aforo sí aparece. La regla está en `app/Support/NutritionComponentVolume.php`. Cuidar que cada componente conserve su precio al filtrar renglones y que el cobro por frasco no cuente componentes ausentes.
- Las fechas impresas en remisiones y registros de entrega usan `dd-mes-aa`, por ejemplo **11-dic-26**. Las fechas con hora conservan **HH:mm**. El formato se centraliza en `app/Support/DocumentDate.php`.
- **Etiquetas**. El flujo contempla tres impresiones iniciales y solicitudes de reimpresión posteriores. Un colaborador solicita una copia extra. El usuario con el rol **Admin** y puesto actual **Responsable sanitario** autoriza cada solicitud desde su sesión con su contraseña. Cada autorización se consume para una sola copia. Revisar `LabelPrintingService`, `LabelReprintRequest` y la migración `2026_11_30_000002_create_label_reprint_requests_table.php`.

### Facturación, cotizaciones y distribución

- Cotizaciones y precios fijados al convertir una cotización en preparación: `RequestQuotationController`, `RequestQuotationCaptureService`, `QuotationPreparationService` y `QuotationPreparationPricing`. Ver [precios de cotizaciones](quotation-pricing.md).
- Conciliación, facturación, pagos e informes institucionales: `InstitucionBillingController`, los servicios `Conciliation*`, `HospitalInvoiceLedger` y `Institution*Report*`.
- Entrega y seguimiento: controladores `Distribution*`, calendario de entregas, `MobileDeliveryTracking` y API de rutas. El programador de Laravel incluye reposición de stock, agentes, tareas de integración y vencimiento de remanentes.

## API y app móvil

- `/api/mobile` expone autenticación, perfiles, pedidos de hospitales, cotizaciones, catálogo, ventas, entregas, notificaciones y rutas del repartidor. La autorización se aplica por endpoint y por recurso. Revisar `app/Http/Controllers/Api/Mobile/` y el contrato consumido por la app antes de cambiar rutas o estructuras.
- `MobileHospitalMixtureAccessController` gestiona el acceso desde móvil a la captura web de mezclas. Revisar conjuntamente `routes/api.php`, `routes/web.php` y las pruebas de acceso móvil si se modifica este flujo.
- `/api/internal/v1` tiene catálogos por unidad médica, prevalidación, solicitudes externas, remisiones y documentos. Usa Sanctum. La lógica de integración se encuentra en `app/Services/Integrations/`.
- Para trabajar en el repositorio móvil, leer sus `AGENTS.md` y `CLAUDE.md` antes de editar. Sus scripts están en `package.json`. Las pruebas de interfaz solicitadas anteriormente tomaron como referencia teléfonos de 6.1 a 6.7 pulgadas. Para reproducirlas, documentar viewport y dispositivo simulado, ya que las pulgadas no determinan el tamaño en CSS.

## Cambios locales disponibles para continuar

Al momento de este documento estaban sin commit en el repositorio web. Revisa `git status --short --branch` y `git diff` en el directorio de trabajo antes de iniciar otra tarea.

| Cambio | Qué revisar |
| --- | --- |
| Listas de precios | Búsqueda por columnas en el editor, captura directa por mL y conversión entre frasco y mL. El editor unificado, el editor individual y el controlador tienen cambios relacionados. |
| Códigos de barras | Búsqueda y validación por código en inventario nutricional. Ajustes a la búsqueda de almacén compartida y al aviso de código desconocido. |
| Contraseña desde Personal | El formulario construye `FormData` antes de desactivar el campo, para que la contraseña escrita sí se envíe. |
| Actualización de Preparación | Intervalo de 20 s, controlador de solicitudes, vista parcial, inicialización de las acciones y pruebas de navegador, hospital e institución. |
| PDF | Hospital y dirección en remisiones, volúmenes de componentes y total en remisión nutricional, omisión de componentes no usados en ambos documentos nutricionales y formato de fechas en remisiones y entregas. |

En el último merge de `ggh28`, se integraron cambios de gestión de hospitales y se preservó el trabajo local. Pasaron la compilación y 14 pruebas del formulario y los campos hospitalarios. Antes del traspaso también pasaron las pruebas específicas de actualización de Preparación, alcance hospitalario, códigos de barras, remisiones y precios. Una corrida ampliada de flujo hospitalario reportó un archivo de exportación ilegible y esquemas de prueba sin tablas de cotizaciones, conciliaciones u órdenes de compra. Conviene ejecutar primero las pruebas directamente relacionadas con el siguiente cambio.

## Desarrollo, pruebas y publicación

1. Usar los lockfiles del repositorio. `composer install` para PHP, `npm ci` para JavaScript y `npm run dev` o `npm run build` según el entorno. Se utilizó PHP 8.3 en las pruebas de este chat.
2. Las pruebas están en `tests/Feature`, `tests/Unit` y `tests/Browser`. Para navegador se usó Playwright con Edge en Windows. Algunos scripts requieren Playwright aparte del lockfile de la aplicación. Las pruebas de PDF combinan render de Blade con verificación visual local usando Dompdf y Poppler.
3. Para PHPUnit aislado, usar `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `CACHE_DRIVER=array` y `SESSION_DRIVER=array`. `phpunit.xml` puede forzar MySQL, así que consultar [las instrucciones de pruebas del despliegue](deployment-vps.md#verificacion-local) si se necesita ejecutar con `--no-configuration`. Si el proxy de PHPUnit de Windows no reconoce el bootstrap, la invocación directa con el autoload funcionó en este chat.
4. En producción, verificar primero la versión y las migraciones con `php artisan migrate:status`. Aplicar las migraciones pertinentes con el procedimiento de producción. Para cambios de JavaScript o CSS, desplegar los assets de Vite compilados junto con su manifiesto. En cambios de Blade puede ser necesario `php artisan view:clear`. En problemas de caché de roles o permisos, usar `php artisan permission:cache-reset` según el caso.
5. El workflow de VPS está en `.github/workflows/deploy-vps.yml` y está diseñado para `main`. Verificar si está habilitado y qué rama está desplegada antes de asumir que un merge en `API` llega al servidor. Conservar `.env`, `APP_KEY`, datos y archivos del entorno. Los documentos de transferencia deben usar ejemplos ficticios en lugar de credenciales, información de pacientes o datos de acceso al VPS.

### Comprobaciones útiles al abrir el chat nuevo

```powershell
Set-Location C:\laragon\www\cbta_app
git status --short --branch
git log -5 --oneline --decorate
git diff --stat
```

Ejemplo de ejecución aislada de PHPUnit desde PowerShell:

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:CACHE_DRIVER = 'array'
$env:SESSION_DRIVER = 'array'
php -r 'require "vendor/autoload.php"; exit((new PHPUnit\TextUI\Application)->run($argv));' -- --no-configuration tests/Feature/NutritionRemissionTemplateTest.php
```

Para retomar, abre este documento en el nuevo chat, confirma la rama y el directorio, y señala el siguiente objetivo concreto. La fuente de verdad para los detalles es el código del checkout y, para producción, la versión y configuración verificadas del servidor.
