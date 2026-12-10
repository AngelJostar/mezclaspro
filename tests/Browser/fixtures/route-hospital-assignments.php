<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
$fixture = Tests\Fixtures\RouteHospitalAssignments::seed();
echo json_encode([
    'html' => Tests\Fixtures\RouteHospitalAssignments::renderIndex().view('admin.distribution.routes._hospital-assignment-modal')->render(),
    'data' => app(App\Http\Controllers\Admin\DistributionRouteHospitalController::class)->edit($fixture['route'])->getData(true),
], JSON_THROW_ON_ERROR);
