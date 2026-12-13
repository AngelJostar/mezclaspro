<?php

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
$fixture = Tests\Fixtures\HospitalManagement::seed();
$url = route('admin.instituciones.hospitals', $fixture['institution']);
$list = app(App\Http\Controllers\Admin\InstitucionController::class)
    ->hospitales(Illuminate\Http\Request::create($url), $fixture['institution'])->render();
$request = Illuminate\Http\Request::create($url.'?hospital_popup=1');
$request->setUserResolver(fn () => $fixture['manager']);
$app->instance('request', $request);
$edit = app(App\Http\Controllers\Admin\HospitalGeneralController::class)
    ->edit($request, $fixture['institution'], $fixture['hospital'])->getContent();
$create = app(App\Http\Controllers\Admin\HospitalController::class)->createForInstitution($fixture['institution'])->render();
$controller = app(App\Http\Controllers\Admin\HospitalController::class);
$simpleEdit = $controller->edit($fixture['hospital'])->render();
$hospitalUrl = route('admin.hospitals.index');
$request = Illuminate\Http\Request::create($hospitalUrl);
$request->setUserResolver(fn () => $fixture['manager']);
$app->instance('request', $request);
$hospitalList = $controller->index($request)->getContent();
$standalone = $controller->edit($fixture['hospital'])->render();
echo json_encode(compact('url', 'list', 'edit', 'create', 'simpleEdit', 'hospitalUrl', 'hospitalList', 'standalone'), JSON_THROW_ON_ERROR);
