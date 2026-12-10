from pathlib import Path
import json
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'output' / 'documentos'
OUT.mkdir(parents=True, exist_ok=True)
blocks = []
def h(text, level=1): blocks.append(('h', level, text))
def p(text): blocks.append(('p', text))
def b(text): blocks.append(('b', text))
def t(headers, rows, widths): blocks.append(('t', headers, rows, widths))

h('Descripción técnica y operativa de PROMESA Prodifem', 0)
p('Base de alcance para la convocatoria de un sistema web con aplicación móvil y Centro de agentes')
p('Documento de trabajo para la entidad convocante y los proveedores participantes')
p('Versión 1   |   9 de diciembre de 2026')
h('1 Objeto de la convocatoria')
p('Se propone convocar a proveedores para cotizar el suministro, configuración, desarrollo o adecuación, integración, puesta en marcha y soporte de una plataforma para gestionar la operación de una central de mezclas estériles. La solución deberá atender mezclas nutricionales, oncológicas y de antibióticos, e integrar el trabajo de hospitales, instituciones, personal de la central, almacenes, compras, distribución y administración.')
p('PROMESA Prodifem, también identificado en el proyecto como Mezclas Pro, se utiliza como referencia funcional. La plataforma reúne la captura de solicitudes, seguimiento de preparación, control de insumos y lotes, documentos operativos, entregas, conciliaciones y gestión administrativa. La aplicación móvil utiliza servicios del mismo sistema. El Centro de agentes añade revisión de registros, asistencia mediante IA y automatizaciones con permisos definidos.')
p('El participante deberá identificar qué funciones incluye como producto existente, cuáles configurará, cuáles desarrollará y cuáles dependen de terceros. La cotización debe separar el costo inicial, la operación recurrente y las ampliaciones. Una pantalla o un nombre comercial de módulo no constituye, por sí mismo, evidencia de que el proceso completo esté implementado.')
h('2 Base y límites de esta descripción')
p('La descripción se elaboró a partir del código y la documentación local de los proyectos web mezclaspro y móvil mezclaspro_mobile. Se revisaron rutas, controladores, modelos, servicios, vistas, configuración y documentos de operación. La revisión describe capacidades identificadas; no constituye una prueba integral de la instalación productiva, una certificación sanitaria, una auditoría de seguridad ni una medición de capacidad o disponibilidad.')
p('En este documento, “referencia implementada” significa que existe lógica o flujo en el código revisado. “Condición de operación” identifica datos, infraestructura, autorizaciones o servicios necesarios para utilizarlo. “Requisito para cotizar” señala una obligación propuesta que deberá incorporarse expresamente al contrato y validarse en aceptación. No se presupone que toda función esté habilitada o configurada en cada instalación.')
p('Cuando la documentación histórica y el código actual difieren, se utiliza el comportamiento identificado en el código. En particular, el soporte clínico combina reglas locales y análisis externo opcional; no todas las validaciones implican una llamada a IA. Tampoco todos los agentes del Centro utilizan modelos generativos.')
h('3 Arquitectura funcional de la solución')
p('La arquitectura de referencia concentra las reglas de negocio y los registros persistentes en el servidor web. Los usuarios acceden por navegador o por la aplicación móvil, de acuerdo con su perfil. Los agentes consultan los mismos datos mediante servicios autorizados. Los documentos generados, eventos, respuestas y resultados se relacionan con las operaciones que les dieron origen.')
t(['Componente', 'Responsabilidad principal', 'Relación con los demás componentes'], [
['Sistema web', 'Operación clínica registrada, producción, inventario, administración y configuración.', 'Mantiene los registros y aplica permisos y reglas en servidor.'],
['Aplicación móvil', 'Trabajo de hospitales, vendedores y mensajeros.', 'Consulta y registra acciones mediante API autenticada del sistema web.'],
['Centro de agentes', 'Auditorías, interpretación, soporte y procesos automáticos específicos.', 'Utiliza fuentes autorizadas; conserva ejecuciones, hallazgos y resultados.'],
['Servicios externos', 'Correo, IA, sistemas conectados y componentes de infraestructura.', 'Se habilitan mediante configuración y contratos independientes cuando corresponda.'],
], [1.22, 2.42, 2.96])
p('Flujo operativo de referencia: solicitud o cotización → revisión y autorización aplicable → preparación y control de insumos → inspección y documentación → programación y confirmación de entrega → conciliación → seguimiento de facturación y pagos. Las cotizaciones comerciales no generan por sí solas consumos de inventario ni órdenes de preparación; el paso a preparación es una acción posterior controlada.')
p('La relación institución–hospital determina la visibilidad de la información. La central y el almacén identifican el origen operativo y de existencias. Estos ámbitos deben aplicarse tanto en tablas y contadores como en detalles, documentos, exportaciones, servicios móviles y resultados de agentes.')
h('4 Perfiles y responsabilidades')
t(['Perfil', 'Alcance operativo de referencia'], [
['Superadministrador', 'Configuración superior, activación de agentes y asignación de accesos. El menú de Superadministrador es exclusivo de este perfil.'],
['Administrador y responsable sanitario', 'Navegación de los módulos administrativos y operativos autorizados. La visibilidad de un menú no equivale a permiso para ejecutar todas sus acciones.'],
['Personal de la central', 'Funciones de revisión, dispensación, preparación, inspección, almacén, compras, distribución o administración, según permisos.'],
['Hospital o cliente', 'Consulta y operación de sus solicitudes, cotizaciones y herramientas habilitadas; acceso restringido a su hospital.'],
['Institución', 'Vista consolidada de los hospitales relacionados, con selección de todos o uno. La operación general de este perfil es de solo consulta.'],
['Vendedor', 'Atención comercial de los hospitales asignados, solicitudes de cotización, propuestas, documentos y seguimiento.'],
['Mensajero', 'Rutas disponibles o asignadas, inicio de recorrido, ubicación y confirmación de entregas mediante la app.'],
['Alumno o instructor', 'Programas, contenidos, tareas, exámenes, seguimiento y revisión de capacitación según responsabilidad.'],
], [1.65, 4.95])
p('Los agentes tienen una autorización adicional por usuario, rol o puesto. Consultar, ejecutar y editar son permisos distintos. En la referencia, los permisos por rol y puesto se acumulan; una autorización individual los sustituye. Ejecutar o editar exige también consultar. La delegación de un agente no otorga acceso al menú de Superadministrador ni a hospitales ajenos.')
h('5 Alcance funcional del sistema web')
h('5 1 Instituciones hospitales y centrales', 2)
p('El catálogo organizacional permite registrar instituciones, relacionar hospitales, mantener datos de identificación y contacto, controlar su estado y acceso, y habilitar categorías de mezclas y servicios. Los hospitales se vinculan con listas de precios, condiciones comerciales y datos necesarios para la operación. Las centrales y almacenes ubican personal, existencias y actividades.')
p('El portal de institución consolida la actividad de sus hospitales en solicitudes y herramientas: reportes, conciliaciones, facturación y pagos. El usuario puede consultar todos sus hospitales o filtrar uno, conservando el contexto de la sección. Deben verse tanto los movimientos enviados por la central como los originados por el hospital, sin habilitar cambios operativos al perfil institucional de consulta.')
p('Requisito para cotizar: demostrar aislamiento entre hospitales, actualización de permisos al modificar una relación institucional y consistencia entre listados, totales, detalle y archivos descargados. La cuenta de institución no debe ampliar su alcance por alterar un identificador en una URL o en una petición de API.')
h('5 2 Catálogos y listas de precios', 2)
p('Se administran medicamentos, presentaciones, categorías, diluyentes, insumos, consumibles, vías de administración y listas comerciales para nutricionales, oncológicos y antibióticos. La presentación y sus unidades permiten distinguir cantidad prescrita, volumen, concentración, existencias físicas y unidad de cobro.')
p('Las listas asignadas al hospital definen productos, tarifas y cargos aplicables. El flujo comercial contempla cobro por unidad de la categoría, como mg o mL, o por frasco, según la configuración. Los cargos de preparación y adicionales se aplican por mezcla. El servidor recalcula importes y valida la lista vigente antes de guardar; el navegador no determina libremente el total autorizado.')
p('Los precios y desgloses de una cotización se conservan como copia del momento de su emisión. Los cambios posteriores de catálogo no deben alterar una cotización ya guardada ni la preparación vinculada que utilice ese desglose. Las unidades, factores, impuestos y reglas comerciales requieren aprobación del cliente; no deben inferirse cuando falten.')
h('5 3 Solicitudes de cotización y ventas', 2)
p('El hospital puede solicitar una cotización y proporcionar información o un documento adjunto. El vendedor o personal autorizado selecciona categoría, hospital y mezclas, captura medicamentos y cantidades, revisa disponibilidad y precios, y guarda un borrador o lo envía al flujo de revisión y autorización. Se conserva el historial de estados y responsables.')
p('La cotización puede contener varias mezclas, cada una con su desglose, cargos y subtotal. Se permiten ajustes de precio unitario dentro de la cotización cuando el flujo los autoriza; se registra el precio de lista, el efectivo y el usuario que realizó el ajuste. La autorización y el envío a preparación utilizan el precio guardado y controles para evitar crear solicitudes duplicadas.')
p('Se generan documentos PDF y se contempla envío por correo mediante un servicio configurado. El enlace a WhatsApp de la referencia abre una conversación para que el usuario adjunte y envíe el documento; no equivale a una integración automática con WhatsApp Business. Cualquier automatización adicional de ese canal debe cotizarse expresamente.')
h('5 4 Captura de solicitudes de mezclas', 2)
p('La bandeja de solicitudes reúne mezclas nutricionales, oncológicas y antibióticos, con búsqueda, filtros, estado y acceso al detalle. La solicitud vincula al hospital, paciente, prescripción registrada, médico y fecha de entrega. Los datos concretos dependen de la categoría y del formulario habilitado.')
b('Nutrición parenteral: identificación del paciente, modalidad de captura, peso y datos antropométricos aplicables, componentes, cantidades, unidades, volumen, dilución y tiempo de infusión. El sistema utiliza factores del catálogo y reglas configuradas para sus cálculos y controles.')
b('Oncología y antibióticos: paciente, servicio, diagnóstico registrado, alergias, médico y cédula, medicamento o medicamentos, dosis, diluyente, vía de administración, volumen y tiempo de infusión. Una solicitud puede contener varias mezclas con seguimiento individual y fecha de entrega.')
b('Controles transversales: campos obligatorios, catálogo permitido al hospital, validación de cantidades, revisión de duplicados en los flujos que la implementan, observaciones y relación con cotizaciones o solicitudes externas.')
p('El sistema registra y procesa la prescripción capturada. Su función no demuestra que el tratamiento haya sido administrado al paciente ni sustituye la decisión del médico. Para la convocatoria se debe definir quién prescribe, quién captura y quién autoriza cada etapa, además de las excepciones permitidas y sus evidencias.')
h('5 5 Reglas de validación y revisión profesional', 2)
p('La referencia incluye reglas locales de validación nutricional con aplicación por población, estado activo y configuración. Existen evaluadores matemáticos y de composición que registran si una regla se cumple, falla, no aplica o no puede evaluarse con los datos disponibles. Los hallazgos se relacionan con campos y cálculos de la solicitud.')
p('La revisión puede producir rechazos, advertencias que requieren autorización, sugerencias o información. La captura complementaria de contexto clínico permite solicitar un análisis externo adicional. La autorización para enviar una solicitud y la autorización para prepararla son decisiones diferentes dentro del proceso.')
p('Requisito para cotizar: entregar un catálogo de reglas con fórmula, unidades, población, fuente, versión, responsable de aprobación y casos de prueba. Se debe distinguir un resultado sin hallazgos de una regla no evaluada. Los contenidos clínicos, límites y excepciones deberán ser aprobados por el responsable designado por el cliente; las pruebas de software no acreditan validez clínica.')
h('5 6 Producción dispensación e inspección', 2)
p('El seguimiento operativo utiliza etapas como pendiente, aprobada, dispensada, preparada, revisada y entregada, además de cancelación o no aprobación según el flujo. En solicitudes con varias mezclas, se conserva el estado de cada una y se calcula el estado general sin dar por concluida una solicitud con mezclas activas pendientes.')
p('La operación relaciona cantidades, presentaciones, lotes e insumos con la mezcla. La preparación produce su documentación y la inspección conserva el resultado de revisión. Hay servicios específicos para ajustes y rechazos de inspección, con relaciones entre registros, autorización y efectos de inventario según la operación ejecutada.')
p('Requisito para cotizar: documentar transiciones permitidas, actor responsable, fecha, condiciones de entrada y efecto sobre existencias. Las cancelaciones, ajustes y nuevos intentos deben conservar trazabilidad; no basta con reemplazar el último estado. Se deben probar acciones concurrentes y reintentos para evitar consumos o entregas duplicadas.')
h('5 7 Documentos etiquetas y trazabilidad', 2)
p('El sistema genera documentos operativos en PDF, entre ellos solicitud, orden de preparación, inspección, remisión y registros de envío, según categoría. Las etiquetas incluyen datos de identificación y códigos QR. El servicio de impresión mantiene eventos y número de copias; las reimpresiones cuentan con un control especial de autorización.')
p('La documentación debe conservar coherencia entre paciente, hospital, mezcla, medicamentos, lote, cantidades, fecha y precio cuando corresponda. La referencia utiliza copias de determinados datos comerciales o de medicamento para evitar que un cambio posterior del catálogo altere documentos históricos.')
p('Requisito para cotizar: aprobar los formatos, tamaño de etiqueta, impresoras y navegadores de uso real; verificar legibilidad del QR y restringir el contenido que se expone al escanearlo. La generación de un documento y el registro de una impresión no prueban por sí solos que una impresora física lo haya producido o que un tercero lo haya recibido.')
h('5 8 Inventarios almacenes remanentes y mermas', 2)
p('La gestión de existencias identifica medicamentos y presentaciones por central, almacén y lote, con cantidades, caducidad, costo y movimientos. Incluye inventario nutricional, oncológico, diluyentes y consumibles, además de requisiciones de abasto a producción. La trazabilidad permite relacionar un consumo con su registro operativo.')
p('Los remanentes de envases abiertos se controlan con cantidad disponible, apertura, lote y vigencia de uso cuando está registrada. El servicio prioriza remanentes vigentes y registra consumos, cantidades anteriores y posteriores. La expiración automática depende de las fechas configuradas y del proceso programado; no determina científicamente la estabilidad del producto.')
p('El reporte de mermas distingue categorías operativas como remanentes, frascos e inspección. Se incluyen solicitudes y autorizaciones de merma en los flujos correspondientes. Los registros deben conservar unidades para no sumar indiscriminadamente piezas, mg y mL como si fueran una misma magnitud.')
p('Requisito para cotizar: conciliación de existencias iniciales y finales, movimientos auditables, reservas y consumos consistentes, prevención de saldos inválidos y control de reintentos. El método de rotación, condiciones de conservación e integración con básculas o sensores se definirán de forma expresa; no se presumen incluidos por existir un inventario.')
h('5 9 Compras proveedores y reposición', 2)
p('El módulo de compras mantiene proveedores, órdenes, partidas, cotizaciones o referencias, datos de facturación, condiciones de pago, fechas de entrega propuestas, documentos e historial. Las vistas de órdenes propias, historial y estados apoyan la revisión administrativa según los permisos asignados.')
p('El control de mínimos y máximos genera una orden pendiente de revisión cuando el stock físico queda por debajo del mínimo configurado. La cantidad propuesta busca reponer hasta el máximo en piezas enteras. Si faltan proveedor, precio u otros datos, la orden conserva esa condición para revisión; no inventa importes ni se envía automáticamente al proveedor.')
p('La reposición evita duplicar una orden abierta y puede actualizar la pendiente si cambia el déficit. Existe un adaptador para sincronizar órdenes con otro sistema de compras mediante API, con estado, intentos, folio remoto y error. Su operación depende del servicio externo y de credenciales configuradas.')
h('5 10 Distribución y entregas', 2)
p('La operación web permite mantener rutas, hospitales o paradas, mensajeros, fechas y programación de entregas. Una entrega publicada puede consultarse desde la app correspondiente. El mensajero acepta o toma una ruta autorizada, inicia su recorrido, consulta las paradas y confirma las entregas.')
p('La ubicación transmitida por el móvil alimenta el seguimiento de la ruta y de las entregas. Se almacenan coordenadas, precisión cuando está disponible y marcas de tiempo. La confirmación de referencia registra mensajero, entrega, fecha y ubicación disponible. El hospital y ventas consultan el seguimiento dentro de su alcance.')
p('Requisito para cotizar: distinguir la última ubicación reportada de una posición garantizada en tiempo real. Deben acordarse frecuencia de actualización, vigencia de la ubicación, permisos del dispositivo y tratamiento de fallas de conexión. Optimización automática de rutas, ETA predictiva, firma del receptor, foto de entrega y sensores de temperatura requieren una definición adicional si se solicitan.')
h('5 11 Conciliación por periodo y por remisión', 2)
p('El módulo administrativo permite revisar remisiones por hospital y establecer su condición conciliable, importe, observaciones y seguimiento. La vista por periodo agrupa las remisiones seleccionadas dentro de un rango de fechas y presenta totales, número de mezclas y resultados de conciliación. Se distinguen fecha de creación del periodo y fecha de envío.')
p('Al seleccionar todos los hospitales de una institución, el comportamiento de referencia genera un periodo independiente para cada hospital que tenga remisiones seleccionadas; no genera periodos vacíos. Cada periodo conserva exclusivamente las remisiones de su hospital. El usuario puede crear el periodo como borrador o crearlo y enviarlo a los hospitales en una misma operación.')
p('Los borradores permanecen disponibles para envío posterior. El hospital puede consultar la solicitud, aceptar o responder con cambios y motivos, según el flujo habilitado. El personal autorizado de la central revisa y autoriza los cambios. La institución observa los intercambios y respuestas de sus hospitales en modo de consulta, sin asumir la identidad de cada hospital.')
p('El historial registra folios, remitente, fechas, periodo, importes y copias de los datos enviados. Los controles de versión y de repetición evitan registrar dos veces la misma acción o aceptar una respuesta contra información desactualizada. El agente de envío automático reutiliza este proceso y sus restricciones.')
h('5 12 Facturación cuentas por cobrar y pagos', 2)
p('El sistema da seguimiento administrativo a entregas, remisiones y registros de facturación, con folios, referencias, fechas, importes y estados. Incluye vistas de pendientes, cuentas por cobrar, historial y bitácora de movimientos, así como exportaciones. Los precios deben corresponder al origen comercial y al hospital de la operación.')
p('El libro de facturas de hospital agrupa registros relacionados y calcula importe, pagos revisados, saldo y estados como pendiente, pago parcial, pagada o vencida conforme a las reglas de fecha configuradas. Se contemplan reportes de pago y su revisión: un pago reportado pendiente no equivale automáticamente a un pago aprobado.')
p('El alcance identificado es de gestión y seguimiento administrativo. No se verificó una integración de timbrado fiscal con un proveedor autorizado, conciliación bancaria automática, contabilidad general o dispersión de fondos. Si el cliente requiere estas funciones, deberán especificarse como entregables con conectores, licencias y pruebas propias.')
h('5 13 Reportes e información de gestión', 2)
p('Las consultas y exportaciones permiten analizar actividad por hospital, institución, categoría, estado y periodo. Existen reportes de solicitudes, mezclas, inventarios, facturación y conciliación, así como servicios para reportes nutricionales diarios y mensuales y plantillas institucionales configurables.')
p('La salida debe conservar el alcance del usuario y ofrecer totales consistentes con los registros que los componen. Para la institución se presenta actividad por hospital y acceso a conciliaciones, facturación y pagos relacionados. Los documentos y exportaciones contienen información operativa sensible y requieren los mismos controles que la consulta en pantalla.')
p('Requisito para cotizar: acordar un diccionario de indicadores y formatos, explicando qué se cuenta como solicitud, mezcla, entrega, remisión, periodo o factura. Los tiempos de actualización, fechas de corte, moneda, unidad y tratamiento de registros incompletos deben ser visibles. Un reporte de operaciones registradas no es un expediente clínico completo.')
h('5 14 Personal y capacitación', 2)
p('El módulo de personal registra colaboradores, puestos, departamento, central, estado laboral y datos de expediente administrativo. Se relaciona con permisos y accesos de capacitación. La gestión académica organiza programas, módulos, capítulos y contenidos, incluyendo videos, tareas y exámenes.')
p('El alumno dispone de Inicio con resumen de avance y actividades, Mi capacitación con programas asignados y temario, y secciones de tareas, exámenes, resultados, certificados y capacitación continua. Los servicios de aprendizaje conservan entregas, revisión de tareas, intentos de examen y avance. El administrador puede asignar programas y registrar conclusiones conforme al flujo.')
p('La referencia incluye componentes de demostración o contenido predeterminado en algunas vistas. La convocatoria debe exigir que las pantallas contratadas trabajen con datos persistentes del alumno. La emisión final de constancias, sus firmas, folio verificable, vigencia y descarga deben demostrarse como un proceso completo; no se consideran acreditados por la sola existencia de la pestaña Certificados.')
h('5 15 Mantenimiento y calificaciones', 2)
p('El módulo web contiene catálogos de servicios y proveedores, cotizaciones, programación de actividades por central, equipo o activo, ubicación, responsable, frecuencia y fechas. Permite adjuntar documentación, registrar estado del servicio, revisión y cierre del reporte, además de exportar programación.')
p('Su finalidad es apoyar el seguimiento documental y operativo del mantenimiento y las calificaciones. La aptitud técnica de un equipo o instalación depende del servicio, pruebas y evidencias realizadas por personal competente. El software no certifica automáticamente un equipo por el hecho de registrar un servicio como realizado.')
p('Requisito para cotizar: demostrar calendario, servicios vencidos o próximos, expediente documental y aprobación del cierre con responsabilidades definidas. Si se requiere vincular indisponibilidad de equipos con la programación de producción o integrar instrumentos, ese comportamiento deberá especificarse y probarse por separado.')
h('6 Aplicación móvil e integración con el sistema web')
h('6 1 Diseño y autenticación', 2)
p('La aplicación móvil revisada está desarrollada con React Native, Expo y TypeScript. El proyecto incorpora cámara, lectura de QR, ubicación, selección de documentos, almacenamiento seguro de sesión y funciones para compartir archivos. Consume una API del servidor web y utiliza las mismas cuentas y relaciones organizacionales.')
p('La autenticación valida usuario, contraseña, estado y acceso al módulo móvil; devuelve un token para las peticiones posteriores. En el cliente nativo el token puede guardarse en el almacén seguro del dispositivo. El servidor vuelve a verificar los permisos y el alcance de cada acción. Cerrar sesión revoca el token actual.')
p('La configuración inspeccionada apunta a un servidor de desarrollo para emulador. La entrega a producción requiere dominio y HTTPS, configuración por ambiente, compilaciones firmadas y validación en dispositivos reales. El proyecto contiene configuración para Android e iOS, pero esta revisión no demuestra publicación en tiendas ni equivalencia probada de todas las funciones entre ambas plataformas.')
h('6 2 Funciones móviles por perfil', 2)
t(['Perfil móvil', 'Funciones identificadas', 'Resultado compartido con el web'], [
['Hospital', 'Resumen de pendientes; catálogo habilitado; solicitud de cotización con captura o adjunto; consulta de cotizaciones, pedidos y entregas; notificaciones.', 'Solicitudes y seguimiento asociados al hospital autenticado.'],
['Ventas', 'Clientes asignados; solicitudes recibidas; elaboración y edición permitida de cotizaciones; revisión, PDF, correo, documentos y seguimiento de entregas.', 'La cotización y sus estados se conservan en el servidor común.'],
['Mensajero', 'Rutas disponibles y asignadas; catálogo e historial; lectura de QR; inicio de recorrido; ubicación y confirmación de entrega.', 'Actualización del recorrido y evidencia de entrega para la operación web.'],
], [1.0, 3.2, 2.4])
p('La aplicación móvil no replica todos los módulos del web. No se identificó un cliente móvil completo del perfil institucional con consolidación de múltiples hospitales, ni administración general de agentes, capacitación o facturación equivalente a las pantallas web. Si se requieren, deberán agregarse al alcance móvil de manera explícita.')
h('6 3 Intercambio y sincronización de información', 2)
p('La API móvil intercambia estructuras JSON y utiliza carga de archivos cuando corresponde. Los precios, cambios de estado, permisos y validaciones se resuelven en servidor. La app muestra la respuesta y conserva el contexto de navegación; no debe convertirse en una segunda base de negocio independiente.')
p('Varias pantallas consultan actualizaciones de forma periódica mientras están activas. La ubicación del mensajero se obtiene mediante permisos de uso en primer plano y se transmite durante el recorrido. La frecuencia solicitada al dispositivo y la recepción efectiva dependen del sistema operativo, conectividad y GPS; no constituyen un SLA de seguimiento continuo.')
p('No se identificó una arquitectura completa de trabajo sin conexión con cola persistente y resolución de conflictos, ni servicio de notificaciones push del sistema operativo. Hay notificaciones consultables dentro de la aplicación. Operación offline, GPS en segundo plano y push con la app cerrada deben cotizarse y probarse como requisitos adicionales si el cliente los solicita.')
h('7 Centro de agentes y automatización')
h('7 1 Administración y control de accesos', 2)
p('El Centro de agentes presenta perfiles con nombre, descripción, área, forma de ejecución, instrucciones, estado de activación y autorizaciones. El superadministrador puede ordenar las tarjetas, administrar la configuración y conceder acceso por usuario, rol o puesto. Los usuarios delegados acceden desde su propio menú Centro de agentes.')
p('Cada agente de auditoría requiere objetivo, reglas, fuentes autorizadas, alcance y responsable. La configuración puede limitar instituciones, centrales y almacenes, definir prioridad y umbrales y seleccionar ejecución manual, periódica o ante cambios. Activar el interruptor no sustituye la configuración ni pone en marcha un programador que no esté funcionando.')
p('Los permisos de consulta, ejecución y edición se controlan en servidor. Editar información o instrucciones no equivale a modificar fórmulas internas, programación reservada o accesos. Un texto de instrucciones no puede conceder capacidades que el motor no tenga autorizadas. La configuración utilizada debe quedar registrada con cada ejecución.')
h('7 2 Auditoría local e interpretación con IA', 2)
p('El motor de auditoría consulta registros autorizados, aplica reglas deterministas y genera hallazgos con evidencia, impacto calculable, prioridad, responsable y acción sugerida. Conserva historial de ejecución, fecha de corte, errores y cobertura parcial. Un hallazgo repetido se actualiza sin crear copias innecesarias ni reabrir automáticamente una resolución humana.')
p('Estos agentes son de consulta sobre la operación: registran sus propios resultados, pero no ajustan inventarios, modifican prescripciones ni ejecutan cobros. Pueden utilizar una segunda etapa de interpretación con OpenAI sobre hallazgos ya calculados. Si esa interpretación falla, se conserva la evidencia local y se informa la limitación.')
p('La interpretación generativa no amplía las fuentes ni convierte una regla sencilla en una auditoría exhaustiva. El perfil descriptivo de algunos agentes expresa un objetivo más amplio que la cobertura actual de su motor. Para comparar propuestas debe evaluarse la comprobación concreta de la tabla siguiente, además del nombre del agente.')
h('7 3 Cobertura de los agentes de auditoría', 2)
t(['Agente o regla', 'Comprobación identificada en el motor', 'Límite que debe quedar explícito'], [
['Auditoría de consumos', 'Contrasta cantidad de salida con existencia anterior y posterior; detecta información incompleta.', 'No reconstruye toda la cadena de costos o reprocesos sin movimientos vinculados.'],
['Producción y tiempos', 'Señala entregas pendientes próximas o atrasadas respecto de la fecha comprometida.', 'No estima automáticamente capacidad de planta ni duración de cada etapa.'],
['Inventarios y abasto', 'Revisa reservas inconsistentes y abasto aprobado pendiente frente a existencias utilizables.', 'No pronostica por sí solo la demanda futura de medicamentos.'],
['Caducidades y mermas', 'Detecta lotes con existencia sin caducidad, vencidos o próximos a vencer.', 'El nombre no implica valoración integral de todas las mermas ni decisión de uso clínico.'],
['Calidad y trazabilidad', 'Detecta entregas sin lote o sin inspección aprobada registrada.', 'Es una revisión documental, no una prueba de esterilidad o compatibilidad.'],
['Compras y proveedores', 'Identifica pedidos sin fecha de entrega propuesta.', 'No demuestra una evaluación completa de proveedores o comparación de condiciones.'],
['Costos y rentabilidad', 'Señala lotes con existencia sin costo unitario positivo.', 'El motor actual no calcula margen integral por mezcla, hospital o central.'],
['Remisiones y facturación', 'Revisa entregas con información de facturación pendiente.', 'No verifica validez fiscal con un servicio externo.'],
['Cobranza', 'Señala registros de factura antiguos sin compensación conforme al umbral.', 'La alerta no confirma por sí sola saldo bancario, impago o vencimiento contractual.'],
['Distribución y entregas', 'Identifica entregas programadas sin confirmación registrada.', 'No calcula ETA ni optimiza rutas.'],
['Mantenimiento y equipos', 'Verifica identificación y frecuencia del catálogo de servicios consultado.', 'No audita automáticamente todo el calendario ni la disponibilidad productiva.'],
['Resumen de dirección', 'Consolida hallazgos abiertos de otros agentes por prioridad.', 'Depende de la cobertura y fecha de sus ejecuciones de origen.'],
['Revisión de conciliaciones', 'Detecta no conciliables, importes o datos faltantes y ausencia de motivos en envíos recibidos.', 'No aprueba conciliaciones ni valida precios por cuenta propia.'],
], [1.46, 2.72, 2.42])
p('Requisito para cotizar: el proveedor deberá indicar para cada agente las fuentes exactas, reglas disponibles, ejemplos reproducibles, acciones permitidas y limitaciones. Cualquier ampliación respecto de estas comprobaciones, como margen completo, predicción de abasto o conciliación bancaria, debe presentarse como desarrollo adicional identificable.')
h('7 4 Agente de envío automático de conciliaciones', 2)
p('Este agente es operativo y puede crear y enviar periodos mediante los servicios de conciliación. El superadministrador selecciona hospitales con un listado de casillas y opción de seleccionar todos, define programación y activa el agente. La configuración inicial de referencia es mensual, con remisiones del mes calendario anterior; también se contemplan periodos anteriores diarios o semanales.')
p('En cada ciclo se obtienen las remisiones elegibles, se agrupan por institución y hospital y se crea un periodo independiente por hospital con movimientos. Se excluyen remisiones ya asignadas o enviadas según las validaciones del servicio. Se conservan identificadores para evitar duplicar entregas, y un fallo de un hospital no obliga a repetir los envíos ya concluidos de otros.')
p('El seguimiento muestra folio, fechas, estado de envío y respuestas del hospital: pendiente, aceptada o con cambios. El agente conserva errores y ciclos pendientes para reintento. Los usuarios con permiso de ejecutar pueden iniciar el proceso autorizado dentro del alcance que el servidor permita; la programación y activación permanecen bajo control superior.')
p('El envío de correo se controla con un interruptor independiente. Con las notificaciones activadas se informa al correo del hospital y de su institución; el aviso contiene folio, periodo y acceso al sistema. El envío necesita un transporte real de correo, destinatarios válidos, registro de intentos y manejo de errores. El envío del periodo dentro del portal y el resultado del correo son hechos distintos y deben mostrarse por separado.')
p('Requisito para cotizar: demostrar selección de múltiples hospitales, omisión de periodos vacíos, separación estricta de remisiones, reintento sin duplicados, recuperación de ciclos pendientes y seguimiento de respuestas. No debe asumirse que un correo enviado fue leído ni que una respuesta del hospital autoriza automáticamente modificaciones de importes.')
h('7 5 Agente comparativo de nutriciones por paciente', 2)
p('El usuario autorizado selecciona hospital, paciente y rango de fechas. La identificación utiliza expediente o, de forma alternativa, nombre completo y fecha de nacimiento. El motor revisa inconsistencias de identidad para evitar mezclar nutriciones de personas diferentes.')
p('El análisis compara las solicitudes nutricionales entregadas o finalizadas del hospital seleccionado: peso registrado, cantidades prescritas, volumen y concentraciones por 100 mL, además de diferencias respecto de la nutrición anterior. Cuando la captura utiliza cantidades por kilogramo, considera el peso de cada solicitud. Las unidades se conservan y los datos ausentes no se convierten en cero.')
p('El resultado se conserva en el Centro de agentes y se descarga en PDF con resumen, matriz por fecha y nutriente y detalle de las nutriciones incluidas. Varias recetas del mismo día se distinguen; no se suman como si fueran una sola prescripción. El panel y el archivo aplican el mismo alcance de hospital.')
p('Es un análisis descriptivo local de los registros enviados o entregados; no demuestra administración al paciente, respuesta clínica ni relación causal con cambios de peso. No ajusta tratamientos. Si se requiere integrar balances, laboratorio o administración efectiva de una historia clínica, deberán contratarse esos datos y conectores adicionales.')
h('7 6 Agente de soporte químico y clínico', 2)
p('El soporte se integra al flujo de validación de solicitudes y a consultas asociadas a la mezcla. Combina cálculos y reglas locales con una interpretación externa cuando se aporta contexto clínico complementario. El contexto puede incluir antecedentes pertinentes, medicación concomitante, datos de función orgánica, laboratorios y condiciones de preparación, según la captura y fuentes autorizadas.')
p('El código actual permite validar reglas activas sin solicitar IA cuando no se aporta ese contexto complementario. Por ello, un resultado que permita continuar no significa que se haya realizado una revisión clínica completa con un modelo externo. La interfaz y la evidencia de aceptación deben dejar clara la cobertura realmente evaluada.')
p('Cuando se realiza la consulta externa, el servicio utiliza datos estructurados de la mezcla, cálculos, instrucciones y extractos de fuentes institucionales. Los resultados incluyen observaciones, campos afectados, referencias y sugerencias. Los cambios en la prescripción se capturan y confirman por usuarios autorizados; el agente no escribe dosis automáticamente ni autoriza por sí mismo la preparación.')
p('Los controles vinculan la validación con el usuario, contenido, configuración y fuentes, y requieren revalidar cambios relevantes. El sistema distingue bloqueos, revisión pendiente, información y excepciones que requieren autorización médica conforme a las reglas. El diseño de esas excepciones debe aprobarse con el responsable sanitario y quedar cubierto por pruebas específicas.')
p('Existe también un chat de soporte para el superadministrador, separado de los mensajes humanos y de los recibos de validación. No debe confundirse una conversación general con una validación registrada de una solicitud concreta. Las fuentes se cargan y revisan; no se identificó una búsqueda bibliográfica automática que garantice actualidad científica.')
p('Condición de operación: configurar proveedor y modelo, proteger credenciales, aprobar fuentes y reglas, acordar tratamiento de datos clínicos y efectuar evaluación profesional antes de usar el soporte en casos reales. La documentación revisada no acredita validación clínica productiva. La convocatoria debe exigirla como entregable independiente de las pruebas técnicas.')
h('7 7 Ejecución programada y evidencia', 2)
p('Los agentes requieren un proceso programador activo en el servidor. La referencia incluye comandos para ejecutar agentes pendientes y un trabajador dedicado, además de mecanismos para evitar solapamientos. Las reglas pueden ejecutarse manualmente, por horario o tras detectar cambios; el agente clínico se utiliza bajo demanda.')
p('Las ejecuciones deben registrar inicio y fin, usuario o programación, configuración aplicada, ámbito, fuentes consultadas, resultados, errores y límites. El motor actual documenta límites de volumen por ejecución y de hallazgos; no debe presentarse un resultado recortado como una revisión total. El contrato debe establecer la capacidad requerida y el comportamiento ante exceso de datos.')
p('La creación de un nuevo perfil en el Centro permite configurar las herramientas y reglas existentes. Un agente con una capacidad nueva requiere desarrollar e integrar esa herramienta, definir permisos y agregar pruebas. Escribir instrucciones nuevas no crea automáticamente una integración ni otorga acceso a una fuente externa.')
h('8 Integraciones técnicas y gestión de datos')
h('8 1 Interfaces disponibles en la referencia', 2)
b('API móvil autenticada: usuarios y sesión, hospitales, cotizaciones, documentos, pedidos, notificaciones, rutas, ubicación y entregas. Los accesos se resuelven en el servidor común.')
b('API de integración de solicitudes: catálogos por unidad médica, prevalidación, recepción de solicitudes externas, consulta de estado, remisión y documentos. Existe un adaptador asociado a Dr. Sam; no equivale a conectividad universal con cualquier expediente o ERP.')
b('Eventos hacia el sistema conectado: notificaciones de cambio mediante webhooks, con firma, registro de intentos y reintento de fallos. La recepción repetida de una solicitud utiliza mecanismos de idempotencia para evitar duplicados.')
b('Sistema de órdenes de compra: intercambio de datos de orden y recepción de identificadores o folios remotos, condicionado a endpoint y credenciales válidas.')
b('Correo e IA: servicios configurables del servidor. Sus costos, límites, permisos y responsabilidades deben aparecer separados en la propuesta.')
p('Requisito para cotizar: entregar contrato de API, autenticación, autorización por unidad, catálogos y unidades, ejemplos de peticiones y respuestas, códigos de error, control de versiones, límites, tratamiento de adjuntos y procedimiento de conciliación de fallos. Las integraciones deben probarse con el sistema contraparte y no solo con respuestas simuladas.')
h('8 2 Modelo de información y trazabilidad', 2)
p('Las entidades principales son institución, hospital, central, almacén, usuario, rol, puesto, catálogo, presentación, lista de precios, solicitud, paciente registrado en solicitud, mezcla, medicamento o componente, lote, movimiento, inspección, documento, cotización, ruta, entrega, periodo de conciliación, envío, respuesta, factura, pago, programa de capacitación, servicio de mantenimiento y ejecución de agente.')
p('Las relaciones deben permitir recorrer una operación desde su origen comercial o clínico hasta el documento y seguimiento administrativo. Las copias históricas de precios, envíos y resultados evitan que un cambio de catálogo reescriba hechos anteriores. La existencia de estos controles en distintos módulos no demuestra una bitácora universal de cada campo; el proveedor deberá delimitar la cobertura de auditoría y completar lo contratado.')
p('La migración de datos requiere inventario de fuentes, mapeo, limpieza, tratamiento de duplicados, conciliación de saldos y lotes, validación de relaciones hospital–institución y aprobación de resultados. No deben migrarse datos de demostración como operaciones reales. La entrega incluirá diccionario de datos, reglas de retención y procedimiento de exportación.')
h('9 Arquitectura técnica de referencia y requisitos de operación')
p('El proyecto web inspeccionado utiliza PHP y Laravel 10, vistas Blade y componentes Livewire, con JavaScript y estilos compilados mediante Vite y Tailwind. Emplea Eloquent para persistencia, MySQL como configuración principal, Sanctum para tokens de API, Jetstream y Fortify para autenticación, y Spatie para roles y permisos. Incluye bibliotecas para PDF, Excel y mapas. Estas tecnologías describen la referencia; no obligan a un proveedor a usar versiones históricas o una tecnología equivalente sin justificarla.')
p('La solución móvil utiliza React Native y Expo con TypeScript. Las credenciales de IA y de integraciones se administran en servidor. Los procesos automáticos se ejecutan mediante comandos y programador; la configuración de correo y las llamadas externas dependen del ambiente. El repositorio incluye mecanismos de despliegue y pruebas, pero su existencia no acredita que estén conectados a un entorno productivo determinado.')
t(['Área', 'Requisito que debe proponer y demostrar el participante'], [
['Ambientes', 'Desarrollo, pruebas y producción separados; datos sintéticos en pruebas; configuración y secretos propios por ambiente.'],
['Infraestructura', 'Servidor web, runtime soportado, base de datos, almacenamiento de documentos, programador y servicios necesarios dimensionados.'],
['Seguridad', 'HTTPS, autenticación, permisos por acción, aislamiento por hospital, protección de archivos, gestión de sesión y revocación de acceso.'],
['Continuidad', 'Respaldos de base, archivos y configuración; restauración comprobada; objetivos de recuperación y pérdida de datos acordados.'],
['Operación', 'Monitoreo de disponibilidad, errores, correo, tareas programadas, almacenamiento y consumo de servicios externos.'],
['Despliegue', 'Versiones identificables, migraciones controladas, plan de reversión o recuperación y ventanas de mantenimiento.'],
['Rendimiento', 'Pruebas con volúmenes y concurrencia acordados; tiempos de respuesta por proceso; manejo de reportes extensos.'],
['Mantenimiento', 'Actualizaciones de seguridad, dependencias soportadas, correcciones y compatibilidad con navegadores y dispositivos contratados.'],
], [1.28, 5.32])
p('No se asignan cifras de disponibilidad, concurrencia o capacidad como si hubieran sido medidas. La convocatoria deberá establecerlas después de cuantificar hospitales, centrales, usuarios simultáneos, solicitudes diarias, mezclas por solicitud, lotes, documentos, ubicaciones móviles y llamadas de IA. El participante deberá declarar los supuestos de dimensionamiento y el costo de crecimiento.')
h('10 Seguridad privacidad y control de acciones')
p('La información incluye datos personales, clínicos, comerciales y financieros. El diseño debe aplicar acceso mínimo, validación de permisos en servidor y protección equivalente en el portal, API, documentos y agentes. El acceso a una institución no autoriza a consultar hospitales ajenos, y el acceso a una operación no autoriza a ejecutar cualquier transición.')
p('La referencia dispone de autenticación con contraseñas verificadas mediante hash, opciones del framework para doble factor, tokens móviles y controles específicos por organización. Esto no equivale a que el doble factor sea obligatorio para todos o a una evaluación de seguridad aprobada. El proveedor deberá establecer política de credenciales, recuperación, sesiones, bloqueo, revocación y registro de actividades, evitando exposición de contraseñas recuperables en la solución contratada.')
p('Las claves de IA configuradas en el panel se cifran en el servidor y los resultados clínicos sensibles utilizan almacenamiento cifrado específico. Deben gestionarse respaldos de claves, rotación y acceso restringido. No se debe afirmar cifrado integral de toda la base de datos, anonimización completa o retención cero sin una verificación adicional de cada componente y proveedor.')
p('El envío a IA debe declarar qué datos salen, para qué finalidad, a qué proveedor y bajo qué controles. El análisis operativo y el soporte clínico tienen cargas de datos diferentes. Un parámetro para evitar guardar una respuesta recuperable en una API no garantiza ausencia de retención por el proveedor. Los acuerdos, plazos y autorizaciones de tratamiento deben resolverse antes de utilizar información real.')
p('La convocatoria deberá requerir análisis de riesgos, revisión de dependencias, pruebas de acceso indebido, manejo de archivos y entradas maliciosas, protección de secretos y evidencia de corrección. Las obligaciones sanitarias, de privacidad y contractuales aplicables deberán determinarse con el cliente y sus responsables; este documento no atribuye certificaciones o cumplimiento normativo ya comprobado al software.')
h('11 Entregables solicitados a los participantes')
b('Propuesta funcional con matriz de cumplimiento por módulo y proceso, indicando incluido, configurable, desarrollo adicional o no cubierto, junto con la evidencia de demostración.')
b('Arquitectura, modelo de datos, interfaces, ambientes, infraestructura, supuestos de capacidad, seguridad, respaldos, monitoreo y continuidad.')
b('Aplicación web, aplicación móvil y servicios de integración operables, con configuración, catálogos iniciales y perfiles aprobados para el alcance contratado.')
b('Centro de agentes con permisos, reglas, programación, fuentes, resultados, historial y límites; evaluación técnica de cada agente y evaluación profesional separada del soporte clínico.')
b('Formatos PDF y Excel, etiquetas y QR aprobados; reportes con definiciones de cálculo y ejemplos de conciliación contra el dato de origen.')
b('Plan y ejecución de migración, pruebas con datos de ensayo, conciliación de resultados y evidencia de aceptación por usuarios de negocio.')
b('Manuales por perfil, manual técnico, documentación de API, capacitación de administradores y usuarios, y procedimiento de atención de incidentes.')
b('Repositorio, código fuente y artefactos de construcción cuando el modelo de contratación lo incluya; en cualquier modalidad, condiciones claras de licenciamiento, propiedad de datos, exportación y terminación del servicio.')
b('Plan de implementación con hitos, dependencias, responsables, piloto, transición y soporte posterior a la puesta en marcha.')
h('12 Matriz de pruebas de aceptación propuesta')
p('Los siguientes escenarios convierten el alcance en resultados demostrables. El cliente deberá aprobar los datos de ensayo y los resultados esperados antes de la ejecución. Son criterios propuestos para contratar una solución equivalente; no son una declaración de pruebas realizadas en esta revisión.')
t(['ID', 'Escenario', 'Resultado exigible'], [
['AC01', 'Hospital A intenta consultar datos o un PDF de B.', 'Acceso denegado en pantalla y API, sin exponer contenido.'],
['AC02', 'Institución consulta todos sus hospitales y después uno.', 'Totales y detalle corresponden al filtro; no puede modificar operaciones.'],
['AC03', 'Administrador abre navegación y ruta de Superadministrador.', 'Solo Superadministrador accede al panel reservado.'],
['AC04', 'Cotización con varias mezclas y cambio posterior de lista.', 'Cargos por mezcla correctos; el documento guardado conserva su precio.'],
['AC05', 'Se reintenta enviar una cotización a preparación.', 'No se duplican solicitudes ni se altera su desglose de origen.'],
['AC06', 'Solicitud nutricional y solicitud oncológica recorren sus etapas.', 'Validaciones, autorizaciones, lotes, documentos y responsables coherentes.'],
['AC07', 'Dos usuarios consumen una misma existencia disponible.', 'No hay doble consumo ni saldo inconsistente; respuesta clara al conflicto.'],
['AC08', 'Remanente vigente, remanente expirado y merma autorizada.', 'Se aplican reglas y movimientos trazables con unidades correctas.'],
['AC09', 'Stock cae bajo mínimo y el monitor vuelve a ejecutarse.', 'Una sola orden abierta; faltantes comerciales quedan pendientes de revisión.'],
['AC10', 'Mensajero inicia ruta y confirma una parada.', 'La acción queda en servidor y el seguimiento refleja el nuevo estado.'],
['AC11', 'Conciliación de tres hospitales, uno sin remisiones.', 'Dos periodos separados, sin cruces de remisiones ni periodo vacío.'],
['AC12', 'Crear borrador y crear con envío inmediato.', 'El primero queda sin enviar; el segundo llega al hospital sin acción adicional.'],
['AC13', 'Hospital responde con aceptación o cambios.', 'Se conserva origen, motivo y respuesta; la institución puede consultarla.'],
['AC14', 'Pago parcial reportado y después aprobado.', 'Se distingue pendiente de aprobado y se calcula el saldo correcto.'],
['AC15', 'Alumno entrega tarea y presenta examen.', 'Avance persistente y reglas de aprobación demostrables; constancia si se contrata.'],
['AC16', 'Mantenimiento programado con documento y cierre.', 'Servicio, evidencia, responsable y revisión quedan relacionados.'],
['AC17', 'Se revoca a un usuario el permiso de ejecutar un agente.', 'El servidor impide una ejecución nueva, aunque la pantalla siga abierta.'],
['AC18', 'Agente de auditoría detecta una incidencia repetida.', 'Evidencia trazable sin duplicar ni reabrir una resolución humana.'],
['AC19', 'Conciliación automática con fallo y reintento de correo.', 'No duplica periodos; informa el resultado de envío y el del correo por separado.'],
['AC20', 'Comparativo de paciente con varias nutriciones y un dato ausente.', 'Identidad y hospital correctos; unidades preservadas; ausencia distinta de cero.'],
['AC21', 'Validación clínica local y consulta externa opcional.', 'Se identifica la cobertura, hallazgos y autorizaciones realmente aplicadas.'],
['AC22', 'Integración recibe dos veces una misma solicitud.', 'Registro único o conflicto explícito si el contenido cambió.'],
['AC23', 'Restauración de un respaldo en ambiente de ensayo.', 'Se recuperan datos, archivos y configuración dentro de objetivos acordados.'],
['AC24', 'Carga representativa y falla de un servicio externo.', 'Tiempos medidos y degradación controlada conforme al contrato.'],
], [0.55, 2.68, 3.37])
h('13 Forma de cotización y delimitación de alcance')
p('Para comparar propuestas, la oferta deberá desglosarse por plataforma web, app móvil, integraciones, agentes, migración, capacitación, infraestructura, soporte y servicios de terceros. Cada renglón indicará entregable, cantidades o límites incluidos, precio inicial, recurrencia, dependencia y criterio de aceptación. No se solicita una cifra global sin explicación del alcance.')
t(['Partida', 'Información que debe contener la oferta'], [
['Producto y desarrollo', 'Licencias o suscripción, módulos, personalizaciones, reglas, reportes y formatos incluidos.'],
['Aplicación móvil', 'Plataformas y versiones soportadas, pruebas, firma de builds, publicación y mantenimiento.'],
['Agentes e IA', 'Motor local, agentes operativos, conectores de IA, costos de consumo y evaluaciones.'],
['Integraciones', 'Sistema contraparte, operaciones, autenticación, datos, reintentos y prueba conjunta.'],
['Servicios de operación', 'Hosting, base, almacenamiento, respaldos, correo, monitoreo y soporte.'],
['Implementación', 'Levantamiento, parametrización, migración, piloto, capacitación y acompañamiento.'],
['Crecimiento y salida', 'Costo por incremento de uso, entrega o exportación de datos, licencias y dependencia del proveedor.'],
], [1.62, 4.98])
p('Antes de emitir la convocatoria deberán precisarse: número de instituciones y hospitales, centrales y almacenes, usuarios por perfil y simultáneos, mezclas y documentos diarios, antigüedad de datos a migrar, dispositivos e impresoras, sistemas externos, horario de soporte, volumen de correo, consumo previsto de IA y fecha objetivo. Estos parámetros permanecen abiertos porque no fueron proporcionados para esta descripción.')
p('No se fijan plazos, SLA o capacidades como compromisos ya acordados. Cada proveedor propondrá etapas y dependencias; la entidad convocante deberá establecer valores comparables para disponibilidad, tiempo de respuesta, recuperación, soporte y criterios de rechazo de entregables antes de adjudicar.')
h('14 Alcances adicionales que requieren contratación expresa')
p('Para evitar diferencias de interpretación, las siguientes capacidades no deben darse por incluidas únicamente por semejanza con PROMESA Prodifem. Pueden formar parte de la convocatoria si se describen y presupuestan expresamente:')
b('Timbrado fiscal, validación con autoridades tributarias, contabilidad integral, conciliación bancaria y cobros o pagos automáticos.')
b('Historia clínica completa, administración del medicamento al paciente, interoperabilidad HL7 o FHIR y conectores a expedientes distintos de los adaptadores identificados.')
b('Diagnóstico, prescripción o modificación autónoma de dosis por IA; aprobación clínica automática y acreditación sanitaria del sistema.')
b('GPS continuo con la app cerrada, operación offline completa, notificaciones push, firma o foto de recepción, optimización de rutas y sensores de cadena fría.')
b('Integración directa con balanzas, mezcladores, bombas, refrigeradores, lectores o impresoras industriales más allá del formato documental y la prueba contratada.')
b('Pronóstico de demanda, cálculo integral de rentabilidad, auditoría bancaria o evaluación completa de proveedores bajo el nombre de un agente básico.')
b('Certificados de capacitación con firma verificable y validez externa, autenticación corporativa SSO y administración de múltiples clientes como producto SaaS independiente.')
b('Certificaciones, auditorías regulatorias, pruebas de penetración, alta disponibilidad y recuperación ante desastre con niveles garantizados, salvo que se incluyan como entregables medibles.')
h('15 Referencias técnicas de la revisión')
p('Fuentes principales del proyecto web: rutas de administración y API; módulos de solicitudes nutricionales y oncológicas; servicios de inventario, remanentes, precios, compras, conciliación, facturación, distribución, capacitación y mantenimiento; control de acceso institucional; motor y permisos del Centro de agentes; servicios de soporte clínico y validación de reglas. Se utilizó el código local disponible al 9 de diciembre de 2026, con referencia de repositorio 230ff9a y sus cambios presentes en el área de trabajo.')
p('Documentación consultada: agent-center.md, clinical-support.md, quotation-pricing.md, automatic-purchase-orders.md y deployment-vps.md. La documentación histórica se contrastó con servicios actuales, especialmente ClinicalReviewService y ClinicalRuleEvaluator. Las descripciones de agentes se contrastaron con AgentRules y AgentConfiguration para diferenciar objetivos de cobertura ejecutable.')
p('Fuentes principales del proyecto móvil: configuración de la aplicación, mobileApi, App, HospitalScreen, SalesScreen y DeliveryScreen, junto con controladores de autenticación, hospital, ventas, notificaciones y rutas del servidor. La revisión fue de código y documentación; no se efectuaron envíos, cobros, cambios de permisos, consultas a IA ni pruebas con pacientes para elaborar este documento.')

