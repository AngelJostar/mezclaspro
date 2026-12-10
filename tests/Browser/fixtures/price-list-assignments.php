<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'session.driver' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
Tests\Fixtures\PriceListAssignments::seed();
echo json_encode([
    'html' => app(App\Http\Controllers\Admin\CatalogoListasController::class)->lists('todos')->render(),
    'data' => app(App\Http\Controllers\Admin\PriceListAssignmentController::class)->edit('oncologicos', 1)->getData(true),
], JSON_THROW_ON_ERROR);
