from pathlib import Path
import hashlib, json, xml.etree.ElementTree as ET
from collections import defaultdict
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.enum.style import WD_STYLE_TYPE
from bid_content import BLOCKS, REQUIREMENTS, ACCEPTANCE
from evidence_catalog import collect, ROOT, WORK

OUT=ROOT/'output/documentos/Expediente-tecnico-Prodifem'
OUT.mkdir(parents=True,exist_ok=True)
EVIDENCE=collect()
(WORK/'evidence.json').write_text(json.dumps(EVIDENCE,ensure_ascii=False,indent=2),encoding='utf8')
BASE=ROOT/'output/documentos/Alcance-tecnico-operativo-PROMESA-Prodifem.docx'

def field(p, text):
    el=OxmlElement('w:fldSimple'); el.set(qn('w:instr'),text); p._p.append(el)

def setup(label):
    d=Document(); d.settings.odd_and_even_pages_header_footer=False
    sec=d.sections[0]; sec.different_first_page_header_footer=False
    sec.page_width=Inches(8.5); sec.page_height=Inches(11)
    sec.left_margin=sec.right_margin=Inches(.85)
    sec.top_margin=Inches(.7); sec.bottom_margin=Inches(.67)
    sec.header_distance=Inches(.27); sec.footer_distance=Inches(.27)
    styles=d.styles
    for name in ['Normal','Title','Subtitle','Heading 1','Heading 2','List Bullet','Header','Footer']:
        st=styles[name]; st.font.name='Calibri'; st.font.color.rgb=RGBColor(0,0,0)
        st.font.size=Pt(11)
        for el in list(st._element.iter(qn('w:pBdr'))): el.getparent().remove(el)
    styles['Normal'].paragraph_format.line_spacing=1.08
    styles['Normal'].paragraph_format.space_after=Pt(7)
    styles['Normal'].paragraph_format.widow_control=True
    styles['Title'].font.size=Pt(25); styles['Title'].font.bold=True
    styles['Title'].paragraph_format.space_after=Pt(13)
    for n,size in [('Heading 1',15),('Heading 2',12)]:
        st=styles[n]; st.font.size=Pt(size); st.font.bold=True
        st.paragraph_format.keep_with_next=True
        st.paragraph_format.space_before=Pt(13); st.paragraph_format.space_after=Pt(6)
    styles['List Bullet'].paragraph_format.space_after=Pt(5)
    code=styles.add_style('Codigo fuente',WD_STYLE_TYPE.PARAGRAPH)
    code.font.name='Consolas'; code.font.size=Pt(8.5); code.font.color.rgb=RGBColor(0,0,0)
    code.paragraph_format.space_before=Pt(0); code.paragraph_format.space_after=Pt(0)
    code.paragraph_format.line_spacing=Pt(10.4); code.paragraph_format.widow_control=False
    code.paragraph_format.keep_together=True
    meta=styles.add_style('Referencia tecnica',WD_STYLE_TYPE.PARAGRAPH)
    meta.font.name='Calibri'; meta.font.size=Pt(9)
    meta.paragraph_format.space_after=Pt(3)
    meta.paragraph_format.keep_with_next=True
    header=sec.header.paragraphs[0]; header.text='PROMESA PRODIFEM    |    '+label
    header.runs[0].font.size=Pt(8)
    f=sec.footer.paragraphs[0]; f.alignment=WD_ALIGN_PARAGRAPH.RIGHT
    r=f.add_run('9 de diciembre de 2026    |    Página '); r.font.size=Pt(8)
    field(f,'PAGE')
    d.core_properties.author='Prodifem'
    d.core_properties.subject='Expediente técnico para participación en convocatoria'
    return d

