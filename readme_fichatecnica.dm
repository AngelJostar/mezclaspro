# PROMESA · Ficha técnica de cbta_app

**Actualizado el 8 de diciembre de 2026.** Guía de contexto para continuar el desarrollo de la Central de Mezclas Estériles PROMESA. Los detalles siguientes corresponden al código revisado en el proyecto local. Comprueba el estado del repositorio y de la base de datos del entorno que recibas.

## Qué hace el sistema

PROMESA gestiona solicitudes hospitalarias de mezclas estériles, desde la captura y la revisión hasta la preparación, inspección, etiquetado y entrega. También cubre catálogos y listas de precios, cotizaciones, compras, inventario y almacenes, distribución, remisiones, conciliación y facturación. Los perfiles de hospital consultan y operan según su institución y sus permisos. El personal interno realiza las tareas operativas y administrativas según su rol, sus permisos y, en ciertos flujos, su puesto.

Nutrición parenteral tiene flujos diferenciados para adultos y pediatría. Oncología usa sus propios modelos y pantallas de mezclas. El sistema también cuenta con rutas para antibióticos, una API móvil y una integración interna con Dr. Sam. Las funciones de agentes conviven con las validaciones y los controles operativos de Laravel.

## Tecnologías y mapa del código

| Área | Tecnología o punto de entrada |
| --- | --- |
| Aplicación | Laravel 10, PHP `^8.1`, MySQL, Eloquent y Artisan. Las versiones declaradas están en `composer.json` y `composer.lock`. |
| Interfaz | Blade, Livewire 3, Tailwind CSS y Vite 5. Revisar `resources/views/`, `resources/js/` y `resources/css/`. |
| Sesiones y permisos | Jetstream/Fortify para la sesión web, Sanctum en la API y Spatie Laravel Permission para roles y permisos. Consultar `app/Models/User.php` y `app/Support/AdminMenuAccess.php`. |
| Rutas | `routes/admin.php` para el panel `/admin`, `routes/web.php` para rutas web generales y `routes/api.php` para integraciones y móvil. Los grupos se cargan desde `app/Providers/RouteServiceProvider.php`. |
| Lógica y datos | `app/Http/Controllers/Admin/`, `app/Services/`, `app/Models/`, `database/migrations/` y `database/seeders/`. Hay controladores y modelos separados por categoría de mezcla. |
| Salidas y avisos | DomPDF con plantillas en `resources/views/pdfs/`, exportaciones Excel en `app/Exports/` y avisos de base de datos en `app/Notifications/` con su panel Livewire. |
| Pruebas | PHPUnit en `tests/Unit/` y `tests/Feature/`. Las pruebas de navegador y sus datos viven en `tests/Browser/`. |

## Validación de solicitudes

- `ClinicalPayload` normaliza los datos de entrada. `ClinicalReviewService` coordina la revisión, entrega el resultado al formulario y verifica el recibo al guardar. El recibo dura 15 minutos, es de un solo uso y está ligado al usuario, a su sesión y a los datos que validó. Si cambia la solicitud, vuelve a validarse.
- Para nutrición, `ClinicalRuleEvaluator` usa las reglas activas de composición y matemáticas de la población aplicable. Las reglas se almacenan en `validation_rules`. Las plantillas de cálculo viven en `app/Services/ValidationRules/`. Las referencias y manuales R6 se administran desde el sistema. Hay material de referencia en `docs/manuales-r6/` y `resources/clinical/`. Verifica la configuración activa del entorno cuando una implementación dependa de un límite o de una combinación.
- Los datos clínicos complementarios son opcionales. Si quedan vacíos, la revisión de la solicitud no llama al agente de IA. La validación determinista de nutrición sigue aplicando. Los bloqueos requieren corregir y volver a validar. Una advertencia autorizable activa el flujo de autorización médica cuando corresponde. Ese modal valida que la cédula profesional tenga únicamente dígitos.
- `resources/js/clinical-review.js` presenta hallazgos y aplica los cambios numéricos que el servidor envía en `suggested_changes`. El usuario elige **Validar y Continuar** para revisar de nuevo. La respuesta para clientes e instituciones excluye los códigos internos de regla y de combinación. Las sugerencias usan términos como «parámetro» o «límite».
- La evidencia de referencia y las sugerencias del agente son parte del proceso de revisión. Para reproducir un fallo, usa datos ficticios, conserva las validaciones del servidor y simula las llamadas externas en las pruebas.

## Cambios recientes que Claude debe tener presentes

### Captura de nutrición en mL

El hospital puede elegir por componente entre mL y la unidad del catálogo, siempre que exista un factor de conversión válido. `app/Services/NutritionComponentQuantity.php` comparte la conversión entre la validación y el guardado. Usa los factores `mult` y `div` del catálogo y el peso cuando corresponde en pediatría.

