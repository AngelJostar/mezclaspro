# Solicitudes de vínculo entre Farmasoma y MezclasPro

Farmasoma guarda las solicitudes y los vínculos activos. Un **Super Administrador de Farmasoma** propone la pareja de cuentas. Solo la persona titular de la cuenta de **MezclasPro** puede aceptar o rechazar desde su sesión. La aceptación crea el vínculo que usan las órdenes de compra y la consulta de proveedores.

## Flujo en ambas aplicaciones

1. **Enviar en Farmasoma.** En **Usuarios y roles → Vínculo MezclasPro**, el administrador abre la cuenta compradora, selecciona un usuario elegible del directorio de MezclasPro y revisa las dos identidades antes de pulsar **Enviar solicitud**. Farmasoma guarda la solicitud en **Pendiente** y muestra el nombre de ambas cuentas, la fecha de vencimiento y la opción **Cancelar solicitud**. Cada pareja se identifica por sus IDs de usuario dentro del entorno.
2. **Consultar en MezclasPro.** En **Mi cuenta → Vínculos con Farmasoma**, el servidor de MezclasPro consulta las solicitudes de la identidad autenticada. La persona ve la cuenta de Farmasoma que se propone vincular, quién envió la solicitud y cuándo vence. La bandeja ofrece **Aceptar vínculo** y **Rechazar solicitud**. Se puede mostrar un aviso dentro de MezclasPro que lleve a esa bandeja.
3. **Aceptar en MezclasPro.** La confirmación indica que sus órdenes se registrarán a nombre de la cuenta compradora mostrada. MezclasPro valida la sesión, el destinatario y la elegibilidad actual. Farmasoma valida la decisión recibida y los permisos de la cuenta compradora. Si todas las comprobaciones pasan, Farmasoma crea el vínculo activo y marca la solicitud como **Aceptada** en la misma transacción. MezclasPro muestra la confirmación después de recibir el resultado de Farmasoma.
4. **Rechazar en MezclasPro.** La persona confirma el rechazo. Farmasoma registra **Rechazada** y libera la reserva de ambas cuentas. El administrador ve el resultado en Usuarios y roles y puede crear una nueva solicitud.
5. **Cancelar o dejar vencer.** El Super Administrador puede cancelar una solicitud pendiente desde Farmasoma. La vigencia propuesta es de **72 horas** desde el envío. Una cancelación o un vencimiento impiden aceptar esa solicitud y liberan las dos cuentas para un nuevo intento.

## Estados de la solicitud

| Estado | Entrada | Efecto |
| --- | --- | --- |
| Pendiente | El Super Administrador envía una solicitud válida. | Reserva ambas cuentas. Aún se requiere la decisión del titular. |
| Aceptada | El titular acepta y las comprobaciones finales pasan. | Se crea un vínculo activo para órdenes y proveedores. |
| Rechazada | El titular rechaza una solicitud pendiente. | Se cierra la solicitud y se libera la reserva. |
| Cancelada | Un Super Administrador cancela una solicitud pendiente. | Se cierra la solicitud y se libera la reserva. |
| Vencida | Se alcanza la fecha de vencimiento mientras sigue pendiente. | Se cierra la solicitud y se libera la reserva. |

Los cuatro estados finales conservan el historial. Para intentar de nuevo tras un rechazo, una cancelación o un vencimiento, Farmasoma emite una nueva solicitud con su propio identificador.

## Permisos y comprobaciones

| Operación | Quién puede hacerla | Validación |
| --- | --- | --- |
| Consultar el directorio y enviar | Super Administrador activo de Farmasoma | El comprador de Farmasoma existe, está activo y tiene permiso de **Nueva OC**. El usuario de MezclasPro existe, está activo, tiene rol **Admin** y su puesto actual en Personal es **Responsable sanitario**. |
| Consultar solicitudes | Super Administrador de Farmasoma o titular autenticado en MezclasPro | En Farmasoma se consulta desde la ficha del comprador. En MezclasPro, el servidor filtra por el ID de la sesión y devuelve solo las solicitudes del titular. |
| Aceptar | Titular destinatario, con sesión activa en MezclasPro | Coincide con el destinatario por ID. Se vuelven a comprobar el rol y el puesto en MezclasPro, el permiso de compra en Farmasoma, la vigencia y la disponibilidad de ambas cuentas. |
| Rechazar | Titular destinatario, con sesión activa en MezclasPro | Coincide con el destinatario por ID y la solicitud sigue vigente. Puede rechazar aunque su rol o puesto haya cambiado después del envío. |
| Cancelar | Super Administrador activo de Farmasoma | Solo se puede cancelar mientras la solicitud esté pendiente y vigente. |