def add_table(d,headers,rows,widths):
    tb=d.add_table(rows=1,cols=len(headers));tb.alignment=WD_TABLE_ALIGNMENT.CENTER;tb.autofit=False
    pr=tb._tbl.tblPr
    borders=OxmlElement('w:tblBorders')
    for edge in ['top','left','bottom','right','insideH','insideV']:
        el=OxmlElement('w:'+edge);el.set(qn('w:val'),'single');el.set(qn('w:sz'),'4');el.set(qn('w:color'),'D9D9D9');borders.append(el)
    pr.append(borders)
    margins=OxmlElement('w:tblCellMar')
    for side in ['top','bottom','left','right']:
        el=OxmlElement('w:'+side);el.set(qn('w:w'),'85');el.set(qn('w:type'),'dxa');margins.append(el)
    pr.append(margins)
    for i,w in enumerate(widths):tb.columns[i].width=Inches(w)
    for i,s in enumerate(headers):tb.rows[0].cells[i].text=s
    for row in rows:
        cells=tb.add_row().cells
        for i,s in enumerate(row):cells[i].text=str(s)
    for ri,row in enumerate(tb.rows):
        trpr=row._tr.get_or_add_trPr();trpr.append(OxmlElement('w:cantSplit'))
        if ri==0:trpr.append(OxmlElement('w:tblHeader'))
        for ci,cell in enumerate(row.cells):
            cell.width=Inches(widths[ci]);cell.vertical_alignment=WD_CELL_VERTICAL_ALIGNMENT.CENTER
            shd=OxmlElement('w:shd');shd.set(qn('w:fill'),'17365D' if ri==0 else ('F3F5F7' if ri%2==0 else 'FFFFFF'));cell._tc.get_or_add_tcPr().append(shd)
            for para in cell.paragraphs:
                para.paragraph_format.line_spacing=1.02
                para.paragraph_format.space_before=Pt(1);para.paragraph_format.space_after=Pt(2)
                if ri==0:para.paragraph_format.keep_with_next=True
                for run in para.runs:
                    run.font.size=Pt(9.5);run.font.bold=(ri==0)
                    run.font.color.rgb=RGBColor(255,255,255) if ri==0 else RGBColor(0,0,0)
    spacer=d.add_paragraph();spacer.paragraph_format.space_after=Pt(1);spacer.paragraph_format.line_spacing=Pt(1)

def para(d,s,style=None):
    p=d.add_paragraph(s,style)
    if s.endswith(':'):p.paragraph_format.keep_with_next=True
    return p

def render_blocks(d,blocks):
    for b in blocks:
        if b[0]=='h':para(d,b[2],'Title' if b[1]==0 else 'Heading '+str(b[1]))
        elif b[0]=='p':para(d,b[1])
        elif b[0]=='b':para(d,b[1],'List Bullet')
        elif b[0]=='t':add_table(d,*b[1:])

def clean(d):
    for element in list(d.element.iter(qn('w:pBdr'))):element.getparent().remove(element)

main=setup('Propuesta técnica de participación')
render_blocks(main,BLOCKS);clean(main)
main.core_properties.title=BLOCKS[0][2]
main.save(OUT/'01-Propuesta-tecnica-y-matriz-de-cumplimiento.docx')

annex=setup('Evidencia técnica y transcripciones de código')
para(annex,'Anexo técnico de código y evidencia de PROMESA Prodifem','Title')
para(annex,'Sustento verificable de la propuesta para el sistema web la aplicación móvil y el Centro de agentes')
para(annex,'Evento: [PENDIENTE] · Entidad convocante: [PENDIENTE] · Numeral: [PENDIENTE]')
para(annex,'Participante: Prodifem · Versión 1 · 9 de diciembre de 2026')
para(annex,'1 Finalidad y método de identificación','Heading 1')
para(annex,'Este anexo presenta evidencia del diseño y de la implementación que sustenta la propuesta técnica. Incluye 25 transcripciones de código de las funciones relevantes del servidor y de la aplicación móvil, su relación con requisitos y pruebas de aceptación, una explicación de lo que demuestra cada control y el resultado íntegro resumido de la corrida seleccionada de pruebas.')
para(annex,'Cada evidencia E identifica repositorio, ruta relativa, líneas originales y huella SHA256 del archivo fuente. Los números al inicio de las líneas son referencias editoriales y no forman parte del código. El texto del fragmento se toma directamente del archivo; los saltos visuales por ancho de página no cambian el texto de origen. Cuando un extracto empieza o termina dentro de una función, se presenta como fragmento continuo y no como un programa autónomo completo.')
para(annex,'Las transcripciones preservan comentarios e identificadores originales. Se excluyen archivos de credenciales, configuraciones secretas y datos de operación. La ruta relativa se resuelve contra el proyecto web mezclaspro o el proyecto móvil mezclaspro_mobile. No se transfieren mediante este anexo derechos ni licencias diferentes de las que se pacten en la contratación.')
para(annex,'La base web se identifica con el commit 230ff9a5aaa4615691036eacc96de59ec32b2bed y los cambios locales presentes al integrar la evidencia. Por ello, las huellas de cada archivo, y no únicamente el commit, identifican el contenido transcrito. La evidencia móvil se identifica mediante sus rutas y huellas. Una modificación posterior exige actualizar la evidencia y repetir las pruebas afectadas.')
para(annex,'Documento de alcance de referencia: Descripción técnica y operativa de PROMESA Prodifem, versión 1 del 9 de diciembre de 2026, 19 páginas. Huella SHA256 de ese archivo:',None)
para(annex,hashlib.sha256(BASE.read_bytes()).hexdigest(),'Referencia tecnica')
para(annex,'2 Índice de controles transcritos','Heading 1')
add_table(annex,['Evidencia','Control','Relación'],[[e['id'],e['title'],e['requirements']] for e in EVIDENCE],[.65,4.45,1.7])
para(annex,'3 Transcripciones y explicación técnica','Heading 1')
para(annex,'La lectura de cada fragmento debe considerar la autorización de entrada, las validaciones, la transacción o persistencia y la salida del flujo completo. Los ejemplos acreditan la existencia del control mostrado; sus límites y las verificaciones pendientes se declaran junto a la evidencia. La propuesta y este anexo deben conservarse vinculados.')
for e in EVIDENCE:
    para(annex,e['id']+' '+e['title'],'Heading 2')
    para(annex,e['proof'])
    para(annex,('Proyecto web' if e['repo']=='web' else 'Proyecto móvil')+' · '+e['path'],'Referencia tecnica')
    para(annex,f"Líneas {e['start']} a {e['end']} · {e['requirements']}",'Referencia tecnica')
    para(annex,'SHA256 del archivo '+e['file_sha256'],'Referencia tecnica')
    for n,line in enumerate(e['code'].split('\n'),e['start']):
        para(annex,f'{n:04}  '+line,'Codigo fuente')
    p=para(annex,'Alcance de la evidencia: '+e['limit']);p.paragraph_format.space_before=Pt(7)

