<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CatalogoListasController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\CatalogAvailabilityData;
use Tests\Fixtures\CatalogProductCreation;
use Tests\Fixtures\SupplyCatalog;
use Tests\TestCase;

class CatalogBarcodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CatalogProductCreation::seed(); // Disposable SQLite, never the live catalog.
        (require database_path('migrations/2024_04_11_013606_create_permission_tables.php'))->up();
        Schema::table('diluent_presentations', fn (Blueprint $table) => $table->timestamps());
        $this->actingAs(CatalogAvailabilityData::user());
    }

    public function test_admin_and_super_admin_can_only_change_the_selected_presentations_barcode(): void
    {
        foreach (['Admin', 'Super Admin'] as $role) {
            $this->actingAs(CatalogAvailabilityData::user($role));
            foreach (['oncologicos' => 1, 'antibioticos' => 2, 'nutricionales' => 1, 'insumos' => 1] as $category => $id) {
                $table = match ($category) {
                    'nutricionales' => 'nutrition_medicine_presentations',
                    'insumos' => 'diluent_presentations',
                    default => 'medicine_presentations',
                };
                $before = DB::table($table)->get()->keyBy('id');
                $prices = DB::table('medicine_list_presentation')->get()->all();
                $this->patchJson($this->url($category, $id), ['barcode' => ' 0012345678905 ',
                    'is_available' => false, 'contenido_valor' => 999, 'catalog_id' => 99,
                    'presentacion' => 'Unwanted change', 'precio' => 0])
                    ->assertOk()->assertJsonPath('barcode', '0012345678905');
                foreach (DB::table($table)->get() as $row) {
                    $expected = (array) $before[$row->id];
                    $actual = (array) $row;
                    if ($row->id === $id) {
                        $expected['barcode'] = '0012345678905';
                        unset($expected['updated_at'], $actual['updated_at']);
                    }
                    $this->assertEquals($expected, $actual);
                }
                $this->assertEquals($prices, DB::table('medicine_list_presentation')->get()->all());
            }
        }
    }

    public function test_other_roles_and_guests_cannot_write_barcodes(): void
    {
        foreach (['Responsable sanitario', 'Cliente', 'Institucion', 'Usuario general'] as $role) {
            $this->actingAs(CatalogAvailabilityData::user($role));
            $this->patchJson($this->url(), ['barcode' => 'FORBIDDEN'])->assertForbidden();
        }
        auth()->logout();
        $this->patchJson($this->url(), ['barcode' => 'FORBIDDEN'])->assertUnauthorized();
        $this->assertNull(DB::table('medicine_presentations')->where('id', 1)->value('barcode'));
    }

    public function test_category_and_barcode_validation_preserve_existing_data(): void
    {
        DB::table('medicine_presentations')->where('id', 1)->update(['barcode' => 'EXISTING']);
        $this->patchJson($this->url('oncologicos', 2), ['barcode' => 'WRONG-CATEGORY'])->assertNotFound();
        $this->patchJson($this->url('todos'), ['barcode' => 'INVALID'])->assertNotFound();
        $this->patchJson($this->url('oncologicos', 999), ['barcode' => 'INVALID'])->assertNotFound();
        foreach ([[], ['barcode' => str_repeat('x', 101)], ['barcode' => ['invalid']]] as $data) {
            $this->patchJson($this->url(), $data)->assertUnprocessable();
            $this->assertSame('EXISTING', DB::table('medicine_presentations')->where('id', 1)->value('barcode'));
        }
        $this->patchJson($this->url(), ['barcode' => ' '])->assertOk()->assertJsonPath('barcode', null);
        $this->patchJson($this->url(), ['barcode' => '0'])->assertOk()->assertJsonPath('barcode', '0');
    }

    public function test_pencil_and_popup_are_only_rendered_for_the_authorized_roles(): void
    {
        foreach (['Admin', 'Super Admin', 'Responsable sanitario'] as $role) {
            $this->actingAs(CatalogAvailabilityData::user($role));
            foreach (['oncologicos', 'antibioticos', 'nutricionales', 'insumos', 'todos'] as $category) {
                $html = SupplyCatalog::render(app(CatalogoListasController::class)->catalog($category)->getData());
                if ($role === 'Responsable sanitario') {
                    $this->assertStringNotContainsString('data-edit-barcode', $html);
                    $this->assertStringNotContainsString('data-catalog-barcode-modal', $html);
                } else {
                    $this->assertStringContainsString('data-edit-barcode', $html);
                    $this->assertStringContainsString('data-catalog-barcode-modal', $html);
                }
                if ($role === 'Admin') $this->assertStringNotContainsString('data-edit-product="true"', $html);
            }
        }
        $this->actingAs(CatalogAvailabilityData::user('Admin'));
        $this->patchJson(route('admin.catalogo-listas.products.status', ['category' => 'oncologicos', 'presentation' => 1]),
            ['is_available' => false])->assertForbidden();
    }

    private function url(string $category = 'oncologicos', int $id = 1): string
    {
        return route('admin.catalogo-listas.products.barcode', ['category' => $category, 'presentation' => $id]);
    }
}