Cada ID puede participar en **un vínculo activo o una solicitud pendiente** por entorno. Al enviar, si ya existe una solicitud vigente para la misma pareja, se muestra la existente. Si cualquiera de las cuentas está vinculada o reservada para una persona distinta, la pantalla indica qué cuenta tiene el conflicto. Una propuesta tampoco puede cambiar el destinatario ni sustituir un vínculo activo existente.

Si alguna cuenta pierde sus permisos durante el plazo, se explica por qué se bloqueó la aceptación. La solicitud queda pendiente hasta que se recupere la elegibilidad, el titular la rechace, el administrador la cancele o se venza. Los permisos se vuelven a comprobar también al usar el vínculo para una orden o para consultar proveedores.

## Datos, comunicación y concurrencia

- **Farmasoma.** Agrega una tabla de solicitudes con UUID, los dos IDs de cuenta, el ID del administrador solicitante, el estado, las fechas de creación, vencimiento y resolución, y la identidad de quien resolvió. Conserva `mezclas_purchase_order_buyers` para los vínculos activos y referencia desde cada vínculo la solicitud aceptada que lo originó.
- **Bandeja.** MezclasPro consulta a Farmasoma desde su servidor, usando el usuario de la sesión web para solicitar los registros que le corresponden. Farmasoma responde con la identidad de la cuenta compradora, el nombre del solicitante, el estado y la vigencia. Ninguna pantalla necesita exponer la credencial de integración.
- **Decisión.** En el navegador, aceptar y rechazar son acciones `POST` con sesión y protección CSRF de MezclasPro. El servidor obtiene el ID del titular desde esa sesión. Para enviar la decisión a Farmasoma, MezclasPro firma el UUID, el ID del titular, la acción, el destino y una vigencia corta con una clave privada reservada a su servidor. Farmasoma valida la firma con la clave pública de MezclasPro. El token actual de catálogos y órdenes queda fuera de la autorización para aceptar o rechazar.
- **Unicidad.** En MySQL, las solicitudes pendientes reservan el ID de MezclasPro y el ID de Farmasoma con índices únicos sobre columnas anulables que se liberan al pasar a un estado final. Los vínculos activos conservan la unicidad por ambos IDs. Al enviar o resolver, Farmasoma toma bloqueos por ID de cuenta en un orden fijo antes de comprobar reservas y vínculos. Para resolver también bloquea la solicitud y verifica su vigencia y estado. Al aceptar, inserta el vínculo activo, libera la reserva y actualiza el estado en una sola transacción. Si una escritura falla, la transacción revierte todos esos cambios.
- **Vencimientos y reintentos.** Farmasoma comprueba la fecha de vencimiento al consultar, enviar y resolver, y puede cerrar solicitudes vencidas con una tarea programada. Un reenvío de la misma decisión devuelve el resultado registrado sin crear otro vínculo. Una decisión distinta después de la resolución devuelve el estado final para actualizar la pantalla. Si Farmasoma no responde, MezclasPro muestra que la decisión no se pudo confirmar y permite consultar el estado o volver a intentar.
- **Auditoría.** Farmasoma registra quién envió, aceptó, rechazó o canceló, los IDs implicados, el momento, el UUID y el resultado. Registra el vencimiento como acción del sistema. La auditoría conserva el historial para investigar una asignación incorrecta sin guardar tokens ni firmas.

## Desvincular desde Farmasoma

### Interfaz y permisos

