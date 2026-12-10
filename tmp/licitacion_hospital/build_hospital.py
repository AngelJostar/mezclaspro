from pathlib import Path
import ast, hashlib, json
import xml.etree.ElementTree as ET
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

ROOT=Path('C:/laragon/www/mezclaspro')
WORK=ROOT/'tmp/licitacion_hospital'
OUT=ROOT/'output/documentos/Expediente-tecnico-Prodifem/Propuesta-hospitalaria-PROMESA-Prodifem.docx'
REF=ROOT/'output/documentos/Expediente-tecnico-Prodifem/01-Propuesta-tecnica-y-matriz-de-cumplimiento.docx'
WORK.mkdir(parents=True,exist_ok=True)
ref_hash=hashlib.sha256(REF.read_bytes()).hexdigest()
# Reuse the existing document's layout and the original table formatting helpers.
tree=ast.parse((ROOT/'tmp/licitacion/build_bid.py').read_text(encoding='utf8'))
helpers=ast.Module(body=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name in ['field','add_table','para','clean']],type_ignores=[])
exec(compile(helpers,'retained_formatting','exec'))
d=Document(REF)
for el in list(d.element.body):
    if el.tag != qn('w:sectPr'): d.element.body.remove(el)
d.sections[0].header.paragraphs[0].text='PROMESA PRODIFEM    |    Operación y administración hospitalaria'
d.sections[0].header.paragraphs[0].runs[0].font.size=Pt(8)
d.core_properties.title='Propuesta técnica para la operación hospitalaria y sus reportes administrativos'
d.core_properties.subject='Portal hospitalario aplicación móvil y rastreo de mezclas'
d.core_properties.author='Prodifem'
d.core_properties.keywords='Hospital Institución Solicitudes Conciliación Reportes Aplicación móvil Rastreo'
d.core_properties.comments=''
def p(s): return para(d,s)
def h(s,level=1): return para(d,s,'Heading '+str(level))
def t(headers,rows,widths): return add_table(d,headers,rows,widths)

