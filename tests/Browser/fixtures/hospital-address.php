<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
$fixture = Tests\Fixtures\InstitutionHospitalFields::seed();
$institution = $fixture['institution'];
echo json_encode([
    'create' => view('admin.hospitals.create', ['institucion' => $institution, 'laboratories' => collect(),
        'formAction' => '/create-hospital', 'cancelRoute' => '/hospitals'])->render(),
    'list' => app(App\Http\Controllers\Admin\InstitucionController::class)
        ->hospitales(Illuminate\Http\Request::create('/'), $institution)->render(),
    'address' => app(App\Http\Controllers\Admin\HospitalAddressController::class)->edit($institution, $fixture['hospital'])->getData(true),
], JSON_THROW_ON_ERROR);
