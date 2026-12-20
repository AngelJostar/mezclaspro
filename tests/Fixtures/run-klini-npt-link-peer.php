<?php

// Test transport only: a private CLI subprocess, no listening socket.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== ':memory:') {
    exit(1);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\KliniNptLinkHospital;

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array']);
[$admin, $client] = KliniNptLinkHospital::seed();
foreach ([
    'nutri_medicine_lists' => ['name'], 'nutri_medicine_list_items' => ['precio_ml', 'charge_by'],
    'nutrition_medicines_catalog' => ['denominacion_generica', 'category_id', 'input_id'],
    'nutrition_medicine_presentations' => ['denominacion_comercial', 'presentacion', 'presentacion_ml'],
] as $table => $columns) {
    Schema::table($table, function (Blueprint $schema) use ($columns) {
        foreach ($columns as $column) $schema->string($column)->nullable();
    });
}
(require database_path('migrations/2026_10_02_000002_create_hospital_salesperson_table.php'))->up();
foreach (['categories', 'inputs', 'price_list_additional_charges', 'solicituds'] as $table) {
    Schema::create($table, function (Blueprint $schema) use ($table) {
        $schema->id();
        foreach (match ($table) {
            'price_list_additional_charges' => ['price_list_type', 'price_list_id', 'name', 'amount', 'is_active', 'iva_included'],
            'categories' => ['name'], 'inputs' => ['description'], default => [],
        } as $column) $schema->string($column)->nullable();
    });
}
DB::table('clientes')->insert(['id' => 1, 'nombre' => 'Institución QA']);
DB::table('cliente_hospital')->insert(['hospital_id' => $client->hospital_id, 'cliente_id' => 1]);
DB::table('nutri_medicine_lists')->where('id', 1)->update(['name' => 'Lista QA']);
Auth::guard('web')->logout();
$token = $client->createToken('test only', ['npt-links:manage', 'catalogs:read'])->plainTextToken;
$adminToken = $client->createToken('test admin only', ['npt-links:activate'])->plainTextToken;
$kernel = $app->make(HttpKernel::class);

function reply(array $data): void
{
    fwrite(STDOUT, json_encode($data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

reply(['token' => $token, 'admin_token' => $adminToken, 'hospital_id' => $client->hospital_id]);
while (($line = fgets(STDIN)) !== false) {
    $message = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    $method = $message['method'];
    $path = $message['path'];
    $decision = $method === 'POST' && preg_match('~^/admin/superadministrador/vinculos-klini-npt/[0-9a-f-]+$~i', $path);
    $price = $method === 'PATCH' && preg_match('~^/admin/solicitudes/cotizacion/solicitudes-clientes/\d+/importe-klini$~', $path);
    $live = $method === 'GET' && $path === '/admin/solicitudes/cotizacion/solicitudes-clientes/klini-en-vivo';
    $authorize = $method === 'POST' && preg_match('~^/admin/solicitudes/cotizacion/\d+/autorizar$~', $path);
    if (! $decision && ! $price && ! $live && ! $authorize && ! preg_match('~^/api/internal/v1/(klini-npt-links(?:/(?:hospitals(?:/\d+)?|activate|matches|[0-9a-f-]+(?:/revoke)?))?(?:\?.*)?|medical-units/QA-EXT/catalogs/npt|npt-quotes(?:/[0-9a-f-]+|/commercial(?:/catalog|/preview)?)?)$~i', $path)) {
        reply(['status' => 404, 'body' => null]);
        continue;
    }
    Auth::forgetGuards();
    Auth::shouldUse('web');
    if ($decision || $price || $live || $authorize) {
        Auth::guard('web')->setUser($admin);
    }
    if ($method === 'POST' && $path === '/api/internal/v1/npt-quotes' && isset($message['body']['mixture_count'])) {
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->table('nutrition_medicines_catalog')->insertOrIgnore(['id' => 1, 'external_code' => 'P-QA', 'is_active' => true, 'denominacion_generica' => 'Componente QA']);
        $db->table('nutrition_medicine_presentations')->insertOrIgnore(['id' => 1, 'nutrition_medicine_catalog_id' => 1, 'external_code' => 'PRES-QA', 'is_available' => true,
            'denominacion_comercial' => 'Marca QA', 'presentacion' => 'QA 100 mL', 'presentacion_ml' => 100]);
        $db->table('nutri_medicine_list_items')->insertOrIgnore(['id' => 1, 'nutri_medicine_list_id' => 1, 'nutrition_medicine_presentation_id' => 1, 'is_active' => true,
            'precio_ml' => 2.50, 'charge_by' => 'ml']);
    }
    $request = Request::create($path, $method, [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => $message['authorization'] ?? '', 'HTTP_X_KLINI_NPT_LINK' => $message['link'] ?? '',
    ], json_encode($message['body'] ?? [], JSON_THROW_ON_ERROR));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    reply(['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true), 'nutrition_orders' => DB::table('solicituds')->count()]);
}