1. Un **Super Administrador activo de Farmasoma** abre **Usuarios y roles → Vínculo MezclasPro**. Si la cuenta tiene un vínculo activo, la ficha muestra las dos cuentas y la acción **Desvincular**. El servidor comprueba de nuevo el permiso al confirmar, incluso si la pantalla sigue abierta desde antes de un cambio de rol.
2. La acción abre una confirmación con el nombre, usuario o correo de ambas cuentas y sus IDs. El administrador escribe un **motivo obligatorio** de hasta 500 caracteres y elige entre **Volver** y **Confirmar desvinculación**. El servidor recorta espacios al inicio y al final y rechaza un motivo vacío. El mensaje explica que el vínculo dejará de autorizar nuevas órdenes y que las órdenes ya registradas continuarán su trámite en Farmasoma. El botón **Volver** cierra la confirmación sin guardar.
3. Al confirmar, Farmasoma revoca el vínculo y muestra **Sin vínculo activo** con la fecha del último cambio y la opción **Enviar solicitud**. En **Mi cuenta → Vínculos con Farmasoma** de MezclasPro, el titular ve que el vínculo fue revocado y cuándo ocurrió. El motivo queda visible en la auditoría administrativa.

La desvinculación está disponible aunque la cuenta compradora esté inactiva, haya perdido el permiso de **Nueva OC** o el directorio de MezclasPro esté temporalmente inaccesible. Farmasoma puede revocar con los IDs locales ya guardados. La acción requiere sesión de Farmasoma y protección CSRF. Una solicitud pendiente se gestiona con **Cancelar solicitud**.

### Estados y auditoría

| Vista o registro | Estado | Significado |
| --- | --- | --- |
| Vínculo | Activo | Autoriza nuevas órdenes y la consulta de proveedores mientras ambas cuentas cumplan sus permisos. |
| Vínculo | Revocado | Registra el cierre de ese vínculo. Se genera un nuevo ID de vínculo si ambas cuentas vuelven a asociarse mediante una solicitud aceptada. |
| Ficha de Farmasoma | Sin vínculo activo | Indica que la cuenta está disponible para una nueva solicitud si cumple los requisitos y no tiene una solicitud pendiente. |
| Solicitud original | Aceptada | Acredita la aceptación histórica. La fecha y el motivo de revocación se consultan en el registro del vínculo. |

Cada vínculo tiene un identificador inmutable por activación. Si se conserva `mezclas_purchase_order_buyers` como tabla de vínculos vigentes, Farmasoma guarda los datos del vínculo revocado en un historial y retira la fila vigente dentro de la misma transacción. La revocación libera ambos IDs para una nueva solicitud. El histórico contiene el identificador del vínculo, los IDs de las cuentas, la solicitud que lo originó si existe, la fecha de activación y la fecha de revocación.

Farmasoma registra el evento `mezclas_buyer_unlinked` con el ID del Super Administrador tomado de la sesión, el motivo, la fecha, el identificador exacto del vínculo y los IDs de ambas cuentas. La revocación y su auditoría se guardan juntas. Si la transacción falla, la interfaz muestra el error y permite volver a consultar. Un doble clic o un reintento para el mismo vínculo revocado recupera el resultado previo con un solo evento de auditoría.

La confirmación identifica la activación que se mostró al abrir el cuadro. Farmasoma valida que pertenezca a la cuenta de la ficha y bloquea los mismos registros que usan la aceptación y el alta de una orden. Si la pantalla quedó abierta y las cuentas ya tienen otros vínculos, el servidor devuelve el estado actual de la desvinculación solicitada y protege la nueva activación.

### Efecto sobre las órdenes