doc = Document()
doc.settings.odd_and_even_pages_header_footer = False
section = doc.sections[0]
section.different_first_page_header_footer = False
section.page_width = Inches(8.5)
section.page_height = Inches(11)
section.top_margin = Inches(.72)
section.bottom_margin = Inches(.72)
section.left_margin = Inches(.95)
section.right_margin = Inches(.95)
section.header_distance = Inches(.28)
section.footer_distance = Inches(.3)
styles = doc.styles
for name in ['Normal', 'Title', 'Subtitle', 'Heading 1', 'Heading 2', 'Heading 3', 'List Bullet']:
    styles[name].font.name = 'Calibri'
    styles[name].font.color.rgb = RGBColor(0, 0, 0)
    styles[name]._element.rPr.rFonts.set(qn('w:eastAsia'), 'Calibri')
    for border in list(styles[name]._element.iter(qn('w:pBdr'))):
        border.getparent().remove(border)
normal = styles['Normal']
normal.font.size = Pt(11)
normal.paragraph_format.line_spacing = 1.1
normal.paragraph_format.space_after = Pt(7)
normal.paragraph_format.widow_control = True
styles['Title'].font.size = Pt(25)
styles['Title'].font.bold = True
styles['Title'].paragraph_format.space_after = Pt(12)
for name, size, before, after in [('Heading 1', 16, 15, 7), ('Heading 2', 12.5, 11, 5)]:
    st=styles[name]; st.font.size=Pt(size); st.font.bold=True
    st.paragraph_format.space_before=Pt(before); st.paragraph_format.space_after=Pt(after)
    st.paragraph_format.keep_with_next=True
