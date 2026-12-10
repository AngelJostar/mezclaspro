from pathlib import Path
import ast, hashlib, json
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

ROOT=Path('C:/laragon/www/mezclaspro')
WORK=ROOT/'tmp/especificacion_hospital'
OUT=ROOT/'output/documentos/Expediente-tecnico-Prodifem/Descripcion-y-caracteristicas-requeridas-del-sistema-hospitalario.docx'
REF=ROOT/'output/documentos/Expediente-tecnico-Prodifem/Propuesta-hospitalaria-PROMESA-Prodifem.docx'
WORK.mkdir(parents=True,exist_ok=True)
ref_hash=hashlib.sha256(REF.read_bytes()).hexdigest()
tree=ast.parse((ROOT/'tmp/licitacion/build_bid.py').read_text(encoding='utf8'))
helpers=ast.Module(body=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name in ['field','add_table','para','clean']],type_ignores=[])
exec(compile(helpers,'retained_formatting','exec'))
d=Document(REF)
for el in list(d.element.body):
    if el.tag != qn('w:sectPr'):d.element.body.remove(el)
header=d.sections[0].header.paragraphs[0]
header.text='Especificación del sistema para la operación y administración hospitalaria'
header.runs[0].font.size=Pt(8)
d.core_properties.title='Descripción y características requeridas del sistema hospitalario'
d.core_properties.subject='Requisitos del portal web la aplicación móvil los reportes y el rastreo de mezclas'
d.core_properties.author=''
d.core_properties.last_modified_by=''
d.core_properties.comments=''
d.core_properties.keywords='Requisitos Hospital Aplicación móvil Rastreo Conciliación Reportes'
def p(s):return para(d,s)
def h(s,level=1):return para(d,s,'Heading '+str(level))
def t(headers,rows,widths):return add_table(d,headers,rows,widths)
REQ=[]
def req(code,title,text):
    REQ.append((code,title))
    q=p('')
    q.add_run(code+' '+title+'. ').bold=True
    q.add_run(text)
    return q

