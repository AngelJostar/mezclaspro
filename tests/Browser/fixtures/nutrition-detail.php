<?php

use App\Models\Nutricionales\Solicitud;
use App\Models\Nutricionales\SolicitudDetail;
use App\Models\Nutricionales\SolicitudPatient;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ViewErrorBag;
use Tests\Fixtures\HospitalRequestTable;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
URL::forceRootUrl('http://workflow.test');
URL::forceScheme('http');

// Use the same unsaved hospital user and request number as the two list fixtures.
$list = HospitalRequestTable::render($argv[1] ?? 'nutricionales', 'Cliente');
$user = auth()->user();
// Skip unrelated navigation badge queries in the admin layout.
$app->instance(Illuminate\Contracts\Auth\Access\Gate::class, new Illuminate\Auth\Access\Gate($app, fn () => $user));
$solicitud = (new Solicitud())->forceFill(['id' => 17, 'estado' => 'entregada', 'created_at' => now()])
    ->setRelation('user', $user)->setRelation('hospital', $user->hospital)
    ->setRelation('solicitud_patient', (new SolicitudPatient())->forceFill([
        'nombre_paciente' => 'Paciente', 'apellidos_paciente' => 'Prueba', 'fecha_nacimiento' => '1990-01-01',
    ]))
    ->setRelation('solicitud_detail', (new SolicitudDetail())->forceFill([
        'npt' => 'ADULT', 'fecha_hora_entrega' => now()->addDay(), 'volumen_total' => 123,
        'suma_volumen' => 123, 'volumen_total_final' => 123, 'observaciones' => 'Solicitud de prueba',
    ]));
$inputs = collect([(object) ['input_id' => 1, 'category_id' => 1, 'description' => 'Componente de prueba', 'unidad' => 'g/Kg']]);
$inputs_solicitud = collect([(object) [
    'input_id' => 1, 'input' => $inputs->first(), 'valor' => 12, 'valor_ml' => 123, 'valor_sobrellenado' => 0,
]]);
$solicitud_detalles = $solicitud;
request()->merge(['detail_popup' => 1]);
request()->setRouteResolver(fn () => app('router')->getRoutes()->getByName('admin.nutricionales.solicitudes.show'));
view()->share('errors', new ViewErrorBag());
$detail = view('admin.nutricionales.solicitudes.show', compact('solicitud', 'inputs_solicitud', 'inputs'))->render();
$print = view('pdfs.nutricionales.solicitud', compact('solicitud_detalles', 'inputs_solicitud'))->render();
echo json_encode(compact('list', 'detail', 'print'), JSON_THROW_ON_ERROR);