styles['List Bullet'].paragraph_format.space_after = Pt(6)
styles['List Bullet'].paragraph_format.line_spacing = 1.08

header = section.header.paragraphs[0]
header.text = 'PROMESA PRODIFEM    |    Alcance técnico y operativo para convocatoria'
header.runs[0].font.size = Pt(8)
header.runs[0].font.color.rgb = RGBColor(0,0,0)
footer = section.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.RIGHT
run = footer.add_run('9 de diciembre de 2026   |   Página '); run.font.size = Pt(8)
fld = OxmlElement('w:fldSimple'); fld.set(qn('w:instr'), 'PAGE'); footer._p.append(fld)

def table(headers, rows, widths):
    tb=doc.add_table(rows=1, cols=len(headers)); tb.alignment=WD_TABLE_ALIGNMENT.CENTER; tb.autofit=False
    pr=tb._tbl.tblPr
    borders=OxmlElement('w:tblBorders')
    for edge in ['top','left','bottom','right','insideH','insideV']:
        el=OxmlElement('w:'+edge); el.set(qn('w:val'),'single'); el.set(qn('w:sz'),'4'); el.set(qn('w:color'),'D9D9D9'); borders.append(el)
    pr.append(borders)
    margins=OxmlElement('w:tblCellMar')
    for edge in ['top','left','bottom','right']:
        el=OxmlElement('w:'+edge); el.set(qn('w:w'),'90'); el.set(qn('w:type'),'dxa'); margins.append(el)
    pr.append(margins)
    for i,w in enumerate(widths): tb.columns[i].width=Inches(w)
    for i, txt in enumerate(headers): tb.rows[0].cells[i].text=txt
    for row in rows:
        cells=tb.add_row().cells
        for i,txt in enumerate(row): cells[i].text=txt
    for ri,row in enumerate(tb.rows):
        trpr=row._tr.get_or_add_trPr()
        cannot=OxmlElement('w:cantSplit'); trpr.append(cannot)
        if ri==0:
            repeat=OxmlElement('w:tblHeader'); trpr.append(repeat)
        for ci,cell in enumerate(row.cells):
            cell.width=Inches(widths[ci]); cell.vertical_alignment=WD_CELL_VERTICAL_ALIGNMENT.CENTER
            shd=OxmlElement('w:shd'); shd.set(qn('w:fill'), '17365D' if ri==0 else ('F4F6F8' if ri%2==0 else 'FFFFFF')); cell._tc.get_or_add_tcPr().append(shd)
            for para in cell.paragraphs:
                para.paragraph_format.space_after=Pt(2); para.paragraph_format.space_before=Pt(1); para.paragraph_format.line_spacing=1.02
                if ri==0: para.paragraph_format.keep_with_next=True
                for run in para.runs:
                    run.font.name='Calibri'; run.font.size=Pt(10)
                    run.font.bold=(ri==0)
                    run.font.color.rgb=RGBColor(255,255,255) if ri==0 else RGBColor(0,0,0)
    spacer=doc.add_paragraph(); spacer.paragraph_format.space_after=Pt(3); spacer.paragraph_format.space_before=Pt(0); spacer.paragraph_format.line_spacing=Pt(1)

