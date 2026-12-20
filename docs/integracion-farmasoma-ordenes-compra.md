# Órdenes de compra de MezclasPro a Farmasoma

Desde **Almacenes → Órdenes de compra → Mis órdenes**, MezclasPro envía a Farmasoma las órdenes de cuentas activas con el rol **Admin** y el puesto actual **Responsable sanitario** en Personal. El puesto actual corresponde al primer puesto registrado en el perfil. Farmasoma registra cada orden bajo la cuenta de compras vinculada. Entra a revisión de Finanzas con estado **Enviada** y recepción **Pendiente**.

Farmasoma conserva el folio de MezclasPro como referencia de integración y asigna un folio como `OC-MP-123`. MezclasPro lo muestra como **Registrada**. Si se pierde la respuesta, **Reintentar** solicita la misma orden y devuelve el folio existente.

## Instalar en Laragon

1. Aplica el parche en Farmasoma. Si es la primera instalación, usa `farmasoma-mezclas-oc-api.patch` y ejecuta las dos migraciones. Si ya aplicaste la versión que solo aceptaba una cuenta, usa `farmasoma-mezclas-oc-vinculos.patch` y ejecuta la migración de vínculos. Laravel registra las migraciones aplicadas.

   ~~~powershell
   Set-Location 'C:\laragon\www\farmasoma_laravel'
   $patchName = if (Test-Path -LiteralPath 'app/Http/Controllers/Integrations/MezclasPurchaseOrderController.php') {
       'farmasoma-mezclas-oc-vinculos.patch'
   } else {
       'farmasoma-mezclas-oc-api.patch'
   }
   $patchPath = Join-Path 'C:\laragon\www\cbta_app\scripts' $patchName
   git apply --check $patchPath
   if ($LASTEXITCODE -ne 0) { throw 'El parche no coincide con los archivos actuales.' }
   git apply $patchPath
   if ($LASTEXITCODE -ne 0) { throw 'No se pudo aplicar el parche.' }
   php artisan migrate --path=database/migrations/2026_12_14_000001_add_mezclas_purchase_order_to_purchase_orders_table.php
   php artisan migrate --path=database/migrations/2026_12_14_000002_create_mezclas_purchase_order_buyers_table.php
   php artisan route:list --path=api/integrations/mezclas/purchase-orders
   ~~~

2. Genera un token para la conexión. Úsalo en los dos archivos .env y guárdalo fuera del repositorio.

   ~~~powershell
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ~~~

3. Configura el token en el .env de **Farmasoma**. Si actualizas la versión de una sola cuenta, retira las variables anteriores `MEZCLAS_PURCHASE_ORDERS_USERNAME` y `MEZCLAS_PURCHASE_ORDERS_BUYER_EMAIL`.

   ~~~dotenv
   MEZCLAS_PURCHASE_ORDERS_TOKEN=TOKEN_GENERADO
   ~~~

4. Agrega o actualiza estas variables en el .env de **MezclasPro**. Usa el mismo token y la URL del servidor Farmasoma. Si existía `PURCHASE_ORDERS_API_USERNAME`, retírala.

   ~~~dotenv
   PURCHASE_ORDERS_API_URL=http://127.0.0.1:8080/api/integrations/mezclas/purchase-orders
   PURCHASE_ORDERS_API_TOKEN=TOKEN_GENERADO
   ~~~

5. Ejecuta `php artisan config:clear` en ambos proyectos. Mantén MezclasPro en el puerto 8000 y levanta Farmasoma en otra terminal.

   ~~~powershell
   Set-Location 'C:\laragon\www\farmasoma_laravel'
   php artisan serve --host=127.0.0.1 --port=8080
   ~~~

   Si MezclasPro sirve los archivos compilados por Vite, ejecuta `npm run build` en `C:\laragon\www\cbta_app` para actualizar el mensaje de confirmación.

## Vincular las cuentas

Para habilitar la pantalla, aplica `scripts/farmasoma-mezclas-oc-usuarios.patch` en Farmasoma después del parche de vínculos. En el .env de Farmasoma, agrega la URL del directorio de MezclasPro y ejecuta `php artisan config:clear` y `php artisan route:clear`. La URL local de ejemplo supone que MezclasPro escucha en el puerto 8082.

~~~dotenv
MEZCLAS_PURCHASE_ORDERS_DIRECTORY_URL=http://127.0.0.1:8082/api/integrations/mezclas/purchase-order-buyers
~~~

Entra como Super Administrador en Farmasoma. En **Usuarios y roles**, abre **Vínculo MezclasPro** junto a la cuenta de compras, elige su usuario y guarda. La pantalla muestra el vínculo actual o quién tiene vinculada cada opción. Las cuentas de Farmasoma deben estar activas y tener el permiso **Nueva OC**. El directorio usa el mismo token de integración.

