from pathlib import Path
import hashlib, json, subprocess

ROOT=Path('C:/laragon/www/mezclaspro')
MOBILE=Path('C:/laragon/www/mezclaspro_mobile')
WORK=ROOT/'tmp/licitacion'

# Contiguous original source ranges. The document adds line numbers, not source modifications.
SPECS=[
('E01','Reserva del panel de Superadministrador','web','routes/admin.php',234,246,
 'R01 y AC03','La ruta agrupa las operaciones reservadas bajo el middleware del rol Super Admin. El control se ejecuta en servidor y complementa la visibilidad del menú.',
 'Esta declaración cubre el grupo mostrado; la revisión de rutas restantes y la prueba con cada perfil forman parte de la aceptación.'),
('E02','Alcance institucional actualizado','web','app/Models/User.php',107,128,
 'R02 y AC01 AC02','La pertenencia de hospitales se consulta desde la relación con la institución. El filtro seleccionado se intersecta con el conjunto autorizado y la consulta individual verifica pertenencia.',
 'Cada controlador y exportación debe usar el alcance. El fragmento no sustituye la prueba de todos los endpoints.'),
('E03','Consulta institucional y filtro por hospital','web','app/Http/Middleware/InstitutionReadOnlyAccess.php',41,59,
 'R02 y AC02','El middleware restringe las operaciones generales a métodos de lectura y a rutas permitidas. Rechaza un hospital ajeno y conserva el filtro válido en el contexto de la petición.',
 'Las acciones delegadas de agentes se autorizan por separado en el mismo middleware y por AgentAccess. La regla de solo consulta aplica a la operación general.'),
('E04','Conservación del precio de cotización por mezcla','web','app/Services/QuotationPreparationService.php',294,311,
 'R04 y AC04 AC05','La preparación toma las líneas de la copia comercial guardada. Distingue cargos de servicio por mezcla y conserva el identificador, folio y total de origen.',
 'Debe cerrarse la incidencia de pruebas de preparación descrita en el informe de ejecución antes de declarar aprobado el recorrido completo.'),
('E05','Existencia disponible y movimiento de salida','web','app/Services/OncologicMedicationInventoryService.php',226,264,
 'R07 y AC07','La disponibilidad descuenta las reservas. El servicio rechaza insuficiencia y registra cantidades anteriores y posteriores, lote, central, almacén, usuario y mezcla de referencia.',
 'El fragmento pertenece al consumo de una selección bloqueada dentro del servicio; la concurrencia y el redondeo se deben demostrar con casos representativos.'),
('E06','Consumo trazable de remanentes','web','app/Services/MedicineRemainderService.php',94,124,
 'R08 y AC08','El consumo usa la colección disponible de remanentes, reduce el volumen sin hacerlo negativo y conserva un movimiento con referencia a la operación que lo utilizó.',
 'La vigencia proviene de configuración y datos. La batería específica de remanentes quedó bloqueada por una dependencia de migración en el entorno de ensayo.'),
('E07','Reposición por mínimos y máximos','web','app/Services/AutomaticPurchaseOrderService.php',49,71,
 'R09 y AC09','La orden se propone solo por debajo del mínimo, con configuración válida. Se calcula la cantidad para alcanzar el máximo y no se reescribe una orden que ya superó la revisión.',
 'La propuesta conserva el estado de precios pendientes. Su generación no equivale al envío ni a la aceptación comercial del proveedor.'),
('E08','Separación de periodos y validación de remisiones','web','app/Services/ConciliationPeriodWriter.php',38,65,
 'R11 R12 y AC11 AC12','Bajo la transacción del método create se releen las remisiones y se verifican versión, hospital y pertenencia previa. La agrupación crea un periodo separado por hospital y guarda sus partidas.',
 'El mismo método incluye clave de creación y huella para reintentos. El fragmento debe evaluarse con el contexto completo; no es un script autónomo.'),
('E09','Envío automático con alcance e idempotencia','web','app/Services/Agents/AutomaticConciliation.php',54,83,
 'R23 y AC19','Cada ciclo serializa la operación por institución y hospital, detecta entregas previas, excluye remisiones ya asignadas o enviadas y reutiliza el servicio de creación con envío inmediato. Registra los destinatarios cuando el correo está activado.',
 'No se acredita recepción efectiva del correo mediante este bloque. Se requiere transporte configurado, registro de intentos y prueba con destinatarios de ensayo.'),
('E10','Permisos por usuario rol y puesto','web','app/Services/Agents/AgentAccess.php',22,48,
 'R21 y AC17','Un permiso individual sustituye la combinación de rol y puesto. Sin permiso de consulta no hay acceso efectivo. La comprobación consulta membresías y permisos vigentes antes de autorizar la acción.',
 'Este control no concede acceso al panel reservado ni permite consultar hospitales fuera del ámbito del usuario.'),
('E11','Interpretación opcional y hallazgos persistentes','web','app/Services/Agents/AgentRunner.php',91,116,
 'R22 y AC18','La interpretación externa es una fase opcional de hallazgos ya calculados. El almacenamiento usa una huella por regla y registro para actualizar evidencia sin deshacer una resolución humana.',
 'Los agentes de auditoría escriben sus propios resultados. Los agentes operativos de envío tienen otro servicio y autorizaciones específicas.'),
('E12','Selección del paciente y aislamiento del comparativo','web','app/Services/Agents/PatientNutritionComparison.php',23,53,
 'R24 y AC20','El agente valida permiso, hospital, fechas e identidad. Consulta únicamente solicitudes entregadas o finalizadas del hospital elegido y rechaza un volumen mayor de mil nutriciones.',
 'El alcance es el registro de nutriciones del sistema. No equivale a historia clínica integral ni demuestra administración del medicamento.'),
('E13','Cálculo de cantidades y concentración nutricional','web','app/Services/Agents/PatientNutritionComparison.php',74,90,
 'R24 y AC20','La cantidad total considera peso cuando la modalidad y unidad lo requieren. La concentración se expresa por 100 mL y las diferencias se calculan respecto al registro anterior, conservando valores ausentes como null.',
 'La interpretación es descriptiva. Los valores y unidades requieren validación profesional y no originan cambios automáticos de tratamiento.'),
('E14','Reglas locales y consulta clínica opcional','web','app/Services/Clinical/ClinicalReviewService.php',40,73,
 'R05 R25 y AC21','El servicio incorpora evaluación local de reglas nutricionales. Solo solicita análisis externo cuando se aportó contexto clínico complementario y el agente está disponible dentro de los límites de fuentes.',
 'Un resultado sin bloqueos de reglas locales no prueba una revisión clínica externa completa. La batería de reglas quedó pendiente por preparación del esquema de ensayo.'),
('E15','Vinculación de validación con el envío','web','app/Services/Clinical/ClinicalReviewService.php',358,376,
 'R05 R25 y AC21','El envío comprueba usuario, tipo, propósito, caducidad, uso previo y huellas de sesión, contenido, fuentes y contexto. Cambios relevantes obligan a validar de nuevo.',
 'La autorización profesional de excepciones se registra en el resto del método. Las huellas prueban correspondencia de contenido, no corrección médica.'),
('E16','Autenticación móvil y emisión de token','web','app/Http/Controllers/Api/Mobile/MobileAuthController.php',15,51,
 'R18 y AC10','La API valida entradas, verifica el hash de la contraseña y el acceso activo al módulo. Sustituye el token móvil del mismo nombre y devuelve una sesión Bearer para solicitudes posteriores.',
 'El token necesita HTTPS y protección del dispositivo. La presencia de este método no acredita por sí sola MFA obligatorio o políticas corporativas de sesión.'),
('E17','Cliente móvil autenticado y control de espera','mobile','src/mobileApi.ts',78,113,
 'R18 R19 y AC10','La app usa una función común para enviar JSON y adjuntar el token. Define un tiempo límite de espera y comunica errores de conexión, servidor o validación al usuario.',
 'La URL de producción y el transporte HTTPS deben parametrizarse. Este código no implementa una cola persistente de operación offline.'),
('E18','Almacenamiento de sesión en la aplicación','mobile','App.tsx',23,45,
 'R18 y AC10','La aplicación nativa usa SecureStore para leer, guardar y eliminar el token. El código distingue explícitamente la alternativa web con localStorage.',
 'El almacenamiento web y el nativo tienen propiedades diferentes. La evaluación de seguridad de publicación debe considerar plataforma, expiración y revocación.'),
('E19','Seguimiento de ubicación durante el recorrido','mobile','App.tsx',305,321,
 'R10 R20 y AC10','La app registra un observador de ubicación con intervalo solicitado de treinta segundos y distancia de veinticinco metros. Envía coordenadas y precisión para el recorrido elegido.',
 'La frecuencia efectiva depende del dispositivo y la conexión. El fragmento no acredita GPS continuo con la app cerrada ni entrega diferida garantizada.'),
('E20','Integración externa y repetición de solicitudes','web','app/Services/Integrations/DrSam/ExternalMixtureRequestService.php',18,44,
 'R26 y AC22','La recepción identifica una unidad activa y calcula una huella del contenido. Una clave repetida devuelve el registro existente si el contenido coincide y genera conflicto si cambió; las solicitudes nuevas pasan prevalidación.',
 'La autenticación y el alcance de unidades se aplican en la ruta y middleware de la integración. La concurrencia debe verificarse con el esquema y restricciones desplegados.'),
('E21','Notificación externa firmada y registro de entrega','web','app/Services/Integrations/DrSam/DrSamWebhookNotifier.php',67,101,
 'R26 y AC22','El webhook firma el cuerpo y la marca de tiempo con HMAC SHA256, aplica tiempos límite y conserva intento, estado HTTP y fecha. El sistema receptor debe verificar la firma y controlar repetición.',
 'La clave no se transcribe. La ejecución de pruebas del webhook quedó pendiente por preparación del esquema; no se acredita interoperabilidad en producción.'),
('E22','Evaluación persistente de exámenes','web','app/Http/Controllers/Admin/TrainingLearningController.php',146,172,
 'R16 y AC15','El controlador comprueba alumno e intento, bloquea la asignación, conserva el primer resultado enviado y calcula la puntuación sobre la copia del examen. Después sincroniza el avance.',
 'La prueba de aprobación académica no acredita emisión de un certificado con firma o validez externa; ese entregable debe definirse y probarse.'),
('E23','Cierre documental de mantenimiento','web','app/Http/Controllers/Admin/MaintenanceWorkspaceController.php',205,215,
 'R17 y AC16','El cierre ocurre dentro de una transacción, requiere servicio realizado y documento cuando es obligatorio, y conserva fecha y revisor. Rechaza cierres repetidos.',
 'Registrar el cierre no sustituye la calificación física del equipo ni la acreditación del prestador del servicio.'),
('E24','Descarga del reporte con autorización','web','app/Http/Controllers/Admin/AgentNutritionReportController.php',13,18,
 'R24 y AC20','El controlador vuelve a autorizar el acceso al informe antes de construir el PDF a partir del resultado guardado. La respuesta ofrece un archivo descargable.',
 'La autorización detallada se encuentra en PatientNutritionComparison authorizeReport y vuelve a comprobar permiso y alcance hospitalario.'),
('E25','Prueba de separación y seguimiento de conciliaciones','web','tests/Feature/OperationalAgentsTest.php',49,71,
 'R23 y AC19','La prueba crea envíos de dos hospitales, comprueba periodo y pertenencia, repite la ejecución para verificar ausencia de duplicados y registra una respuesta del hospital para comprobar el seguimiento.',
 'Es evidencia automatizada con datos de ensayo y correo simulado. Su resultado forma parte del informe de ejecución y no sustituye aceptación del cliente.'),
]