para(d,'Propuesta técnica para la operación hospitalaria y sus reportes administrativos','Title')
p('PROMESA Prodifem')
p('Portal hospitalario aplicación móvil y servicio de rastreo de mezclas')
p('Participante: Prodifem · Entidad convocante: [PENDIENTE]')
p('Número del evento: [PENDIENTE] · Numeral aplicable: [PENDIENTE]')
p('Versión 2 · 9 de diciembre de 2026')
h('1 Objeto y alcance de la propuesta')
p('Prodifem presenta una solución para que el hospital registre sus solicitudes de mezclas, consulte su avance, dé seguimiento a las entregas y reúna la información necesaria para conciliar remisiones y revisar su facturación. El portal permite relacionar la atención de cada solicitud con los documentos y movimientos administrativos que le corresponden. La aplicación móvil facilita la consulta y la captura autorizada, y el servicio de rastreo permite conocer el estado de una entrega y la última ubicación disponible de su traslado.')
p('La propuesta se dirige al personal hospitalario que solicita, recibe, verifica y administra el servicio de mezclas, así como a las instituciones que supervisan varias unidades. Su alcance comprende las categorías oncológica, nutricional y antibiótica que estén habilitadas para cada hospital. Los datos del paciente se utilizan para identificar la solicitud y sus documentos, de acuerdo con los permisos asignados al usuario.')
p('El resultado esperado es que el hospital disponga de información vinculada y verificable para responder cuatro preguntas: qué solicitó, qué seguimiento tiene la entrega, qué remisiones están sujetas a revisión y qué importes y referencias de facturación se encuentran registrados. La consulta institucional reúne la actividad de los hospitales vinculados y permite revisar una unidad específica sin perder su identificación.')
p('La descripción funcional, los ejemplos de código y los escenarios de aceptación de este documento se refieren al servicio hospitalario. El número de evento, el numeral de evaluación y los formatos de presentación se incorporarán a los campos pendientes cuando se definan las bases. Los plazos, precios y niveles de servicio se formalizarán en la oferta y el contrato correspondientes.')
h('2 Usuarios y alcance de la información')
t(['Perfil','Operación prevista','Información disponible'],[
['Usuario del hospital','Captura y consulta de solicitudes; revisión de conciliaciones y envío de observaciones, según autorización.','Registros del hospital al que está asociado.'],
['Personal administrativo del hospital','Revisión de remisiones, importes, conciliaciones y referencias de facturación.','Información administrativa autorizada de su hospital.'],
['Usuario de institución','Consulta consolidada y filtro por hospital. Acceso de consulta.','Hospitales que mantienen una relación vigente con su institución.'],
['Usuario móvil del hospital','Consulta de solicitudes, cotizaciones, avisos y entregas; captura móvil habilitada.','Hospital vinculado a la cuenta y servicios habilitados.'],
],[1.45,2.75,2.6])
p('Los perfiles describen responsabilidades de uso. La configuración final identificará las cuentas y permisos necesarios para cada función. El servidor determina los hospitales que puede consultar una persona y verifica nuevamente esa pertenencia al abrir un detalle o descargar un reporte. Cambiar un identificador en la dirección de una página no debe permitir acceder a otra unidad.')
p('El usuario de institución conserva la identificación de cada hospital en los resultados. Puede consultar solicitudes, intercambios de conciliación, registros de facturación y los pagos registrados que estén disponibles para sus hospitales. La selección de una unidad limita la consulta a esa unidad; la selección de todas reúne únicamente los hospitales relacionados. La consolidación institucional descrita corresponde al portal web. El acceso móvil hospitalario se valida contra el hospital asociado a la cuenta.')
h('3 Recorrido operativo del hospital')
t(['Etapa','Acción del hospital','Resultado consultable'],[
['Solicitud','Registrar la categoría, los datos requeridos y las observaciones o documentos permitidos.','Identificación de la solicitud, fecha y contenido registrado.'],
['Seguimiento','Consultar el detalle y el estado disponible.','Situación de la solicitud y mezclas relacionadas.'],
['Entrega','Abrir el seguimiento del envío dirigido a su hospital.','Folio de entrega, fecha, estado y ubicación disponible.'],
['Conciliación','Revisar el periodo recibido, sus remisiones e importes.','Respuesta, observaciones y reporte del intercambio.'],
['Administración','Consultar facturación y registros administrativos habilitados.','Relación entre remisión, importe y referencias de factura o pago.'],
],[1.05,2.8,2.95])
h('3 1 Registro de solicitudes',2)
p('El hospital utiliza la categoría habilitada para registrar la necesidad del servicio. Los formularios recaban la información correspondiente a la solicitud y al paciente, así como los datos de entrega y las observaciones que procedan. En una solicitud oncológica o antibiótica se identifica el medicamento y los datos de la mezcla requeridos por el formulario; en una solicitud nutricional se registran los componentes y valores prescritos que el formulario solicita. La captura debe reproducir la indicación autorizada por el profesional responsable.')
p('La validación comprueba campos obligatorios, tipos de dato, referencias del catálogo y pertenencia al hospital. Cuando la captura genera una solicitud de cotización, el catálogo y las condiciones comerciales se obtienen de la relación asignada al hospital. El usuario hospitalario no modifica los precios asignados a través del servicio de captura móvil. El formulario muestra errores de validación para que se corrija la información antes de completar el envío.')
p('La captura móvil de solicitudes de cotización admite partidas y documentos permitidos. El servicio revisado acepta imágenes o PDF con un límite de 5 MB por archivo en las rutas de adjuntos descritas. La entrega de la solución deberá comprobar esos límites en los dispositivos acordados y presentar un mensaje comprensible cuando el archivo no cumpla las condiciones. Los tipos y campos de cada formulario se fijarán en el catálogo de datos de la implementación.')
h('3 2 Consulta de solicitudes y cotizaciones',2)
p('Las bandejas permiten abrir los registros del hospital y consultar su identificación, categoría, fecha y estado. Cuando existe una relación entre cotización y solicitud, se conserva la referencia para facilitar la revisión administrativa. La consulta móvil de cotizaciones excluye los borradores y muestra el folio, categoría, estado e importe registrados. Los documentos disponibles se consultan con la autorización correspondiente.')
p('El detalle de una solicitud puede mostrar las mezclas relacionadas y su estado, así como la fecha de entrega disponible para la categoría. Esta información permite al hospital revisar el avance del servicio y organizar su recepción. La lectura de un estado debe respetar su significado: una solicitud registrada, una entrega en ruta y una entrega confirmada representan hechos distintos.')
h('3 3 Información para recibir las mezclas',2)
p('El hospital puede utilizar el seguimiento de entrega para identificar el envío que le corresponde, consultar la fecha programada, el estado y las mezclas relacionadas. La confirmación registrada aporta la fecha de entrega y las observaciones disponibles. El personal receptor contrasta la información de la entrega con los documentos que recibe y canaliza cualquier diferencia por los medios de atención establecidos.')
p('La relación de mezclas mostrada por el servicio de rastreo se determina con los registros asociados al hospital y a la fecha de entrega. En la aceptación deberá comprobarse la correspondencia para los casos en que existan varios envíos al mismo hospital durante un día. La identificación de un envío y su relación documental deberán permitir que el hospital distinga cada entrega sin confundirla con otra.')
h('4 Aplicación móvil para el hospital')
p('La aplicación móvil es un canal de acceso al mismo servicio hospitalario. Se comunica con una API autenticada y utiliza la información autorizada de la cuenta. El servidor valida el acceso, la vinculación del hospital, los servicios habilitados y los datos enviados; las decisiones de autorización no dependen únicamente de que la aplicación muestre un botón.')
t(['Función móvil','Uso del hospital','Condición de operación'],[
['Inicio','Consultar el hospital asociado y los contadores de solicitudes pendientes disponibles.','Cuenta activa y hospital habilitado.'],
['Catálogo y captura','Consultar productos habilitados y enviar solicitudes de cotización con la información admitida.','Servicio habilitado, catálogo asignado y validación del formulario.'],
['Cotizaciones','Consultar folio, categoría, estado, importe y detalle disponible.','Cotización visible para su hospital.'],
['Solicitudes','Consultar pedidos y mezclas relacionadas.','Pertenencia al hospital y datos registrados.'],
['Avisos','Consultar las notificaciones que el servicio asocia a la cuenta.','Sincronización de la aplicación con el servidor.'],
['Rastreo','Consultar entregas, estado, mapa y última ubicación disponible.','Entrega visible para el hospital y datos de seguimiento disponibles.'],
],[1.25,2.9,2.65])
p('El acceso móvil utiliza un token de sesión. En dispositivos nativos, el código de referencia emplea almacenamiento seguro para la sesión; su alternativa de ejecución web tiene condiciones de almacenamiento distintas y deberá revisarse como un canal separado. El cierre de sesión y la revocación se comprobarán durante la puesta en servicio. La dirección del servidor y las conexiones seguras se configurarán para el ambiente contratado.')
p('El servicio necesita conectividad para enviar información y actualizar resultados. La consulta de avisos dentro de la aplicación está incluida en la descripción funcional; las notificaciones del sistema operativo, la operación sin conexión y la distribución mediante tiendas se definirán expresamente en las condiciones de entrega. Se acordarán sistemas operativos y versiones de dispositivo compatibles, procedimiento de instalación y soporte a usuarios.')
h('5 Servicio de rastreo de mezclas')
h('5 1 Información que recibe el hospital',2)
p('El servicio presenta las entregas que corresponden al hospital autenticado. Cada registro incorpora un folio de entrega, hospital destinatario, fecha, identificación del recorrido y estado. El detalle reúne el destino geográfico disponible, la última ubicación registrada, puntos recientes del trayecto, datos de contacto del mensajero cuando existen, observaciones y relación de mezclas asociadas.')
t(['Dato','Interpretación para el hospital'],[
['Programada','Existe una entrega registrada para la fecha indicada.'],
['En ruta','Hay un recorrido activo asociado a la entrega.'],
['Entregada','Existe una confirmación de entrega y su fecha registrada.'],
['Ubicación y hora de registro','Último punto recibido; permite valorar qué tan reciente es la información.'],
['Trayecto disponible','Hasta 100 puntos recientes del recorrido en el detalle revisado.'],
['Mezclas relacionadas','Referencias de solicitudes y mezclas obtenidas para el hospital y fecha de entrega.'],
],[1.8,5.0])
h('5 2 Actualización y vigencia de la ubicación',2)
p('El dispositivo que aporta la ubicación necesita autorización de geolocalización, señal suficiente y conexión. La implementación móvil solicita actualizaciones durante el uso de la aplicación, con parámetros de 30 segundos y 25 metros. Son parámetros solicitados al dispositivo; la frecuencia observada depende del sistema operativo, la señal y la conectividad. No constituyen una garantía de actualización permanente con la aplicación cerrada.')
p('El servicio identifica una ubicación como no vigente cuando han transcurrido más de cinco minutos desde su registro, cuando termina el recorrido o cuando la entrega está confirmada. La interfaz debe mostrar la hora del último dato y su condición para que el hospital no confunda una posición anterior con una ubicación actual. Si no existe un punto registrado, el seguimiento debe comunicar la ausencia de ubicación.')
p('El campo de llegada estimada no tiene un cálculo implementado en la respuesta revisada. Por ello, el alcance ofrece el estado de entrega y la última ubicación disponible. Cualquier predicción de hora de llegada, geocerca o alarma adicional requerirá una definición funcional y validación específicas. El seguimiento geográfico tampoco acredita por sí solo condiciones de temperatura o conservación; esas evidencias requieren el servicio e instrumentos que se contraten para ese fin.')
h('5 3 Evidencia de entrega y consulta posterior',2)
p('El historial de seguimiento permite distinguir los eventos disponibles de programación, recorrido y entrega. El hospital consulta la fecha de confirmación y las observaciones registradas para revisar la atención recibida. La aceptación deberá demostrar que la ubicación utilizada corresponde a la fecha del envío y que la cuenta de un hospital no puede abrir entregas de otra unidad.')
h('6 Conciliaciones del hospital')
h('6 1 Recepción y revisión del periodo',2)
p('El hospital consulta los periodos de conciliación que le hayan sido enviados. Cada periodo identifica al hospital, las fechas que comprende, el remitente y las remisiones incluidas. La pantalla presenta el folio, fecha de envío, monto del periodo, número de mezclas, cantidades conciliables y no conciliables, estado, observaciones y acceso al reporte. El detalle permite revisar la composición del importe.')
p('Cuando una institución agrupa varios hospitales, cada hospital debe recibir exclusivamente el periodo que contiene sus propias remisiones. Solo se contemplan periodos con remisiones. La institución puede consultar los intercambios de sus hospitales y distinguir los enviados por Prodifem de las respuestas o envíos hospitalarios. La consulta consolidada conserva el nombre del hospital y la dirección del intercambio.')
h('6 2 Respuesta y solicitud de cambios',2)
p('El usuario hospitalario autorizado revisa las partidas y registra su respuesta. Cuando señala una partida como no conciliable debe indicar el motivo exigido por el formulario. También puede solicitar cambios con una observación por la remisión correspondiente. La respuesta se vincula al periodo de origen y conserva la información necesaria para identificar quién la envió y sobre qué contenido se realizó la revisión.')
p('Las solicitudes de cambio quedan sujetas a revisión y autorización por Prodifem. El envío de una observación no equivale a la aprobación automática del ajuste. El hospital consulta el estado y las observaciones disponibles para dar seguimiento al asunto. La cuenta institucional de consulta puede revisar esa información sin aceptar periodos ni generar cambios en nombre de los hospitales.')
p('El servicio utiliza una clave de envío y una referencia de versión para controlar reintentos y detectar que el contenido de una conciliación haya cambiado durante su revisión. Si se intenta responder sobre una versión desactualizada, debe solicitarse que el usuario vuelva a abrir el detalle. Este control busca evitar respuestas duplicadas o basadas en información anterior.')
h('6 3 Reporte descargable y notificaciones',2)
p('El hospital puede descargar el reporte de una conciliación en Excel. La descarga corresponde al contenido conservado en ese intercambio, por lo que permite revisar lo que se envió o respondió y conservar su relación con el folio. La autorización se vuelve a comprobar al descargar el archivo; la disponibilidad del enlace no sustituye la validación de pertenencia.')
p('Como servicio de seguimiento, puede habilitarse la recepción periódica de conciliaciones con las remisiones del mes anterior y avisos por correo al hospital y a su institución. La periodicidad, destinatarios y habilitación de avisos se acordarán en la configuración del servicio. La recepción efectiva de correo depende de los datos de contacto y del transporte configurado; el periodo consultable y su registro de envío deben permitir comprobar el intercambio aun cuando un aviso no sea recibido.')
h('7 Reportes para la administración hospitalaria')
p('Los reportes permiten relacionar la solicitud y la entrega con su documentación administrativa. Su utilidad depende de conservar el hospital, el periodo de referencia y el significado de cada importe o estado. El catálogo siguiente distingue las vistas de consulta de las descargas identificadas; no presume que todas las pantallas cuenten con los mismos filtros o formatos de exportación.')
t(['Reporte o consulta','Contenido principal','Finalidad y salida'],[
['Solicitudes y mezclas','Folio, categoría, fechas, paciente y estado, según el listado habilitado.','Seguimiento de demanda y atención. Consulta y exportación en las rutas autorizadas.'],
['Cotizaciones','Folio, categoría, fecha, estado, partidas e importe.','Revisión comercial del servicio solicitado. Consulta y documento disponible para el perfil.'],
['Entregas y rastreo','Folio de entrega, fecha, estado, ubicación registrada y mezclas relacionadas.','Coordinación de recepción y seguimiento. Consulta de la entrega.'],
['Conciliaciones','Folio, hospital, remitente, periodo, importe, mezclas, estado y observaciones.','Revisión de remisiones e identificación de diferencias. Consulta y descarga Excel por intercambio.'],
['Facturación por remisión','Paciente, médico, fecha, cantidad, unidad, descripción, precios e identificadores de factura.','Cotejo documental y soporte al control de cuentas del hospital. Consulta.'],
['Actividad institucional','Hospital y cantidades de solicitudes por categoría e intercambios de conciliación.','Supervisión de unidades vinculadas. Consulta consolidada o por hospital.'],
['Pagos registrados en consulta institucional','Hospital, fecha, referencia, importe, estado, fecha de revisión y observaciones.','Seguimiento administrativo de los pagos registrados de hospitales vinculados. Consulta institucional.'],
],[1.35,2.75,2.7])
h('7 1 Reporte de conciliación',2)
p('El reporte de conciliación sirve para comprobar qué remisiones integran un intercambio y cuáles fueron sus importes y decisiones registradas. Deben distinguirse el monto total del periodo y el monto correspondiente a partidas conciliables. Los conteos de mezclas y los importes monetarios tienen unidades distintas y se presentan por separado. Las observaciones explican las diferencias reportadas por el hospital.')
p('La revisión administrativa conserva una referencia al folio descargado, la fecha del intercambio y el hospital. Para reconstruir una revisión, se consulta el envío original y la respuesta relacionada. No deben sumarse ambos como si representaran dos consumos independientes: son versiones o intercambios de la misma revisión, según su vínculo de origen.')
h('7 2 Consulta de facturación',2)
p('La vista hospitalaria de facturación relaciona el número de remisión con nombre del médico y paciente, fecha, cantidades, unidades, descripción, precio unitario y total con IVA incluido, condición conciliable, UUID de factura, folio interno y fecha de facturación cuando esos datos están registrados. Esta relación facilita el cotejo de documentos y la identificación de información faltante.')
p('Los renglones sin dato de factura deben conservarse claramente identificados como tales. La presencia de un UUID o de una referencia registrada permite consultar el dato asociado; no acredita por sí sola el timbrado o la vigencia fiscal del comprobante. La revisión documental y los mecanismos adicionales de validación que requiera el hospital se acordarán con los responsables administrativos.')
h('7 3 Pagos y consolidación institucional',2)
p('La consulta institucional de pagos presenta los registros relacionados con las cuentas de sus hospitales. Distingue los estados pendiente de validación, aprobado y rechazado. La fecha de pago y la fecha de revisión se muestran como hechos diferentes. La institución puede utilizar la referencia, el importe y las observaciones para dar seguimiento a los registros con la administración del hospital correspondiente.')
p('El resumen institucional de actividad cuenta solicitudes por categoría y los intercambios de conciliación por hospital, incluyendo unidades sin operaciones. Es un resumen de registros dentro del alcance consultado. No debe interpretarse como una medición de pacientes únicos, tratamientos aplicados, consumo clínico efectivo o ingresos cobrados. Cualquier indicador adicional deberá tener una definición de población, fecha de corte, unidad y fórmula antes de incorporarse a la aceptación.')
h('7 4 Criterios de consistencia de los reportes',2)
p('El hospital debe poder cotejar un dato de resumen con su detalle y documento de origen. La propuesta de aceptación verificará pertenencia al hospital, fechas, conteos, sumas, impuestos registrados y relación entre remisión y conciliación. Los filtros solo se aplican cuando están disponibles en la vista correspondiente; un reporte exportado debe conservar el alcance autorizado y el contenido de origen que declara.')
p('Las fechas de solicitud, entrega, remisión, envío de conciliación y factura representan eventos distintos. La especificación de cada reporte deberá indicar cuál utiliza para ordenar o seleccionar registros. Los criterios de redondeo, moneda y zona horaria se acordarán antes de aprobar las muestras. La ausencia de un dato debe mostrarse como ausencia y no convertirse en una fecha o importe ficticio.')
h('8 Servicios de análisis para usuarios hospitalarios autorizados')
p('El servicio puede habilitar un comparativo de nutriciones por paciente para los usuarios que cuenten con autorización. El usuario proporciona los datos de identificación requeridos y consulta un análisis de los registros nutricionales asociados, con una tabla comparativa por día y nutrientes y un PDF descargable. La revisión considera los datos de peso y concentraciones que existan en los registros y permite observar sus variaciones.')
p('El reporte compara nutriciones registradas o enviadas; esos registros no demuestran por sí solos que una fórmula haya sido administrada al paciente. La identificación debe validarse para evitar mezclar homónimos y las comparaciones deben respetar unidades, fechas y datos faltantes. El uso clínico requiere interpretación del profesional responsable. La habilitación para cada perfil, hospitales consultables y contenido final del PDF se verificará antes de ofrecerlo a los usuarios del hospital.')
p('La recepción periódica de conciliaciones y el comparativo nutricional se describen como servicios aplicables al hospital. Su contratación debe fijar qué usuarios los reciben, qué información pueden consultar y qué documentos se entregan. La administración hospitalaria puede emplear sus resultados para seguimiento y revisión dentro de esos permisos.')
h('9 Características técnicas del servicio hospitalario')
p('El portal web utiliza una aplicación de servidor con Laravel y servicios de consulta y validación. La aplicación móvil de referencia utiliza React Native, Expo y TypeScript y se comunica mediante API con respuestas JSON. Los registros se relacionan mediante identificadores de hospital, solicitud, mezcla, entrega, remisión e intercambio de conciliación, según el flujo. Esta estructura permite mantener la relación entre las consultas del hospital y los documentos administrativos.')
t(['Control','Aplicación al hospital','Comprobación requerida'],[
['Identidad y sesión','Ingreso autenticado; cuenta y hospital habilitados; token en la aplicación móvil.','Ingreso válido, rechazo de cuenta bloqueada y cierre de sesión.'],
['Separación por hospital','Restricción de listados, detalles, archivos y entregas.','Intentos de acceso con identificadores de otro hospital.'],
['Consulta institucional','Obtención de hospitales vinculados y aplicación del filtro autorizado.','Cambio de filtro y retiro de la relación institucional.'],
['Validación de captura','Campos, tipos, catálogo asignado y límites de adjuntos.','Datos válidos, incompletos y archivos rechazados.'],
['Consistencia de conciliación','Contenido conservado, referencia de versión y clave de envío.','Reintento y respuesta sobre contenido modificado.'],
['Vigencia del rastreo','Hora del punto geográfico y señal de ubicación no vigente.','Sin ubicación, dato reciente, dato anterior y entrega confirmada.'],
],[1.45,2.8,2.55])
p('Los datos personales y los archivos se consultan bajo autorización. Las pruebas de entrega deberán revisar también el acceso directo a descargas y la información que aparece en dispositivos compartidos. El hospital designará responsables para altas, bajas y cambios de usuarios, así como para el tratamiento de documentos descargados. Los periodos de conservación, respaldo y recuperación del servicio se fijarán de manera expresa en la contratación.')
h('10 Implantación y entregables hospitalarios')
p('La implantación inicia con la relación de hospitales e instituciones, sus usuarios, las categorías habilitadas, los catálogos y datos de contacto. Después se configura el acceso web y móvil y se preparan ejemplos de solicitudes, entregas y conciliaciones para la revisión conjunta. El hospital valida formularios, reportes y permisos con sus responsables operativos y administrativos.')
t(['Entregable','Contenido verificable'],[
['Configuración del hospital','Unidades, relaciones institucionales, cuentas, permisos, categorías y servicios acordados.'],
['Portal y aplicación móvil','Accesos, procedimiento de instalación o ingreso y funciones habilitadas para el hospital.'],
['Catálogo de reportes','Campos, significado de fechas, filtros disponibles, formatos y muestras aprobadas.'],
['Servicio de rastreo','Consulta de entregas, mapa y condiciones de actualización, vigencia y confirmación.'],
['Guías de uso','Solicitudes, consulta, recepción, conciliaciones y revisión administrativa.'],
['Capacitación a usuarios','Sesiones para los perfiles hospitalarios e institucionales definidos.'],
['Acta de pruebas','Escenarios, datos de ensayo, resultado, evidencia y pendientes de cierre.'],
['Plan de atención','Canal de soporte, horarios, responsables, prioridades y plazos acordados.'],
],[1.6,5.2])
p('El inicio de operación se propone después de resolver los hallazgos que afecten el alcance contratado y de obtener la aceptación de los responsables designados. No se fijan en esta propuesta fechas, disponibilidad garantizada ni tiempos de respuesta no acordados. Esos parámetros deberán quedar definidos en el anexo comercial y de servicio del evento.')
h('11 Matriz de aceptación del alcance hospitalario')
p('Cada escenario deberá ejecutarse con cuentas y datos de ensayo identificables. El acta registrará fecha, versión, responsable, resultado y evidencia. Los criterios siguientes permiten evaluar el servicio desde el uso del hospital y su administración.')
AC=[
('AH01','Acceso hospitalario','Ingresar con una cuenta habilitada y otra bloqueada.','Solo la cuenta válida accede a su hospital.'),
('AH02','Separación de información','Abrir listado, detalle, reporte y entrega de otro hospital.','Las consultas y descargas ajenas se deniegan.'),
('AH03','Consulta institucional','Consultar todas las unidades vinculadas, una unidad y una no vinculada.','Solo aparecen las unidades autorizadas; no se permite modificar sus operaciones.'),
('AH04','Captura por categoría','Registrar solicitudes de las categorías contratadas y probar datos incompletos.','Se conservan los datos válidos y se explican los errores de captura.'),
('AH05','Cotización móvil','Consultar catálogo y enviar una solicitud con adjunto válido y otro inválido.','Se respeta el catálogo asignado, el precio autorizado y el límite de archivo.'),
('AH06','Seguimiento móvil','Consultar folio, estado y detalle de una solicitud del hospital.','La información corresponde al registro autorizado del servidor.'),
('AH07','Rastreo de entrega','Consultar estados programada, en ruta y entregada.','Se distinguen los estados y la fecha de confirmación disponible.'),
('AH08','Vigencia de ubicación','Probar dato reciente, dato de más de cinco minutos y ausencia de señal.','Se informa la hora y vigencia; una ubicación anterior no se presenta como actual.'),
('AH09','Varios envíos en un día','Revisar dos entregas al mismo hospital y sus mezclas.','Se documenta y aprueba la correspondencia mostrada para cada envío.'),
('AH10','Periodo propio','Recibir conciliaciones para dos hospitales de una institución.','Cada hospital consulta exclusivamente sus remisiones; la institución puede supervisarlas.'),
('AH11','Respuesta de conciliación','Aceptar partidas y señalar diferencias con motivo.','La respuesta queda ligada al periodo; los cambios mantienen su estado de revisión.'),
('AH12','Reintento y versión','Repetir una respuesta y enviar otra con versión anterior.','No se duplica la respuesta; se exige actualizar el contenido desfasado.'),
('AH13','Descarga de conciliación','Descargar y cotejar folio, remisiones, importes y observaciones.','El Excel coincide con el intercambio y conserva el alcance del hospital.'),
('AH14','Facturación y pagos','Cotejar remisión, importe, referencia de factura y pago institucional registrado.','Se identifican datos faltantes y estados sin equiparar un registro pendiente a uno aprobado.'),
('AH15','Análisis nutricional habilitado','Probar un paciente identificado y otro fuera del alcance autorizado.','El análisis y PDF usan solo registros autorizados y muestran unidades y datos faltantes.'),
('AH16','Avisos y puesta en servicio','Probar destinatarios, instalación, acceso y contacto de soporte.','Se documentan recepción de avisos, dispositivos aceptados y responsables de atención.'),
]
t(['Caso','Procedimiento','Criterio de aceptación'],[[a+' '+b,c,e] for a,b,c,e in AC],[1.35,2.75,2.7])
h('12 Evidencia de validación y condiciones de cierre')
p('La evidencia de pruebas disponible del 9 de diciembre de 2026 contiene tres grupos directamente relacionados con el portal institucional y la conciliación hospitalaria. La tabla presenta sus resultados sin convertirlos en una aceptación integral del servicio. La ejecución utilizó un ambiente de pruebas aislado y datos de ensayo.')
results=ET.parse(ROOT/'tmp/licitacion/results.xml').getroot()
classes=['InstitutionPortalTest','InstitutionToolsTest','HospitalConciliationSubmissionTest']
stats=[]
for cls in classes:
    cases=[x for x in results.iter('testcase') if x.get('class','').split('\\')[-1]==cls]
    fails=sum(x.find('failure') is not None for x in cases)
    errs=sum(x.find('error') is not None for x in cases)
    stats.append([cls,len(cases),len(cases)-fails-errs,fails,errs])
