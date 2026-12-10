<?php

use App\Http\Controllers\Admin\CatalogoListasController;
use App\Http\Controllers\Admin\CatalogProductController;
use App\Http\Controllers\Admin\Oncologicos\MedicineCatalogController;
use App\Http\Controllers\Admin\Nutricionales\MedicineController;
use App\Models\Nutricionales\NutritionMedicineCatalog;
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
CatalogProductCreation::seed(); // Isolated SQLite :memory:.
Schema::table('medicine_presentations', function (Blueprint $table) {
    foreach (['fabricante', 'volumen_diluyente', 'precio_frasco'] as $column) $table->string($column)->nullable();
});
Schema::table('nutrition_medicine_presentations', fn (Blueprint $table) => $table->string('fabricante')->nullable());
Schema::create('medicine_oncos', function (Blueprint $table) { $table->id(); $table->integer('catalog_id')->nullable(); });
Schema::create('solicitud_inputs', function (Blueprint $table) {
    $table->id(); $table->integer('input_id')->nullable(); $table->integer('nutrition_medicine_presentation_id')->nullable();
});
DB::table('categories')->insert(['id' => 1, 'name' => 'Nutrición']);
DB::table('nutrition_medicines_catalog')->update(['category_id' => 1]);
DB::table('medicine_presentations')->where('id', 3)->update(['contenido_valor' => 125, 'contenido_unidad' => 'mg', 'barcode' => 'EXISTING-0003']);
DB::table('medicine_presentations')->update(['fabricante' => 'Fabricante original', 'volumen_diluyente' => 5, 'precio_frasco' => 150]);
DB::table('diluent_medicine_catalog')->insert(['medicine_catalog_id' => 1, 'diluent_id' => 1]);
DB::table('administration_route_medicine_catalog')->insert(['medicine_catalog_id' => 1, 'administration_route_id' => 1]);
URL::forceRootUrl('http://catalog.test/mezclaspro/public');

while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        auth()->setUser(CatalogAvailabilityData::user($command['role'] ?? 'Super Admin'));
        $category = $command['category'] ?? 'oncologicos';
        $isNutrition = $category === 'nutricionales';
        $id = $command['id'] ?? ($category === 'antibioticos' ? 2 : 1);
        $controller = app($isNutrition ? MedicineController::class : MedicineCatalogController::class);
        if ($command['type'] === 'edit') {
            $app->instance('request', Request::create('/edit', 'GET', ['modal' => 1,
                'presentation_id' => $command['presentation_id'] ?? $id, 'return_category' => $command['return_category'] ?? $category]));
            $view = $controller->edit($isNutrition ? NutritionMedicineCatalog::findOrFail($id) : (string) $id);
            $result = ['html' => $view->render()];
        } elseif ($command['type'] === 'update') {
            $request = Request::create('/update', 'POST', $command['fields'], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $request->setLaravelSession(session()->driver());
            $app->instance('request', $request);
            $response = (new Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull())->handle($request,
                fn ($request) => $controller->update($request, $isNutrition ? NutritionMedicineCatalog::findOrFail($id) : $id));
            $result = ['status' => $response->getStatusCode(), 'json' => $response->getData(true)];
        } elseif ($command['type'] === 'snapshot') {
            $result = ['presentations' => DB::table($isNutrition ? 'nutrition_medicine_presentations' : 'medicine_presentations')->get()->all(),
                'diluents' => DB::table('diluent_medicine_catalog')->get()->all(),
                'routes' => DB::table('administration_route_medicine_catalog')->get()->all()];
        } elseif ($command['type'] === 'create') {
            $result = ['html' => app(CatalogProductController::class)->create(Request::create('/create', 'GET', ['modal' => 1]), $category)->render()];
        } else {
            $data = app(CatalogoListasController::class)->catalog($category)->getData();
            $result = ['html' => SupplyCatalog::render($data), 'rows' => $data['rows']->all()];
        }
    } catch (Illuminate\Validation\ValidationException $exception) {
        $result = ['status' => 422, 'json' => ['errors' => $exception->errors()]];
    } catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
        $result = ['status' => $exception->getStatusCode()];
    } catch (Throwable $exception) {
        $result = ['fixture_error' => $exception->getMessage()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
}