def collect():
    result=[]
    bounds={'E03':(39,53),'E06':(95,119),'E07':(50,70),'E08':(39,65),'E10':(23,48),
            'E11':(93,114),'E12':(23,55),'E16':(15,52),'E17':(79,113),'E20':(18,45),
            'E21':(67,104),'E24':(13,19),'E25':(50,71)}
    for eid,title,repo,path,start,end,req,proof,limit in SPECS:
        start,end=bounds.get(eid,(start,end))
        root=ROOT if repo=='web' else MOBILE
        src=root/path; raw=src.read_bytes(); lines=raw.decode('utf-8-sig').splitlines()
        assert 0 < start <= end <= len(lines), (eid,len(lines))
        fragment='\n'.join(lines[start-1:end])
        result.append(dict(id=eid,title=title,repo=repo,path=path,start=start,end=end,
                           requirements=req,proof=proof,limit=limit,code=fragment,
                           file_sha256=hashlib.sha256(raw).hexdigest(),
                           fragment_sha256=hashlib.sha256(fragment.encode('utf-8')).hexdigest()))
    return result

if __name__=='__main__':
    entries=collect()
    (WORK/'evidence.json').write_text(json.dumps(entries,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps({'excerpts':len(entries),'lines':sum(e['end']-e['start']+1 for e in entries)},ensure_ascii=False))