t(['Grupo de pruebas','Casos','Sin fallo ni error','Fallos','Errores'],stats,[3.05,.6,1.15,.7,1.3])
p('En estos tres grupos se registraron 70 casos: 65 sin fallo ni error, tres fallos de aserción y dos errores. Los pendientes se concentran en conciliación e incluyen diferencias en respuestas o datos de vista y un objeto de paginación no disponible. Debe confirmarse su causa y repetir los escenarios afectados antes de aceptar ese flujo. Estos resultados corresponden a la evidencia existente, no a una nueva ejecución realizada al redactar esta versión.')
p('La revisión de código respalda la existencia de los controles que se muestran en el anexo siguiente. No demuestra por sí sola el comportamiento completo en los dispositivos del hospital, la recepción real de correos ni la capacidad de servicio bajo carga. Esas verificaciones se incluyen en la aceptación y en las condiciones de implantación. Los grupos de pruebas aquí informados forman una selección hospitalaria y no representan una evaluación de toda la plataforma.')
h('13 Anexo de ejemplos técnicos del servicio hospitalario')
p('Los fragmentos siguientes se transcriben del código fuente de referencia. Acreditan controles concretos de acceso, consulta, descarga, captura y rastreo relacionados con el hospital. Se indican ruta relativa, líneas originales y huella SHA256 del archivo para identificar el contenido. Los números al inicio de las líneas son referencias editoriales. Los saltos visuales por ancho de página no alteran el código original.')
p('Cada fragmento es parte de una función o clase y debe leerse junto con su flujo de autorización. La entrega de estos ejemplos no modifica las condiciones de licencia del software ni acredita una transferencia de derechos distinta de la que se acuerde en el contrato.')
EXCERPTS=[
('EH01','Hospitales autorizados para consulta','app/Models/User.php',107,128,
 'La cuenta obtiene los hospitales vinculados y comprueba la pertenencia antes de consultar un registro. El filtro institucional se aplica dentro de ese conjunto autorizado.'),
('EH02','Detalle de conciliación y consulta institucional','app/Http/Controllers/Admin/ClientToolsController.php',17,25,
 'La apertura del detalle exige acceso al hospital del periodo. La respuesta distingue la consulta institucional y omite la acción de aceptación cuando corresponde a ese perfil.'),
('EH03','Descarga hospitalaria del reporte de conciliación','app/Http/Controllers/Admin/ClientToolsController.php',159,167,
 'La descarga valida nuevamente la pertenencia al hospital y genera un Excel con la información conservada en el intercambio.'),
('EH04','Validación de captura móvil del hospital','app/Http/Controllers/Api/Mobile/MobileHospitalController.php',44,55,
 'La captura comprueba el hospital, conserva las relaciones comerciales asignadas e impide modificar los precios desde la petición hospitalaria.'),
('EH05','Información y vigencia del rastreo','app/Services/MobileDeliveryTracking.php',23,39,
 'La respuesta identifica la entrega y su destinatario y muestra la fecha del último punto geográfico. El indicador stale marca datos anteriores a cinco minutos, recorridos terminados o entregas confirmadas. El campo de llegada estimada permanece sin valor.'),
('EH06','Resumen de actividad de hospitales','app/Services/InstitutionHospitalActivity.php',15,36,
 'Las consultas y conteos se limitan a los hospitales autorizados. La salida identifica cada hospital y separa las solicitudes por categoría de los intercambios de conciliación.'),
]
evidence=[]
for eid,title,src,start,end,explanation in EXCERPTS:
    path=ROOT/src
    lines=path.read_text(encoding='utf8').splitlines()
    code='\n'.join(lines[start-1:end])
    item={'id':eid,'path':src,'start':start,'end':end,'sha256':hashlib.sha256(path.read_bytes()).hexdigest(),'code':code}
    evidence.append(item)
    h(eid+' '+title,2)
    p(explanation)
    para(d,src+' · Líneas '+str(start)+' a '+str(end),'Referencia tecnica')
    para(d,'SHA256 '+item['sha256'],'Referencia tecnica')
    for n,line in enumerate(code.split('\n'),start): para(d,f'{n:04}  '+line,'Codigo fuente')
    spacer=d.add_paragraph();spacer.paragraph_format.space_after=Pt(2)