- En `solicitud_inputs`, `valor` sigue representando la cantidad en la unidad normalizada y `valor_ml` el volumen. `captured_quantity` y `captured_unit` preservan lo que ingresó originalmente el hospital. Las solicitudes históricas pueden tener esos campos vacíos.
- El formulario envía la opción por componente en `nutrition_capture_unit`. La sugerencia y los valores de **Aplicar cambios sugeridos** deben respetar la unidad elegida. Revisa la equivalencia de dosis, volumen, aforo y sobrellenado al cambiar esta lógica.
- Se probó en Chrome con capturas ficticias de adulto y pediatría. En ambos casos se aplicó el ajuste en mL y la segunda validación quedó sin errores ni advertencias. El guardado de la unidad original se comprobó por separado en una base de prueba.

### Impresión y autorización de etiquetas

La primera impresión de una solicitud nutricional o mezcla oncológica genera tres etiquetas. Para obtener una etiqueta adicional, el colaborador solicita una autorización desde la pantalla de etiquetas. El sistema notifica a las personas elegibles que tienen el rol **Admin**, el **puesto actual de Responsable sanitario** y el permiso del módulo. El puesto actual corresponde a `personnelProfile.positions[0]`. Gabriela cumple estas condiciones en la base local revisada.

La responsable autoriza desde su propia sesión con su contraseña. El colaborador recibe el aviso y puede generar un PDF de una sola etiqueta. La autorización se vincula al documento y al solicitante y se consume al generar el PDF. Una copia adicional requiere una nueva solicitud. La restricción opera sobre la generación desde PROMESA. Las copias físicas de un archivo ya abierto las controla el visor o la impresora.

- El flujo pasa por `app/Services/LabelPrintingService.php`, `app/Http/Controllers/Admin/LabelReprintController.php`, `resources/views/admin/labels/print.blade.php` y `app/Notifications/LabelReprintUpdated.php`.
- `label_prints` guarda el historial de impresión. `label_reprint_requests` registra quién pidió, quién autorizó y qué impresión consumió la autorización. El servicio usa transacciones y bloqueo del documento para coordinar las operaciones concurrentes.
- Se probó el servicio con datos sintéticos en ambos módulos. En nutrición también se probaron las rutas sobre la base local, el aviso asociado a la cuenta de Gabriela, la aprobación con una cuenta ficticia y el rechazo al reutilizar la autorización. Los datos y avisos de prueba se revirtieron.

## Entorno, pruebas y entrega

- El entorno de trabajo conocido es Windows con Laragon. Usa `.env.example` como referencia y configura tu propia base local. Para una instalación nueva, restaura una base de desarrollo autorizada o prepara una base separada antes de migrar. En un entorno existente, conserva su `APP_KEY` porque hay datos cifrados que dependen de ella.
- Instala dependencias con `composer install` y `npm ci`. Usa `npm run dev` para desarrollo o `npm run build` para compilar para despliegue. Verifica el destino de MySQL y el estado de las migraciones antes de aplicarlas. El directorio público del servidor es `public/`.
- `phpunit.xml` fija la base de pruebas MySQL `cbta_test`. Comprueba que esté separada de la base de desarrollo y de producción, en especial si una prueba usa `RefreshDatabase`. Para estos flujos, consulta `ClinicalRuleEvaluatorTest`, `ClinicalSupportTest` y `LabelPrintingServiceTest`.
- Estos cambios usan las migraciones `2026_11_30_000001_add_capture_to_solicitud_inputs.php` y `2026_11_30_000002_create_label_reprint_requests_table.php`. Son independientes. La de reimpresiones depende de que ya exista `label_prints`. Si se restaura una base anterior, vuelve a verificar el estado de ambas.
- La rama local revisada es `API`. Al redactar esta ficha había cambios locales sin commit, incluidos archivos nuevos del flujo de mL y reimpresión. Si vas a entregar el proyecto a otro agente, comparte también esos cambios o indica el commit donde quedaron integrados. Consulta `git status --short` antes de editar o desplegar.
- Comparte código y datos sintéticos. Las credenciales, claves, archivos de entorno, respaldos de producción y registros reales de pacientes deben quedar fuera del material de traspaso.

## Referencias dentro del repositorio

- `docs/clinical-support.md` y `docs/agent-center.md` para el diseño y configuración del soporte clínico y los agentes.
- `docs/quotation-pricing.md` y `docs/automatic-purchase-orders.md` para cotizaciones, precios y compras.
- `docs/deployment-vps.md` para la configuración documentada del despliegue. Confirma la rama y el mecanismo que use el servidor antes de seguir esa guía.
- Parte de la documentación describe entregas anteriores. Cuando discrepe con esta ficha, contrasta los controladores, las pruebas, la configuración de la base y la rama que se ejecuta.