para(d,'Descripción y características requeridas del sistema hospitalario','Title')
p('Portal web aplicación móvil reportes administrativos y rastreo de mezclas')
p('Documento técnico para integrar a la convocatoria')
p('Entidad convocante: [PENDIENTE] · Número del evento: [PENDIENTE]')
p('Numeral aplicable: [PENDIENTE] · Versión 3 · 9 de diciembre de 2026')
h('1 Objeto del sistema')
p('El proveedor deberá ofrecer un sistema que permita al hospital gestionar las solicitudes de mezclas, consultar el seguimiento del servicio, conocer la situación de sus entregas y disponer de reportes para su administración. La solución deberá integrar el portal web, la aplicación móvil y el servicio de rastreo, de manera que el usuario consulte información consistente de sus solicitudes, mezclas, remisiones y conciliaciones.')
p('El sistema deberá atender las categorías oncológica, nutricional y antibiótica incluidas en el servicio contratado. Deberá permitir la operación individual de cada hospital y la consulta consolidada de los hospitales pertenecientes a una misma institución, con separación de información y permisos según el perfil de usuario.')
p('Los requisitos de este documento describen las características que deberá contener la solución ofrecida y los resultados que el proveedor deberá demostrar. El alcance se concentra en la interacción del hospital con el servicio de mezclas y en los documentos que utiliza para su control administrativo. Las características sujetas a parámetros por definir deberán identificarse en la propuesta del proveedor y formalizarse antes de la puesta en servicio.')
h('2 Componentes y perfiles de acceso')
t(['Componente','Función requerida'],[
['Portal web hospitalario','Registro y consulta de solicitudes, documentos, entregas, conciliaciones y reportes autorizados.'],
['Portal de institución','Consulta consolidada de la actividad de sus hospitales y selección de una unidad específica.'],
['Aplicación móvil','Acceso autenticado a las funciones hospitalarias definidas y al seguimiento de entregas.'],
['Rastreo de mezclas','Consulta del estado de entrega, ubicación disponible y evidencia de recepción.'],
['Reportes administrativos','Consulta y descarga de información para revisar remisiones, conciliaciones, facturación y pagos registrados.'],
],[1.65,5.15])
req('RF01','Organización por institución y hospital','El sistema deberá asociar cada solicitud, mezcla, entrega, remisión y conciliación con el hospital que le corresponda. Deberá conservar la relación vigente entre hospitales e instituciones y permitir consultar toda la información autorizada de una institución o únicamente la de un hospital seleccionado.')
req('RF02','Permisos por usuario','El sistema deberá permitir asignar permisos de consulta y operación de acuerdo con las responsabilidades del usuario. Deberá distinguir las funciones de captura de solicitudes, seguimiento de entregas, revisión administrativa y consulta institucional. Las altas, bajas y cambios de permisos deberán quedar a cargo de responsables autorizados y registrarse para su seguimiento.')
req('RF03','Separación de información','El acceso a listados, detalles, archivos, reportes y entregas deberá limitarse a los hospitales autorizados. La validación deberá realizarse en el servidor para cada operación. La modificación de un identificador o dirección de consulta no deberá permitir acceder a información de otro hospital.')
req('RF04','Consulta institucional','El perfil de institución deberá visualizar las operaciones y los documentos de sus hospitales en modalidad de consulta. Deberá identificar el hospital de origen en los resultados y permitir el filtro por unidad. Este perfil no deberá crear, modificar ni responder operaciones hospitalarias por el solo hecho de consolidar su información.')
h('3 Solicitudes de mezclas y seguimiento hospitalario')
req('RF05','Captura de solicitudes','El sistema deberá permitir registrar solicitudes de las categorías contratadas mediante formularios estructurados. Deberá identificar hospital, paciente, categoría, usuario solicitante, fecha de registro, datos de la mezcla, indicación profesional y datos de entrega que correspondan al formulario. Los campos obligatorios deberán presentarse claramente y validarse antes del envío.')
t(['Grupo de información','Contenido que deberá contemplarse'],[
['Identificación','Hospital, folio de solicitud, categoría, fecha y usuario que registra.'],
['Paciente','Identificación del paciente y datos necesarios para distinguirlo dentro del hospital.'],
['Indicación','Datos del profesional y de la prescripción requeridos para la categoría contratada.'],
['Mezcla solicitada','Medicamento, componentes, cantidades, unidades, dosis, concentraciones u otros valores aplicables al formulario.'],
['Entrega','Hospital destinatario, fecha y horario solicitados cuando proceda, y observaciones de recepción.'],
['Documentación','Archivos adjuntos y observaciones autorizados, vinculados con la solicitud.'],
],[1.5,5.3])
p('El proveedor deberá presentar el catálogo de campos por categoría y explicar cuáles son obligatorios, sus unidades, reglas de validación y condiciones de edición. La captura deberá permitir reproducir la indicación autorizada por el profesional responsable y conservar su relación con la solicitud. Los mensajes de error deberán señalar el campo afectado y la corrección necesaria.')
req('RF06','Catálogos y condiciones asignadas','La captura deberá utilizar los productos, presentaciones, unidades y servicios habilitados para el hospital. Cuando se solicite una cotización, el sistema deberá aplicar las condiciones comerciales asignadas y limitar la modificación de precios a los usuarios expresamente autorizados. La información histórica deberá conservar el importe y contenido con los que se registró la operación.')
req('RF07','Archivos adjuntos','El sistema deberá permitir asociar imágenes y documentos PDF a las solicitudes cuando el flujo lo requiera. Deberá validar el tipo y tamaño del archivo, informar los límites al usuario y restringir su consulta y descarga a los perfiles autorizados. El proveedor deberá declarar los formatos y límites soportados, así como el mecanismo de conservación de los archivos.')
req('RF08','Bandejas y búsqueda','El hospital deberá contar con bandejas de solicitudes y mezclas que permitan consultar folio, categoría, fecha y estado. Deberán ofrecer búsqueda por folio o paciente y filtros por categoría, periodo y estado cuando estos datos correspondan a la vista. Los resultados deberán indicar el alcance consultado y permitir abrir el detalle del registro.')
req('RF09','Detalle y continuidad documental','El detalle deberá relacionar la solicitud con sus mezclas, documentos, referencias comerciales y datos de entrega disponibles. La información deberá permitir distinguir la solicitud original de las acciones posteriores. Las correcciones autorizadas deberán conservar usuario, fecha y vínculo con el registro afectado.')
req('RF10','Estados y avisos','El sistema deberá mostrar el estado de la solicitud y el estado de la entrega como datos diferenciados. Deberá presentar los avisos y observaciones que requieran atención del hospital e identificar su registro de origen. El proveedor deberá entregar el catálogo de estados y explicar qué hecho representa cada uno.')
h('4 Aplicación móvil hospitalaria')
req('RF11','Acceso móvil','El proveedor deberá suministrar una aplicación móvil con autenticación de usuarios y permisos consistentes con el servicio web. Deberá comprobar la vigencia de la cuenta, el hospital asociado y los servicios habilitados. Deberá permitir cerrar sesión y revocar el acceso cuando corresponda. El proveedor deberá indicar sistemas operativos, versiones compatibles y procedimiento de instalación o distribución.')
req('RF12','Funciones móviles del hospital','La aplicación deberá permitir consultar el resumen de solicitudes, folios, categorías, fechas, estados y detalles autorizados. Deberá incluir la consulta de cotizaciones visibles para el hospital, avisos de la cuenta y entregas. Deberá permitir la captura y envío de solicitudes y adjuntos en los flujos móviles habilitados para el servicio contratado.')
req('RF13','Consistencia entre canales','La aplicación y el portal deberán utilizar los mismos registros y reglas de acceso. Una operación confirmada deberá reflejarse en las consultas correspondientes. Los reintentos por interrupciones de conexión deberán controlarse para evitar solicitudes duplicadas y el usuario deberá conocer si la operación se guardó, sigue pendiente o debe repetirse.')
req('RF14','Condiciones de uso móvil','La aplicación deberá informar errores de conexión, permisos del dispositivo pendientes y problemas con adjuntos o formularios. El proveedor deberá documentar qué funciones requieren conectividad, cómo se almacena la sesión y cómo se protegen los datos en el dispositivo. También deberá declarar el alcance de las notificaciones dentro de la aplicación, de las notificaciones del sistema operativo y de cualquier operación sin conexión que forme parte de su oferta.')
h('5 Rastreo de mezclas y seguimiento de entregas')
req('RF15','Identificación de entregas','El sistema deberá presentar cada entrega con folio, hospital destinatario, fecha programada, estado y relación de las solicitudes o mezclas incluidas. Cuando existan varias entregas para un mismo hospital y fecha, deberá permitir distinguir su contenido y consultar cada envío de manera independiente.')
req('RF16','Estados del envío','El servicio de rastreo deberá distinguir como mínimo los estados de entrega programada, en ruta y entregada. Deberá mostrar la fecha y hora disponibles de los eventos asociados y conservar su secuencia. La entrega confirmada deberá identificarse mediante su registro de recepción, sin deducirla únicamente de una ubicación geográfica.')
req('RF17','Mapa y ubicación','El hospital deberá poder consultar el destino y la última ubicación disponible del traslado en una vista de mapa. El sistema deberá mostrar la fecha y hora de ese punto, el estado de actualización y el trayecto disponible. La ubicación y los datos de contacto relacionados deberán limitarse a la entrega autorizada para el usuario.')
req('RF18','Vigencia del rastreo','El servicio deberá identificar cuándo una ubicación está desactualizada, cuándo no existe información y cuándo el seguimiento ha concluido. Deberá conservar visible la hora del último registro y evitar presentar una posición anterior como actual. El proveedor deberá informar la frecuencia de actualización, el umbral de vigencia y las condiciones de conectividad, señal y permisos de geolocalización que necesita el servicio.')
req('RF19','Evidencia de recepción','El sistema deberá conservar el vínculo entre la entrega y su confirmación, con fecha, hora, usuario responsable y observaciones disponibles. El proveedor deberá especificar las evidencias de recepción incluidas en su oferta y demostrar cómo se consultan. El hospital deberá poder cotejar las mezclas relacionadas con el envío recibido y consultar posteriormente su registro.')
p('El proveedor deberá precisar el comportamiento del rastreo con la aplicación activa, en segundo plano o cerrada, así como ante pérdida de señal o conexión. Si ofrece una hora estimada de llegada, deberá indicar el método utilizado y distinguirla de la hora real de entrega. Las mediciones de temperatura u otras condiciones de transporte, cuando se soliciten, deberán identificarse como un servicio con fuentes y evidencias propias.')
h('6 Conciliaciones y revisión de remisiones')
req('RF20','Periodos independientes por hospital','El sistema deberá presentar al hospital los periodos de conciliación que le correspondan, con sus remisiones e importes. Cuando el servicio genere conciliaciones para varios hospitales de una institución, deberá crear y entregar un periodo independiente por hospital con remisiones en el intervalo seleccionado. No deberá incluir remisiones de otra unidad ni generar periodos vacíos.')
req('RF21','Datos del periodo','Cada periodo deberá identificar folio, hospital, fechas inicial y final, fecha de creación, fecha de envío, remitente, remisiones incluidas, número de mezclas, monto total y estado. La fecha de creación deberá distinguirse de la fecha de envío. El hospital deberá disponer del detalle y de las observaciones vinculadas con la revisión.')
req('RF22','Respuesta hospitalaria','El usuario hospitalario autorizado deberá poder revisar las partidas del periodo, registrar su conformidad o indicar diferencias. Cuando una partida se señale como no conciliable o se solicite un cambio, el sistema deberá requerir su motivo y vincularlo con la remisión afectada. La respuesta deberá identificar al usuario, la fecha y el periodo de origen.')
req('RF23','Seguimiento de cambios','El sistema deberá distinguir una solicitud de cambio de un ajuste autorizado. Deberá permitir al hospital consultar el estado de la revisión, las observaciones y el resultado comunicado por el personal autorizado del proveedor. Deberá conservar el contenido enviado y las respuestas relacionadas para reconstruir el intercambio.')
req('RF24','Integridad y reintentos','El sistema deberá controlar respuestas repetidas y detectar cambios en el contenido mientras el usuario revisa una conciliación. Si el periodo cambió, deberá solicitar la actualización de la información antes de guardar una respuesta. La repetición de una petición ya confirmada no deberá crear una nueva respuesta equivalente.')
req('RF25','Consulta institucional de conciliaciones','La institución deberá consultar los periodos enviados a sus hospitales y las respuestas emitidas por ellos. Deberá distinguir el hospital, la dirección del intercambio, el folio de origen y el estado de revisión. La vista consolidada deberá mantener la condición de consulta del perfil institucional.')
req('RF26','Envíos periódicos y avisos','El servicio deberá permitir definir los hospitales destinatarios, la periodicidad y el intervalo de remisiones de las conciliaciones automáticas. La configuración inicial deberá contemplar una periodicidad mensual con las remisiones del mes anterior. Cada hospital deberá recibir su periodo propio. El sistema deberá permitir habilitar o deshabilitar los avisos por correo y notificar a las direcciones registradas del hospital y de su institución cuando el servicio de correo esté activado.')
p('El proveedor deberá documentar la fecha de corte, los destinatarios, las reglas de reintento y el tratamiento de periodos previamente enviados. El registro de la conciliación y el registro del aviso deberán ser distinguibles. El sistema deberá permitir identificar un envío realizado, un aviso pendiente o fallido y la ausencia de remisiones, sin confundir esos resultados.')
h('7 Reportes para la administración hospitalaria')
p('El sistema deberá contar con reportes que permitan revisar la demanda del hospital, el seguimiento de las entregas, las remisiones sujetas a conciliación y su relación con facturación y pagos registrados. Cada reporte deberá indicar su hospital o conjunto de hospitales, periodo o fecha de corte, fecha de generación y filtros aplicados. Los resultados deberán poder relacionarse con los registros que los originaron.')
req('RF27','Catálogo de reportes','El proveedor deberá incluir el catálogo de reportes en su propuesta y presentar una muestra de cada formato. Deberá especificar campos, filtros, agrupaciones, unidad de medida, criterio de fechas y formatos de descarga. Los reportes administrativos deberán permitir su consulta en pantalla y su descarga en formatos que faciliten la revisión y conservación documental, incluyendo Excel y PDF según la finalidad de cada reporte.')
t(['Reporte requerido','Contenido mínimo','Uso administrativo'],[
['Solicitudes y mezclas','Hospital, folio, categoría, paciente, fechas, estado y cantidad de mezclas.','Revisar solicitudes, pendientes y atención por periodo.'],
['Cotizaciones','Hospital, folio, fecha, categoría, estado, partidas e importe.','Cotejar lo solicitado con sus condiciones comerciales.'],
['Entregas','Folio, hospital, fecha programada, estado, confirmación y mezclas relacionadas.','Coordinar recepción y revisar el servicio recibido.'],
['Conciliaciones','Folio, periodo, fechas de creación y envío, remisiones, importes, estado y observaciones.','Revisar diferencias y dar seguimiento a respuestas.'],
['Facturación por remisión','Remisión, paciente, médico cuando corresponda, fecha, cantidad, unidad, descripción, precios y referencias de factura.','Vincular el servicio con la documentación de cobro.'],
['Pagos registrados','Hospital, referencia, fecha, importe, estado de validación, fecha de revisión y observaciones.','Identificar pagos pendientes, aprobados o rechazados.'],
['Consolidado institucional','Hospital y cantidades e importes de los rubros consultados, con filtros por unidad y periodo.','Supervisar la actividad de los hospitales relacionados.'],
],[1.35,2.95,2.5])
req('RF28','Reporte de conciliación','La descarga deberá conservar el contenido del intercambio seleccionado y su folio. Deberá distinguir el monto del periodo, el importe conciliable, el importe no conciliable y sus cantidades de mezclas. Deberá mostrar los motivos y observaciones correspondientes. Los intercambios de respuesta deberán vincularse al original para evitar que ambos se contabilicen como consumos independientes.')
req('RF29','Facturación y pagos','La consulta administrativa deberá relacionar cada remisión con sus importes, impuestos registrados, condición conciliable y referencias de factura disponibles, incluyendo UUID, folio interno y fecha. Deberá identificar los datos faltantes. Los pagos deberán distinguirse por su estado de validación y relacionarse con el documento o cuenta correspondiente. Si se muestran saldos, el proveedor deberá explicar su cálculo y qué movimientos los afectan.')
req('RF30','Consistencia de indicadores','Los conteos y totales deberán corresponder al detalle y a los filtros elegidos. Deberá distinguirse entre solicitudes, mezclas, pacientes, entregas e intercambios administrativos. El proveedor deberá documentar el criterio de redondeo, moneda, impuestos y fecha de corte. Los datos inexistentes deberán mostrarse como tales, sin generar importes, estados o fechas ficticios.')
req('RF31','Descarga autorizada','La autorización deberá verificarse al generar o descargar cualquier reporte. El archivo deberá limitarse al alcance del usuario y conservar la identificación del hospital y de la operación. La consulta institucional deberá permitir distinguir las unidades incluidas y mantener la trazabilidad hacia el registro hospitalario.')
h('8 Servicios de análisis para el hospital')
req('RF32','Comparativo de nutriciones por paciente','El sistema deberá permitir a los usuarios autorizados consultar un comparativo de las nutriciones registradas o enviadas para un paciente dentro de un periodo. El análisis deberá identificar las solicitudes fuente y presentar una tabla de día frente a nutrientes, con las cantidades, unidades, concentraciones y datos de peso disponibles. Deberá permitir descargar el resultado en PDF.')
req('RF33','Identificación y calidad del análisis','El servicio deberá validar la identidad del paciente y el hospital antes de reunir sus registros. Deberá distinguir homónimos, señalar datos faltantes y evitar comparaciones entre unidades incompatibles. El informe deberá indicar periodo, fecha de generación, registros incluidos y criterios de comparación. La existencia de una solicitud o envío no deberá presentarse como confirmación de administración al paciente.')
req('RF34','Autorización de servicios de análisis','El acceso a la consulta, ejecución y edición de información asociada a estos servicios deberá depender de permisos expresos. Los resultados y PDF deberán restringirse a los hospitales autorizados. Si el proveedor utiliza inteligencia artificial, deberá describir su función, datos utilizados, condiciones de tratamiento y revisión de resultados. El análisis deberá permitir la verificación de sus fuentes y conservar la intervención del profesional responsable para su interpretación clínica.')
h('9 Requisitos técnicos y protección de la información')
req('RT01','Arquitectura e interoperabilidad','El proveedor deberá describir la arquitectura del portal, la aplicación móvil y los servicios que intercambian datos entre ellos. Deberá identificar las interfaces que ofrece al hospital, los formatos de información, los métodos de autenticación y las dependencias de terceros. Las funciones compartidas deberán utilizar identificadores y reglas consistentes. Las integraciones con otros sistemas hospitalarios deberán especificarse y validarse antes de habilitarse.')
req('RT02','Autenticación y sesiones','El acceso deberá realizarse con cuentas identificables y comunicaciones cifradas mediante HTTPS. El sistema deberá proteger las credenciales y los tokens, permitir el cierre de sesión y controlar cuentas deshabilitadas. El proveedor deberá declarar los mecanismos de expiración, revocación y recuperación de acceso incluidos en el servicio.')
req('RT03','Control de operaciones','El servidor deberá comprobar permisos y pertenencia al hospital tanto en consultas como en modificaciones y descargas. Deberá validar los datos recibidos, registrar las operaciones confirmadas de manera consistente y controlar los reintentos. La cuenta institucional de consulta deberá conservar esa restricción en las interfaces autorizadas.')
req('RT04','Registro de actividad','El sistema deberá conservar una bitácora de acciones relevantes del alcance hospitalario, incluyendo creación de solicitudes, modificaciones autorizadas, envíos y respuestas de conciliación, confirmaciones de entrega y cambios de acceso. Deberá identificar usuario, fecha, acción y registro afectado. El proveedor deberá especificar la retención y el mecanismo de consulta de estas evidencias.')
req('RT05','Confidencialidad y archivos','El proveedor deberá describir cómo protege los datos de pacientes, los documentos y los registros administrativos durante su transmisión, almacenamiento y consulta. Deberá identificar quién puede acceder a ellos y qué servicios externos los tratan. Los archivos descargables deberán mantener control de acceso y la solución deberá facilitar el cumplimiento de las reglas de conservación y tratamiento que se establezcan para el servicio.')
req('RT06','Continuidad y recuperación','El proveedor deberá presentar el esquema de respaldos, restauración y atención de incidentes del servicio hospitalario. Deberá proponer y documentar la periodicidad de respaldo, conservación, pérdida máxima de datos admisible y tiempo objetivo de recuperación. Los valores definitivos deberán acordarse y demostrarse mediante una prueba de restauración.')
req('RT07','Capacidad y disponibilidad','La propuesta deberá declarar el número de hospitales, usuarios concurrentes, registros, archivos y consultas que soporta la configuración ofrecida. El proveedor deberá indicar los tiempos de respuesta y disponibilidad propuestos, su método de medición y las condiciones necesarias para alcanzarlos. Estos parámetros deberán quedar definidos antes de la aceptación y verificarse con una carga representativa.')
req('RT08','Usabilidad y compatibilidad','La interfaz deberá utilizar textos comprensibles en español, presentar los campos obligatorios y ofrecer mensajes claros ante errores. Los formularios y tablas deberán ser utilizables en los tamaños de pantalla contratados. El proveedor deberá entregar la matriz de navegadores, dispositivos y versiones compatibles y demostrar los recorridos principales del hospital.')
h('10 Implementación documentación y soporte')
p('El proveedor deberá presentar un plan de implementación que incluya la identificación de hospitales e instituciones, configuración de cuentas y permisos, habilitación de categorías, carga de catálogos autorizados, preparación de formatos y pruebas con datos de ensayo. Deberá designar responsables y explicar las actividades que requieren validación del hospital.')
p('La documentación de entrega deberá describir cómo registrar y consultar solicitudes, utilizar la aplicación móvil, revisar entregas, responder conciliaciones y obtener los reportes administrativos. Los instructivos deberán corresponder a la versión entregada y a los permisos de cada perfil. La capacitación deberá cubrir a los usuarios operativos, administrativos e institucionales definidos por la entidad contratante.')
t(['Entregable del proveedor','Contenido exigible'],[
['Descripción de la solución','Arquitectura, módulos hospitalarios, interfaces, dependencias y alcance de cada canal.'],
['Matriz de requisitos','Respuesta a RF01 a RF34 y RT01 a RT08, con referencia a la función y evidencia de demostración.'],
['Configuración del servicio','Hospitales, instituciones, usuarios, permisos, categorías, contactos y parámetros aprobados.'],
['Aplicación móvil','Mecanismo de distribución, instalación, compatibilidad, acceso y actualización.'],
['Catálogo de reportes','Campos, fórmulas, filtros, formatos y muestras de los documentos requeridos.'],
['Guías y capacitación','Manuales por perfil y material para los recorridos hospitalarios.'],
['Evidencia técnica','Descripción de controles y ejemplos pertinentes de código o documentación técnica de acceso, descarga, validación y rastreo, bajo las condiciones de entrega acordadas.'],
['Pruebas y aceptación','Casos ejecutados, resultados, evidencias, incidencias y constancia de cierre.'],
['Plan de soporte','Canales, horarios, prioridades, responsables y tiempos comprometidos.'],
],[1.6,5.2])
p('El servicio de soporte deberá permitir registrar y consultar incidentes relacionados con el acceso, las solicitudes, los reportes, la aplicación móvil y el rastreo. El proveedor deberá establecer cómo informa afectaciones, cómo atiende errores y cómo comunica cambios de versión. Las condiciones de licencia, alojamiento, actualización, conservación y entrega de datos deberán quedar identificadas en la oferta.')
h('11 Demostración y aceptación del sistema')
p('El proveedor deberá demostrar las funciones con cuentas y datos de ensayo representativos de al menos dos hospitales y una institución. Cada prueba deberá registrar versión, fecha, responsable, datos utilizados, resultado observado y evidencia. La demostración deberá incluir tanto operaciones permitidas como intentos de acceso no autorizados.')
CA=[
('CA01','RF01 a RF04 RT02 RT03','Consultar datos propios y ajenos desde cuentas de hospital e institución.','El hospital accede a su información; la institución consulta sus unidades sin modificarlas.'),
('CA02','RF05 a RF10','Capturar solicitudes de las categorías contratadas, probar errores y abrir detalles.','Se validan campos y catálogos y se conservan folios, documentos y relaciones.'),
('CA03','RF11 a RF14','Ingresar en la aplicación, enviar una solicitud y repetirla tras una interrupción.','La información coincide con el portal y los reintentos no duplican operaciones.'),
('CA04','RF15 a RF19','Seguir dos entregas del mismo día y probar ubicación vigente, anterior y ausente.','Cada entrega conserva su contenido y el sistema informa el estado y vigencia del rastreo.'),
('CA05','RF20 RF21 RF25 RF26','Recibir periodos mensuales para dos hospitales y consultar la vista institucional.','Cada hospital recibe únicamente sus remisiones y se distingue creación, envío y aviso.'),
('CA06','RF22 a RF24','Responder una conciliación, señalar diferencias y repetir la petición.','La respuesta queda vinculada al origen, con motivo y control de versión y duplicidad.'),
('CA07','RF27 a RF31','Descargar reportes y cotejar filtros, cantidades, importes y referencias.','Los archivos coinciden con el detalle y contienen solo información autorizada.'),
('CA08','RF32 a RF34','Consultar un comparativo nutricional con datos incompletos y posibles homónimos.','El análisis identifica al paciente y sus fuentes y muestra unidades y datos faltantes.'),
('CA09','RT01 RT04 RT05','Revisar interfaces, bitácoras y acceso directo a documentos.','Se demuestra autorización, trazabilidad y protección de archivos y datos.'),
('CA10','RT06 a RT08','Probar restauración, carga y recorridos en dispositivos acordados.','Se cumplen los parámetros de servicio y compatibilidad formalizados.'),
]
t(['Caso y requisitos','Demostración','Resultado exigible'],[[a+'\n'+b,c,e] for a,b,c,e in CA],[1.35,2.75,2.7])
p('La aceptación deberá sustentarse en resultados observados y en la entrega de los documentos requeridos. La existencia de una pantalla, descripción o fragmento de código no sustituirá la demostración de la función completa. El proveedor deberá corregir los hallazgos que impidan cumplir los requisitos y repetir las pruebas afectadas antes del cierre.')
h('12 Datos que deberán completarse para la convocatoria')
t(['Definición','Dato por incorporar'],[
['Identificación del evento','Entidad convocante, número, numeral y fechas de presentación.'],
['Cobertura hospitalaria','Instituciones, hospitales, categorías y usuarios incluidos.'],
['Dispositivos y acceso','Sistemas operativos, navegadores y forma de distribución de la aplicación.'],
['Parámetros de operación','Fechas de corte, horarios, destinatarios y periodicidad de avisos y conciliaciones.'],
['Capacidad y servicio','Volumen esperado, concurrencia, disponibilidad, soporte y recuperación.'],
['Tratamiento de datos','Responsables, conservación, respaldos y condiciones de entrega de información.'],
['Integraciones y formatos','Interfaces hospitalarias requeridas y modelos definitivos de reportes.'],
['Condiciones de entrega','Calendario, licencia, precio, responsables y procedimiento de aceptación.'],
],[1.9,4.9])
p('Los valores pendientes deberán incorporarse antes de cerrar la especificación del evento. El proveedor deberá identificar en su respuesta cualquier dependencia, condición o diferencia respecto de los requisitos y explicar cómo la atenderá. La documentación final deberá permitir evaluar la oferta y comprobar el cumplimiento del servicio hospitalario contratado.')
clean(d)
d.save(OUT)
assert hashlib.sha256(REF.read_bytes()).hexdigest()==ref_hash
(WORK/'manifest.json').write_text(json.dumps({'file':str(OUT),'reference_sha256':ref_hash,'requirements':REQ,'acceptance_cases':len(CA)},ensure_ascii=False,indent=2),encoding='utf8')
(WORK/'artifact.md').write_text(f'''# Especificación hospitalaria
Referencia conservada: {REF}
SHA256: {ref_hash}
Referencia renderizada y verificada: tmp/licitacion_hospital/render, 14 páginas.
Se preservan tamaño carta, márgenes de 0.85 pulgadas laterales, 0.7 superior y 0.67 inferior, Calibri 11, título negro 25, encabezados negros 15 y 12, tablas con encabezado azul y texto blanco, bordes grises y filas alternas, encabezado y pie con numeración.
Todo el contenido se reescribe como requisitos del sistema ofrecido por el proveedor. Se sustituye voz comercial y evidencia de implementación por características exigibles, entregables y demostraciones. Encabezado neutral sin marca de participante.
Salida: {OUT}
''',encoding='utf8')
print(json.dumps({'output':str(OUT),'functional':34,'technical':8,'acceptance':len(CA)},ensure_ascii=False))