para(annex,'4 Informe de ejecución de pruebas seleccionadas','Heading 1')
para(annex,'Se ejecutó una selección de pruebas existentes para aportar evidencia adicional al análisis del código. La corrida se realizó el 9 de diciembre de 2026 con PHPUnit 10.5.65 y PHP 8.3.13. La configuración temporal forzó APP_ENV testing, DB_CONNECTION sqlite, DB_DATABASE :memory:, caché array, sesión array y correo array. Los escenarios de agentes operativos utilizaron Mail fake y bloqueo de peticiones HTTP no simuladas. La prueba de webhooks define su simulación HTTP, aunque quedó impedida por la preparación del esquema.')
para(annex,'El resultado fue 163 casos, 2095 aserciones, 133 casos sin fallo ni error, 11 fallos de aserción y 19 errores, sin casos omitidos. Duración informada por PHPUnit: 24.901 segundos; memoria informada: 118 MB. Estas cifras describen esa ejecución local, no capacidad de carga, tiempo de respuesta del sistema ni cobertura porcentual del código. El resultado global requiere subsanación.')
results=ET.parse(WORK/'results.xml').getroot()
stats=defaultdict(lambda:[0,0,0,0,0])
for case in results.iter('testcase'):
    s=stats[case.get('class').split('\\')[-1]];s[0]+=1
    for pos,tag in [(2,'failure'),(3,'error'),(4,'skipped')]:
        s[pos]+=case.find(tag) is not None
    s[1]+=all(case.find(tag) is None for tag in ['failure','error','skipped'])
