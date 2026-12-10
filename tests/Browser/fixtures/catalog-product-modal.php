<?php

use App\Http\Controllers\Admin\CatalogoListasController;
use App\Http\Controllers\Admin\CatalogProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\Fixtures\CatalogProductCreation;
use Tests\Fixtures\SupplyCatalog;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
CatalogProductCreation::seed();
URL::forceRootUrl('http://catalog.test/mezclaspro/public');

while (($line = fgets(STDIN)) !== false) {
    try {
        $command = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $category = $command['category'] ?? 'oncologicos';
        $controller = app(CatalogProductController::class);
        if ($command['type'] === 'form') {
            $result = ['html' => $controller->create(Request::create('/create', 'GET', ['modal' => 1]), $category)->render()];
        } elseif ($command['type'] === 'store') {
            $request = Request::create('/store', 'POST', $command['fields'], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $request->setLaravelSession(session()->driver());
            $response = $controller->store($request, $category);
            $result = ['status' => $response->getStatusCode(), 'json' => $response->getData(true)];
        } else {
            $data = app(CatalogoListasController::class)->catalog($category)->getData();
            $result = ['html' => SupplyCatalog::render($data), 'rows' => $data['rows']->all()];
        }
    } catch (Illuminate\Validation\ValidationException $exception) {
        $result = ['status' => 422, 'json' => ['errors' => $exception->errors()]];
    } catch (Throwable $exception) {
        $result = ['fixture_error' => $exception->getMessage()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
}