h('14 Información pendiente para formalizar la participación')
t(['Dato','Registro'],[
['Entidad convocante y número del evento','[PENDIENTE]'],
['Numeral y texto definitivo del requisito','[PENDIENTE]'],
['Razón social y representante del participante','[PENDIENTE DE CONFIRMACIÓN]'],
['Hospitales e instituciones incluidos','[PENDIENTE]'],
['Usuarios y funciones contratadas','[PENDIENTE]'],
['Dispositivos y mecanismo de entrega móvil','[PENDIENTE]'],
['Formatos y muestras de reportes aprobados','[PENDIENTE]'],
['Calendario de implantación y aceptación','[PENDIENTE]'],
['Precio licencia y condiciones del servicio','[PENDIENTE]'],
['Soporte disponibilidad y recuperación','[PENDIENTE]'],
['Responsables fecha y firmas','[PENDIENTE]'],
],[3.5,3.3])
p('La formalización incorporará los campos pendientes y el cotejo de esta propuesta con el numeral definitivo. La aceptación se documentará mediante los escenarios hospitalarios acordados, sus evidencias y el cierre de los hallazgos que afecten el servicio contratado.')
clean(d)
d.save(OUT)
assert hashlib.sha256(REF.read_bytes()).hexdigest()==ref_hash
(WORK/'evidence.json').write_text(json.dumps(evidence,ensure_ascii=False,indent=2),encoding='utf8')
(WORK/'artifact.md').write_text(f'''# Documento hospitalario
Referencia conservada: {REF}
SHA256: {ref_hash}
Referencia renderizada y revisada en tmp/licitacion/render, 15 páginas.
Formato preservado: Letter vertical, márgenes horizontales 0.85 pulgadas, superior 0.7 e inferior 0.67; Calibri 11; título negro 25; encabezados negros 15 y 12; tablas de encabezado azul oscuro, bordes grises y filas alternas; código Consolas 8.5; encabezado y pie con página.
Reescritura autorizada de todo el contenido para alcance hospitalario. Se consolida en un documento con anexo técnico hospitalario. Se conserva la estructura de estilos del Word original, sin contenido operativo de otros ámbitos. Referencia original sin modificaciones.
Salida: {OUT}
''',encoding='utf8')
print(json.dumps({'output':str(OUT),'excerpts':len(evidence),'source_lines':sum(e['end']-e['start']+1 for e in evidence),'acceptance_cases':len(AC),'test_summary':stats},ensure_ascii=False))