for block in blocks:
    if block[0]=='h': doc.add_paragraph(block[2], 'Title' if block[1]==0 else 'Heading '+str(block[1]))
    elif block[0]=='p':
        para=doc.add_paragraph(block[1])
        if block[1].endswith(':'): para.paragraph_format.keep_with_next=True
    elif block[0]=='b': doc.add_paragraph(block[1], 'List Bullet')
    elif block[0]=='t': table(*block[1:])
doc.core_properties.title = 'Descripción técnica y operativa de PROMESA Prodifem'
for para in doc.paragraphs:
    for border in list(para._p.iter(qn('w:pBdr'))):
        border.getparent().remove(border)
doc.core_properties.subject = 'Base de alcance para convocatoria de software web móvil y agentes'
doc.core_properties.author = 'Documento de trabajo para la entidad convocante'
doc.core_properties.keywords = 'PROMESA, Prodifem, Mezclas Pro, convocatoria, alcance técnico, aplicación móvil, agentes'
output = OUT / 'Alcance-tecnico-operativo-PROMESA-Prodifem.docx'
doc.save(output)
Path(__file__).with_name('content.json').write_text(json.dumps(blocks, ensure_ascii=False, indent=2), encoding='utf-8')
word_count = sum(len(str(item).split()) for item in blocks)
print(json.dumps({'path':str(output),'approx_words':word_count,'blocks':len(blocks)}, ensure_ascii=False))