La terminal también permite vincular por ID de MezclasPro y correo de Farmasoma.

~~~powershell
Set-Location 'C:\laragon\www\farmasoma_laravel'
php artisan mezclas:link-buyer ID_MEZCLAS CORREO_FARMASOMA
~~~

Ejecuta el comando una vez por persona. Farmasoma guarda ambos IDs, así que el vínculo se conserva si alguien cambia su nombre de usuario o correo. Ejecutar el mismo comando con la misma pareja conserva el vínculo existente. Si alguna de las cuentas ya pertenece a otro vínculo, el comando devuelve un error.

## Mostrar los proveedores de Farmasoma

Si Farmasoma todavía carece del endpoint de proveedores, instala primero `scripts/farmasoma-mezclas-oc-proveedores.patch` como parte de los parches de integración. Una vez activo el flujo de vínculos, aplica `scripts/farmasoma-mezclas-proveedores-detalle.patch` en el repositorio de Farmasoma. En MezclasPro, ejecuta la migración `2026_12_15_000001_expand_supplier_phone_on_laboratory_purchase_orders.php` y compila con `npm run build`.

En **Nueva orden**, el selector de las cuentas integradas consulta los proveedores autorizados al comprador vinculado. Al elegir uno, se completan la razón social, el RFC, el contacto, el teléfono, la dirección y los datos bancarios disponibles en Farmasoma. Correo y fax son opcionales porque el catálogo de Farmasoma carece de esos campos. Al guardar se validan el proveedor y el vínculo vigentes y se conserva una copia de los datos en la orden.

## Alta y catálogo de proveedores de Prodifem

El puente importa las fichas registradas por la cuenta de compras de Farmasoma vinculada con Gabriela Cortes. En MezclasPro, **Compras → Proveedores → Importar de Farmasoma** trae el catálogo de esa cuenta. Una ficha local con el mismo RFC se puede vincular y completar con los campos que le falten.

Desde **Alta de proveedor**, guarda la ficha activa para registrarla en MezclasPro y enviarla a Farmasoma bajo el comprador vinculado. Farmasoma la muestra en el directorio de Finanzas y en el selector de proveedores de ese comprador al abrir **Nueva orden**. Si falla el envío, la ficha indica **Alta pendiente en Farmasoma** y permite reenviar. El receptor reutiliza el RFC del comprador para evitar duplicados. Los adjuntos de la ficha se guardan en MezclasPro.

1. En Farmasoma, revisa el vínculo de Gabriela y comprueba que su cuenta tenga los permisos **Nueva OC** y **Alta de Proveedor**. Aplica el parche sobre la versión con solicitudes de vínculo y detalle de proveedores.

   ~~~powershell
   Set-Location 'C:\laragon\www\farmasoma_laravel'
   $supplierPatch = 'C:\laragon\www\cbta_app\scripts\farmasoma-mezclas-alta-proveedores.patch'
   git apply --check $supplierPatch
   if ($LASTEXITCODE -eq 0) { git apply $supplierPatch }
   if ($LASTEXITCODE -ne 0) { throw 'No se pudo aplicar el parche de proveedores.' }
   php artisan migrate --path=database/migrations/2026_12_17_000001_add_mezclas_supplier_details_to_providers.php
   php artisan route:clear
   ~~~

2. En el `.env` de MezclasPro, configura `PURCHASE_ORDERS_SUPPLIER_BUYER_ID` con el ID de Gabriela **en MezclasPro**. El respaldo revisado muestra el vínculo entre `gcortes` (ID `4` de MezclasPro) y su cuenta de compras (ID `5` de Farmasoma), con 28 proveedores en el catálogo. Confirma ambas cuentas en el entorno que vas a activar. La conexión utiliza la URL y el token existentes para órdenes de compra.

   ~~~powershell
   Set-Location 'C:\laragon\www\cbta_app'
   php artisan migrate --path=database/migrations/2026_12_17_000001_add_farmasoma_link_to_suppliers.php
   php artisan config:clear
   php artisan suppliers:import-farmasoma
   ~~~

3. Verifica el catálogo en **Compras → Proveedores**. Con el programador de Laravel en ejecución, la importación se ejecuta cada 15 minutos. La primera importación también se puede lanzar desde el botón del catálogo.

## Habilitar la desvinculación

Primero ejecuta en **MezclasPro** la migración `database/migrations/2026_12_14_000001_add_farmasoma_link_to_laboratory_purchase_orders.php` con `php artisan migrate --path=...`. Luego aplica `scripts/farmasoma-mezclas-oc-desvincular.patch` en **Farmasoma**, ejecuta la migración `database/migrations/2026_12_14_000003_support_mezclas_purchase_order_link_revocation.php` y corre `php artisan route:clear`.

