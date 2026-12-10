<?php

use App\Http\Controllers\Admin\CatalogoListasController;
use App\Http\Controllers\Admin\CatalogProductController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\Fixtures\CatalogAvailabilityData;
use Tests\Fixtures\CatalogProductCreation;
use Tests\Fixtures\SupplyCatalog;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
CatalogProductCreation::seed();
Schema::table('diluent_presentations', fn (Blueprint $table) => $table->timestamps());
URL::forceRootUrl('http://catalog.test/mezclaspro/public');

while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        auth()->setUser(CatalogAvailabilityData::user($command['role'] ?? 'Admin'));
        $category = $command['category'] ?? 'oncologicos';
        if ($command['type'] === 'update') {
            $request = Request::create('/barcode', 'POST', $command['fields'], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $request->setUserResolver(fn () => auth()->user());
            $request->setLaravelSession(session()->driver());
            $response = app(CatalogProductController::class)->updateBarcode($request, $category, $command['id']);
            $result = ['status' => $response->getStatusCode(), 'json' => $response->getData(true)];
        } elseif ($command['type'] === 'snapshot') {
            $result = [];
            foreach (['medicine_presentations', 'nutrition_medicine_presentations', 'diluent_presentations'] as $table) {
                $result[$table] = DB::table($table)->get()->all();
            }
        } else {
            $data = app(CatalogoListasController::class)->catalog($category)->getData();
            $result = ['html' => SupplyCatalog::render($data)];
        }
    } catch (Illuminate\Validation\ValidationException $exception) {
        $result = ['status' => 422, 'json' => ['errors' => $exception->errors()]];
    } catch (Throwable $exception) {
        $result = ['fixture_error' => $exception->getMessage()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
}
