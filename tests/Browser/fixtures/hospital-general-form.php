<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
$fixture = Tests\Fixtures\HospitalGeneralForm::seed();
$url = route('admin.instituciones.hospitals', $fixture['institution']);
$list = app(App\Http\Controllers\Admin\InstitucionController::class)
    ->hospitales(Illuminate\Http\Request::create($url), $fixture['institution'])->render();
$request = Illuminate\Http\Request::create($url.'?hospital_popup=1');
$request->setUserResolver(fn () => $fixture['manager']);
$app->instance('request', $request);
$edit = app(App\Http\Controllers\Admin\HospitalGeneralController::class)
    ->edit($request, $fixture['institution'], $fixture['hospital'])->getContent();
$create = app(App\Http\Controllers\Admin\HospitalController::class)->createForInstitution($fixture['institution'])->render();
echo json_encode(compact('url', 'list', 'edit', 'create'), JSON_THROW_ON_ERROR);