En **Usuarios y roles → Vínculo MezclasPro**, un **Super Administrador** puede abrir **Desvincular** en una cuenta vinculada, indicar el motivo y confirmar. Farmasoma archiva el vínculo y su motivo, libera ambas cuentas y conserva las órdenes ya registradas. El parche agrega la revocación a los vínculos directos actuales. El flujo de solicitudes y su aprobación está documentado en el diseño correspondiente.

Las nuevas órdenes necesitan la activación que MezclasPro recibe al abrir el formulario. Si un envío pendiente conserva la activación revocada o carece de ella, Farmasoma lo deja sin registrar, salvo que pueda devolver el acuse de una orden que ya recibió con el mismo titular y contenido. Para un envío nuevo con cuentas revinculadas, abre otra vez **Nueva orden** y revisa los datos bajo el vínculo vigente.

## Habilitar las solicitudes de confirmación

Aplica `scripts/farmasoma-mezclas-oc-solicitudes.patch` después del parche de desvinculación. Farmasoma necesita la llave pública de MezclasPro para validar las decisiones. Usa los siguientes comandos en el entorno local, después de preparar el par de llaves en el directorio privado de MezclasPro.

~~~powershell
Set-Location 'C:\laragon\www\farmasoma_laravel'
New-Item -ItemType Directory -Force 'storage\app\private' | Out-Null
Copy-Item -LiteralPath 'C:\laragon\www\cbta_app\storage\app\private\mezclas-link-signing.pub.pem' -Destination 'storage\app\private\mezclas-link-signing.pub.pem'
php artisan migrate --path=database/migrations/2026_12_14_000004_create_mezclas_buyer_link_requests_table.php
php artisan optimize:clear
~~~

MezclasPro firma con `storage/app/private/farmasoma-link-signing.pem` y Farmasoma verifica con `storage/app/private/mezclas-link-signing.pub.pem`. En producción prepara un par de llaves propio para ese entorno y configura las rutas con `PURCHASE_ORDERS_LINK_PRIVATE_KEY` en MezclasPro y `MEZCLAS_PURCHASE_ORDERS_LINK_PUBLIC_KEY` en Farmasoma. El token compartido autentica las consultas, mientras la firma de MezclasPro autoriza la aceptación o el rechazo.

En **Usuarios y roles → Vínculo MezclasPro**, usa **Enviar solicitud** para una cuenta libre. Si Farmasoma muestra un vínculo directo ya creado, abre **Solicitar confirmación** y envía la solicitud a su titular. Ese paso revoca el vínculo directo como parte de la misma operación que crea la solicitud pendiente. En MezclasPro, el titular la encuentra en la **campana de notificaciones** o en **Vínculos con Farmasoma** del menú de cuenta. Las nuevas órdenes se habilitan al aceptar y las solicitudes pendientes vencen después de 72 horas.

## Verificar una orden local

1. En Farmasoma, confirma que la empresa, el proveedor y el almacén estén dentro de las asignaciones de la persona vinculada. Usa los RFC de los catálogos de Farmasoma.
2. Inicia sesión con la cuenta vinculada. En **Almacenes → Órdenes de compra → Mis órdenes** de MezclasPro, genera una orden de prueba y comprueba que muestre **Registrada** con folio `OC-MP-…`.
3. En Farmasoma, busca ese folio en **Mis órdenes** y en la bandeja de revisión de Finanzas. Compara la cuenta compradora, empresa, proveedor, almacén, partidas, descuento, IVA y total con MezclasPro.
4. Si queda pendiente, revisa el mensaje y usa **Reintentar** desde la misma orden después de corregir la causa. El folio de origen permite identificar el envío aunque haya fallado la conexión.

Si los catálogos usan nombres de almacén distintos, agrega una equivalencia en el .env de Farmasoma. El primer nivel es el RFC de la empresa y cada entrada vincula el nombre de MezclasPro con el nombre autorizado de Farmasoma.

~~~dotenv
MEZCLAS_PURCHASE_ORDERS_WAREHOUSES='{"RFC_EMPRESA":{"Almacén Mezclas":"Almacén Farmasoma"}}'
~~~

Farmasoma admite hasta dos decimales en cantidades. Una partida que requiera más precisión queda rechazada para evitar cambiar su cantidad o total. El PDF de Farmasoma usa los importes transmitidos. La integración cubre el alta de la orden. La aprobación y el pago se gestionan en Farmasoma.

Para producción, usa una URL HTTPS de Farmasoma y un token propio de ese entorno. Antes de activar el envío, verifica allí las asignaciones de la compradora, la correspondencia de catálogos y el acceso a la bandeja de Finanzas.
