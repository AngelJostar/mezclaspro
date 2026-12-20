<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Nutricionales\NutritionStockController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\CatalogAvailabilityData;
use Tests\TestCase;

class NutritionInventoryBarcodeTest extends TestCase
{
    public function test_inventory_uses_the_catalog_barcode_to_check_the_selected_presentation(): void
    {
        CatalogAvailabilityData::seed();
        $this->actingAs(CatalogAvailabilityData::user());
        Schema::table('laboratories', fn (Blueprint $table) => $table->boolean('activo')->default(true));
        Schema::table('nutrition_medicine_presentations', fn (Blueprint $table) => $table->string('barcode')->nullable());
        DB::table('nutrition_medicine_presentations')->where('id', 1)->update(['barcode' => '0001234567890']);
        DB::table('nutrition_medicine_presentations')->insert([
            'id' => 2,
            'nutrition_medicine_catalog_id' => 1,
            'presentacion_ml' => 100,
            'barcode' => '0009876543210',
            'is_available' => 0,
        ]);

        // Replace the catalog fixture's read-only stock table in its in-memory test database.
        Schema::drop('medicine_laboratory_stocks');
        (require database_path('migrations/2026_03_17_224820_create_medicine_laboratory_stocks_table.php'))->up();
        Schema::table('medicine_laboratory_stocks', fn (Blueprint $table) => $table->unsignedBigInteger('warehouse_id'));
        Schema::create('users', fn (Blueprint $table) => $table->id());
        DB::table('users')->insert(['id' => 1]);
        (require database_path('migrations/2026_03_17_224827_create_medicine_stock_movements_table.php'))->up();
        Schema::table('medicine_stock_movements', fn (Blueprint $table) => $table->unsignedBigInteger('warehouse_id'));

        $controller = app(NutritionStockController::class);
        $warehouse = ['laboratory_id' => 1, 'warehouse_id' => 1];
        $form = $controller->ingresoForm(Request::create('/ingreso', 'GET', $warehouse))->getData();
        $presentations = $form['barcodeCatalogs']->collapse();
        $this->assertSame(['0001234567890'], $presentations->pluck('barcode')->all());
        $this->assertEquals(500, $presentations->sole()['contenido_valor']);

        $fields = $warehouse + [
            'nutrition_medicine_presentation_id' => 1,
            'lote' => 'LOTE-BARRAS',
            'caducidad' => '2028-12-31',
            'frascos_ingresados' => 2,
        ];
        $submit = function (array $input) use ($controller) {
            $request = Request::create('/ingreso', 'POST', $input);
            $request->setLaravelSession(session()->driver());
            app()->instance('request', $request);

            return $controller->registrarIngreso($request);
        };

        $submit($fields + ['barcode' => '0000000000000']);
        $this->assertSame('El código de barras no corresponde a la presentación seleccionada.', session('errors')->first());
        $this->assertDatabaseCount('medicine_laboratory_stocks', 0);
        $this->assertDatabaseCount('medicine_stock_movements', 0);

        $submit($fields + ['barcode' => '0001234567890']);
        $this->assertDatabaseHas('medicine_laboratory_stocks', [
            'lote' => 'LOTE-BARRAS',
            'nutrition_medicine_presentation_id' => 1,
            'stock_ml_actual' => 1000,
        ]);
        $this->assertDatabaseCount('medicine_stock_movements', 1);
    }
}
