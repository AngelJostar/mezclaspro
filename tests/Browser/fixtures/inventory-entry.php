<?php

use App\Http\Controllers\Admin\Oncologicos\InventoryController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Fixtures\RemainderInventory;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array']);
RemainderInventory::seed(); // SQLite :memory: only; never the application database.
Schema::table('medicine_presentations', fn (Blueprint $table) => $table->string('barcode')->nullable());
Schema::table('medicine_batches', function (Blueprint $table) {
    $table->decimal('costo_unitario')->nullable();
    $table->boolean('is_current')->default(true);
    $table->timestamps();
});
Schema::create('medicine_batch_movements', function (Blueprint $table) {
    $table->id();
    foreach (['medicine_batch_id', 'laboratory_id', 'warehouse_id', 'user_id', 'movement_type', 'quantity',
        'stock_actual_before', 'stock_actual_after', 'stock_reservado_before', 'stock_reservado_after',
        'reference_type', 'reference_id', 'notes'] as $column) $table->string($column)->nullable();
    $table->timestamps();
});
foreach ([10, 20] as $id) {
    DB::table('medicine_presentations')->where('id', $id)->update(['barcode' => $id === 10 ? '0001234567890' : '0009876543210']);
    DB::table('medicine_presentations')->whereIn('id', [$id + 1, $id + 2])->update(['barcode' => 'DUPLICATE-'.$id]);
}
DB::table('laboratories')->insert(['id' => 2, 'nombre' => 'Otra central', 'activo' => 1]);
DB::table('warehouses')->insert(['id' => 2, 'laboratory_id' => 2, 'name' => 'Otro almacén', 'is_active' => 1]);
URL::forceRootUrl('http://inventory.test/mezclaspro/public');

while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $category = $command['category'] ?? 'oncologicos';
        $controller = app(InventoryController::class);
        if ($command['type'] === 'snapshot') {
            $result = ['batches' => DB::table('medicine_batches')->get()->all(), 'movements' => DB::table('medicine_batch_movements')->get()->all()];
        } elseif ($command['type'] === 'store') {
            $request = Request::create('/store', 'POST', $command['fields'], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $request->setLaravelSession(session()->driver());
            $response = $controller->registrarIngreso($request);
            $result = ['status' => $response->getStatusCode(), 'json' => $response->getData(true)];
        } elseif ($command['type'] === 'form') {
            $request = Request::create('/entry', 'GET', ['modal' => 1, 'laboratory_id' => 1, 'warehouse_id' => 1, 'category' => $category,
                'presentation_id' => $command['presentation_id'] ?? null]);
            $app->instance('request', $request);
            $result = ['html' => $controller->ingresoForm($request)->render()];
        } else {
            $data = RemainderInventory::viewData($category);
            $data['errors'] = new Illuminate\Support\ViewErrorBag();
            $source = str_replace(['<x-admin-layout>', '</x-admin-layout>'], '', file_get_contents(resource_path('views/admin/oncologicos/inventory/index.blade.php')));
            $result = ['html' => Blade::render($source, $data)];
        }
    } catch (Illuminate\Validation\ValidationException $exception) {
        $result = ['status' => 422, 'json' => ['errors' => $exception->errors()]];
    } catch (Throwable $exception) {
        $result = ['fixture_error' => $exception->getMessage()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
}