add_table(annex,['Clase','Casos','Sin fallo ni error','Fallos','Errores'],[[name,*s[:4]] for name,s in stats.items()],[3.25,.65,1.3,.7,.9])
para(annex,'4 1 Diagnóstico y plan de cierre','Heading 2')
para(annex,'V01 corresponde a HospitalConciliationSubmissionTest: 59 casos, con 3 fallos y 2 errores. Los errores incluyen una expectativa de paginación cuyo objeto resultó null; los fallos incluyen una respuesta 500 y diferencias en la vista o datos esperados. Debe revisarse la correspondencia entre el comportamiento actual, la fixture y las expectativas de prueba antes de clasificar la causa definitiva. Se requiere repetir la clase y el recorrido funcional de conciliación después del cierre.')
para(annex,'V02 corresponde a QuotationPreparationTest: 23 casos, con 8 fallos y 1 error. Se observaron respuestas 500, diferencia de redirección y ausencia de una solicitud nutricional esperada. El siguiente paso es reproducir cada categoría y modo comercial, identificar la causa en aplicación o datos de ensayo y corregirla. No procede declarar aprobado el flujo completo cotización–preparación a partir de la sola existencia de E04.')
para(annex,'V03 reúne los 16 errores de MedicineRemainderServiceTest, DrSamWebhookRetryTest y ClinicalRuleEvaluatorTest. La preparación de sus tablas requiere Doctrine DBAL para una alteración de columna en SQLite y esa dependencia no estaba disponible en el entorno utilizado. Los escenarios no alcanzaron una conclusión funcional. Se necesita un entorno de pruebas compatible, repetirlos y registrar resultados. No se instalaron dependencias ni se modificó la aplicación para ocultar o eliminar esta condición durante la documentación.')
para(annex,'La corrida no demuestra la operación en MySQL productivo, bloqueos concurrentes reales, publicación Android o iOS, comportamiento con la app cerrada, capacidad de tráfico, restauración ni eficacia clínica. Las pruebas AC01 a AC24 de la propuesta incorporan esas demostraciones donde corresponden. La aceptación exige resultados observados y aprobados por el cliente, conservando evidencia de las correcciones.')
para(annex,'4 2 Reproducción controlada de la evidencia','Heading 2')
para(annex,'La selección contiene las catorce clases de la tabla. Para reproducirla se generará una configuración PHPUnit específica con bootstrap del proyecto, base SQLite en memoria y rutas de caché y resultados del ensayo. Debe verificarse que el archivo no apunte a una base operativa. En el ambiente de referencia se utilizó el siguiente comando relativo a la raíz del proyecto:')
para(annex,'php vendor/phpunit/phpunit/phpunit --configuration tmp/licitacion/phpunit-evidence.xml --log-junit tmp/licitacion/results.xml --colors=never','Codigo fuente')
para(annex,'La configuración de ensayo y el reporte JUnit se identifican con sus huellas, para distinguir una corrida posterior de la documentada. El resultado debe conservarse completo; un resumen que omita fallos no representa esta ejecución.')
for path in ['phpunit-evidence.xml','results.xml']:
    para(annex,path+' · SHA256 '+hashlib.sha256((WORK/path).read_bytes()).hexdigest(),'Referencia tecnica')
para(annex,'5 Fuentes complementarias y trazabilidad de la oferta','Heading 1')
para(annex,'Los siguientes archivos complementan los fragmentos transcritos para revisar configuración, reglas y flujos completos. Se identifican por ruta, sin atribuir a su existencia una prueba de aceptación aprobada.')
sources=[
('Configuración y catálogo de agentes','app/Services/Agents/AgentConfiguration.php'),
('Reglas de auditoría','app/Services/Agents/AgentRules.php'),
('Frecuencias y periodo automático','app/Services/Agents/OperationalAgents.php'),
('Notificación de conciliaciones','app/Services/Agents/ConciliationDeliveryMailer.php'),
('Consulta de periodos y remisiones','app/Services/ConciliationPeriodData.php'),
('Herramientas institucionales','app/Services/InstitutionHospitalActivity.php'),
('Precios y facturación','app/Services/InstitutionBillingPricingService.php'),
('Reglas de aprendizaje','app/Support/TrainingLearningProgress.php'),
('API y filtros de acceso','routes/api.php'),
('Documentación operativa de agentes','docs/agent-center.md'),
]
add_table(annex,['Área','Ruta relativa del proyecto web'],[list(s) for s in sources],[1.8,5])
para(annex,'Para cada entrega de software se recomienda conservar un manifiesto que relacione versión, fecha, archivos, migraciones, configuración, requisitos afectados y pruebas. El uso de SHA256 identifica contenido; no constituye por sí solo firma del representante, registro de autoría ni autorización para publicar información confidencial.')
para(annex,'6 Registro de conformidad de la evidencia','Heading 1')
para(annex,'Responsable técnico de Prodifem: [PENDIENTE] · Versión ofertada: [PENDIENTE DE FIJAR] · Fecha de revisión: [PENDIENTE] · Firma: [PENDIENTE].')
para(annex,'Responsable de evaluación de la entidad convocante: [PENDIENTE] · Numeral relacionado: [PENDIENTE] · Resultado de revisión y observaciones: [PENDIENTE].')
clean(annex);annex.core_properties.title='Anexo técnico de código y evidencia de PROMESA Prodifem'
annex.save(OUT/'02-Anexo-tecnico-codigo-y-evidencia.docx')
(WORK/'build-summary.json').write_text(json.dumps({'requirements':len(REQUIREMENTS),'acceptance':len(ACCEPTANCE),'excerpts':len(EVIDENCE),'source_lines':sum(e['end']-e['start']+1 for e in EVIDENCE),'files':[str(p) for p in OUT.glob('*.docx')]},ensure_ascii=False,indent=2),encoding='utf8')
print((WORK/'build-summary.json').read_text(encoding='utf8'))
