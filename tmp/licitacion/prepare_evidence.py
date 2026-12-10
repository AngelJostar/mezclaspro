from pathlib import Path
import xml.etree.ElementTree as ET

ROOT = Path('C:/laragon/www/mezclaspro')
WORK = ROOT / 'tmp/licitacion'
WORK.mkdir(parents=True, exist_ok=True)
tree = ET.parse(ROOT / 'phpunit.xml')
root = tree.getroot()
root.set('bootstrap', str(ROOT / 'vendor/autoload.php'))
root.set('cacheDirectory', str(WORK / 'phpunit-cache'))
suites = root.find('testsuites')
suites.clear()
suite = ET.SubElement(suites, 'testsuite', name='Evidencia tecnica seleccionada')
names = ['InstitutionPortalTest', 'InstitutionToolsTest', 'AgentAccessTest', 'OperationalAgentsTest',
         'HospitalConciliationSubmissionTest', 'QuotationPreparationTest', 'MedicineRemainderServiceTest',
         'MobileSalesQuotationTest', 'TrainingLearningTest', 'MaintenanceWorkspaceTest',
         'DrSamWebhookRetryTest', 'ClinicalRuleEvaluatorTest']
for name in names:
    ET.SubElement(suite, 'file').text = str(ROOT / f'tests/Feature/{name}.php')
for name in ['QuotationDocumentTest', 'MixtureIntegrationStatusTest']:
    ET.SubElement(suite, 'file').text = str(ROOT / f'tests/Unit/{name}.php')
settings = {'APP_ENV':'testing','DB_CONNECTION':'sqlite','DB_DATABASE':':memory:',
            'CACHE_DRIVER':'array','SESSION_DRIVER':'array','MAIL_MAILER':'array',
            'APP_CONFIG_CACHE':str(WORK / 'no-cached-config.php')}
php = root.find('php')
for name,value in settings.items():
    entry = next((e for e in php if e.get('name') == name), None)
    if entry is None: entry = ET.SubElement(php, 'env', name=name)
    entry.set('value',value); entry.set('force','true')
source = root.find('source')
if source is not None: root.remove(source)
tree.write(WORK / 'phpunit-evidence.xml', encoding='utf-8', xml_declaration=True)
print('Prepared isolated SQLite in-memory test configuration for 14 selected classes')