| Situación al revocar | Comportamiento |
| --- | --- |
| Nueva orden de MezclasPro después de la revocación | Farmasoma bloquea el envío y la consulta de proveedores de ese vínculo. MezclasPro muestra que se necesita un vínculo activo para enviar. |
| Borrador, pendiente de envío o reintento de una orden que Farmasoma todavía no registró | La orden conserva sus datos en MezclasPro y queda detenida para revisión. Si se acepta un nuevo vínculo, la persona revisa la orden, la cuenta compradora y el proveedor antes de enviarla explícitamente con la nueva activación. |
| Orden registrada en Farmasoma, desde su recepción por API hasta el pago o cierre | Farmasoma conserva el folio, el comprador, la empresa, el proveedor, las partidas, el estado y su historial. Las órdenes que estén en trámite siguen con las autorizaciones de Farmasoma. |
| Orden registrada, pero MezclasPro perdió la respuesta | El titular original puede conciliar el envío con un acuse de solo lectura, aunque el vínculo ya esté revocado. Farmasoma coteja el ID de origen, el titular grabado y la huella del envío antes de devolver el folio y el estado. Cuando falten datos suficientes para comprobar la identidad en una orden antigua, el caso pasa a revisión administrativa. |

Cada orden nueva enviada por la integración debe indicar la **activación del vínculo usada al confirmar el envío**. Farmasoma comprueba esa activación dentro de la misma transacción en la que registra la orden. El alta y la revocación comparten el mismo bloqueo. Si se confirma primero el alta, la orden queda registrada y continúa su trámite. Si se confirma primero la revocación, Farmasoma bloquea el alta. Recuperar un acuse histórico verifica la orden original y se limita a devolver el acuse. Una vinculación posterior requiere otra confirmación y genera una activación distinta, incluso entre las mismas cuentas.

## Transición desde los vínculos directos

Antes de activar el flujo en producción, inventaría los vínculos existentes y genera una solicitud para cada pareja que siga siendo elegible. Propongo exigir confirmación también para esos vínculos, porque el registro actual acredita que un administrador los creó. En el corte, conserva la relación anterior como antecedente de la solicitud o de auditoría y deja que solo los vínculos aceptados habiliten nuevas órdenes. Las órdenes históricas conservan su comprador y folio. En el mismo cambio, sustituye el alta directa de la pantalla y del comando `mezclas:link-buyer` por el envío de solicitudes.

## Pruebas de aceptación

| Caso | Resultado esperado |
| --- | --- |
| Se envía a una cuenta elegible y su titular acepta. | Ambas pantallas muestran **Aceptada** y existe un solo vínculo activo. Una orden posterior usa el comprador confirmado. |
| Otra sesión intenta leer o resolver la solicitud con su UUID. | MezclasPro bloquea el acceso y Farmasoma conserva el estado. |
| El titular rechaza, el administrador cancela o se acaba la vigencia. | La solicitud se cierra, se libera la reserva y se puede emitir una nueva. |
| Cualquiera de las cuentas está reservada o vinculada a otra persona. | Farmasoma informa el conflicto y conserva la asignación existente. |
| El titular perdió el puesto o el comprador perdió el permiso antes de aceptar. | Se bloquea la aceptación y la solicitud sigue pendiente hasta que se resuelva por otra vía o vuelva a cumplir los requisitos. |
| Se reintenta el envío o la aceptación tras perderse la respuesta. | Se recupera la solicitud o la decisión original, con un solo vínculo y una sola resolución de auditoría. |
| Aceptación y cancelación o vencimiento llegan al mismo tiempo. | Solo se confirma una resolución válida. Ambas interfaces muestran el resultado registrado por Farmasoma. |
| Un comprador intenta desvincularse con un POST directo o un Super Administrador confirma sin motivo. | Farmasoma bloquea la acción y el vínculo sigue activo. |
| Un Super Administrador vuelve desde el cuadro o reenvía dos veces una confirmación válida. | Volver deja el vínculo activo. Confirmar revoca una sola vez y genera un único evento de auditoría. |
| Una confirmación antigua llega después de que las cuentas se volvieron a vincular. | Farmasoma reconoce la activación anterior y protege el vínculo nuevo. |
| Una orden llega mientras se confirma la desvinculación. | La primera transacción confirmada determina el resultado. La orden queda registrada con su comprador original o queda detenida en MezclasPro. |
| Se reintenta una orden confirmada antes del cierre o se intenta enviar una pendiente con la activación anterior. | La primera recupera su acuse cuando corresponde al mismo titular y contenido. La segunda queda detenida hasta la revisión y el envío explícito bajo una nueva activación. |
