<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Oncologicos\LaboratoryPurchaseOrderController;
use App\Models\Oncologicos\Laboratory;
use App\Models\Oncologicos\LaboratoryPurchaseOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Integrations\PurchaseOrders\PurchaseOrderSyncService;
use App\Services\PurchaseOrderCatalogService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PurchaseOrderCatalogTest extends TestCase
{
    private const FARMASOMA_ORDERS_URL = 'https://orders.test/api/integrations/mezclas/purchase-orders';

    private const FARMASOMA_LINK_ID = '10a35884-6290-4d59-a89b-f51a26888ab1';

    protected function setUp(): void
    {
        parent::setUp();

        // Isolated SQLite schema for the inventory tables used by these queries.
        foreach ([
            'laboratories' => ['nombre', 'direccion', 'activo'],
            'warehouses' => ['laboratory_id', 'name', 'address', 'is_active'],
            'users' => ['name', 'lastname'],
            'medicines_catalog' => ['denominacion', 'catalog_category'],
            'medicine_presentations' => ['catalog_id', 'presentacion', 'marca', 'fabricante'],
            'medicine_batches' => ['medicine_presentation_id', 'laboratory_id', 'warehouse_id', 'stock_actual', 'is_active'],
            'nutrition_medicines_catalog' => ['denominacion_generica'],
            'nutrition_medicine_presentations' => ['nutrition_medicine_catalog_id', 'presentacion', 'denominacion_comercial', 'fabricante'],
            'medicine_laboratory_stocks' => ['nutrition_medicine_presentation_id', 'laboratory_id', 'warehouse_id', 'frascos_actuales'],
            'diluents' => ['denominacion_generica'],
            'diluent_presentations' => ['diluent_id', 'laboratory_id', 'warehouse_id', 'presentacion', 'denominacion_comercial', 'fabricante'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
        foreach ([
            '2026_08_11_000004_create_laboratory_purchase_orders_table.php',
            '2026_08_11_000006_expand_laboratory_purchase_orders.php',
            '2026_08_13_000002_add_delivery_destination_to_laboratory_purchase_orders.php',
            '2026_08_20_000001_add_inventory_destination_to_laboratory_purchase_orders.php',
            '2026_08_20_000007_create_suppliers_table.php',
            '2026_09_04_000001_create_consumable_inventory_tables.php',
            '2026_10_22_000001_add_oc_sync_fields_to_laboratory_purchase_orders_table.php',
            '2026_12_14_000001_add_farmasoma_link_to_laboratory_purchase_orders.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('laboratories')->insert([
            ['id' => 1, 'nombre' => 'Central Uno', 'activo' => 1],
            ['id' => 2, 'nombre' => 'Central Dos', 'activo' => 1],
            ['id' => 3, 'nombre' => 'Inactiva', 'activo' => 0],
        ]);
        DB::table('warehouses')->insert([
            ['id' => 1, 'laboratory_id' => 1, 'name' => 'Norte', 'is_active' => 1],
            ['id' => 2, 'laboratory_id' => 1, 'name' => 'Sur', 'is_active' => 1],
            ['id' => 3, 'laboratory_id' => 2, 'name' => 'Otra central', 'is_active' => 1],
            ['id' => 4, 'laboratory_id' => 1, 'name' => 'Inactivo', 'is_active' => 0],
        ]);
        foreach ([1 => 'oncologicos', 2 => 'antibioticos', 3 => 'oncologicos', 4 => 'oncologicos', 5 => null] as $id => $category) {
            DB::table('medicines_catalog')->insert(['id' => $id, 'denominacion' => 'Medicamento '.$id, 'catalog_category' => $category]);
            DB::table('medicine_presentations')->insert(['id' => $id, 'catalog_id' => $id, 'presentacion' => 'Frasco 100 mg', 'marca' => 'Marca']);
        }
        foreach ([[1, 1, 1], [1, 1, 1], [2, 1, 1], [3, 1, 2], [4, 2, 3], [5, 1, 1]] as [$presentation, $lab, $warehouse]) {
            DB::table('medicine_batches')->insert([
                'medicine_presentation_id' => $presentation, 'laboratory_id' => $lab,
                'warehouse_id' => $warehouse, 'stock_actual' => 0, 'is_active' => 0,
            ]);
        }
    }

    private function url(string $action = 'products'): string
    {
        return route('admin.oncologicos.laboratory.purchase-orders.'.$action, 1);
    }

    private function destination(array $overrides = []): array
    {
        return array_replace(['delivery_laboratory_id' => 1, 'warehouse_id' => 1, 'inventory_destination' => 'oncologicos'], $overrides);
    }

    private function withoutPurchaseAuthorization(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\Authenticate::class,
            \App\Http\Middleware\EnsureUserIsActive::class,
            \App\Http\Middleware\RestrictCapacitacionAccess::class,
            \App\Http\Middleware\EnsureGeneralUserMenuAccess::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);
    }

    public function test_catalog_is_scoped_deduplicated_and_includes_exhausted_products(): void
    {
        $this->withoutPurchaseAuthorization();
        $this->getJson($this->url().'?'.http_build_query($this->destination()))->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.product_key', 'oncologicos:1')
            ->assertJsonPath('products.1.product_key', 'oncologicos:5');
        $this->getJson($this->url().'?'.http_build_query($this->destination(['inventory_destination' => 'antibioticos'])))
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.product_key', 'antibioticos:2');
        $this->getJson($this->url().'?'.http_build_query($this->destination(['warehouse_id' => 2])))
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.product_key', 'oncologicos:3');
    }

    public function test_nutrition_and_supplies_use_their_own_warehouse_catalogs(): void
    {
        DB::table('nutrition_medicines_catalog')->insert(['id' => 1, 'denominacion_generica' => 'Aminoacidos']);
        DB::table('nutrition_medicine_presentations')->insert(['id' => 1, 'nutrition_medicine_catalog_id' => 1, 'presentacion' => 'Bolsa 500 ml']);
        DB::table('medicine_laboratory_stocks')->insert(['nutrition_medicine_presentation_id' => 1, 'laboratory_id' => 1, 'warehouse_id' => 1, 'frascos_actuales' => 0]);
        DB::table('diluents')->insert(['id' => 1, 'denominacion_generica' => 'Solucion']);
        foreach ([1, 1, 2] as $warehouse) {
            DB::table('diluent_presentations')->insert(['diluent_id' => 1, 'laboratory_id' => 1, 'warehouse_id' => $warehouse, 'presentacion' => 'Bolsa 100 ml']);
        }
        $catalog = app(PurchaseOrderCatalogService::class);
        $this->assertSame(['nutricionales:1'], $catalog->products(Warehouse::find(1), 'nutricionales')->pluck('product_key')->all());
        $this->assertSame(['insumos:1'], $catalog->products(Warehouse::find(1), 'insumos')->pluck('product_key')->all());
        $this->assertEmpty($catalog->products(Warehouse::find(2), 'nutricionales'));
        $this->assertSame(['insumos:3'], $catalog->products(Warehouse::find(2), 'insumos')->pluck('product_key')->all());
    }

    public function test_endpoint_rejects_incomplete_invalid_and_cross_central_destinations(): void
    {
        $this->withoutPurchaseAuthorization();
        foreach ([
            [[], 'delivery_laboratory_id'],
            [$this->destination(['warehouse_id' => 3]), 'warehouse_id'],
            [$this->destination(['warehouse_id' => 4]), 'warehouse_id'],
            [$this->destination(['delivery_laboratory_id' => 3]), 'delivery_laboratory_id'],
            [$this->destination(['inventory_destination' => 'inventado']), 'inventory_destination'],
        ] as [$data, $error]) {
            $this->getJson($this->url().'?'.http_build_query($data))->assertUnprocessable()->assertJsonValidationErrors($error);
        }
    }

    public function test_consumables_catalog_is_scoped_deduplicated_and_keeps_exhausted_presentations(): void
    {
        DB::table('consumable_items')->insert(['id' => 1, 'name' => 'Guantes']);
        foreach ([1, 1, 2, 3] as $index => $warehouse) {
            DB::table('consumable_lots')->insert(['id' => $index + 1, 'consumable_item_id' => 1, 'warehouse_id' => $warehouse,
                'presentation' => 'Caja 100 piezas', 'brand' => 'Marca', 'stock_actual' => 0, 'is_active' => false]);
        }
        $this->withoutPurchaseAuthorization();
        $this->getJson($this->url().'?'.http_build_query($this->destination(['inventory_destination' => 'consumibles'])))
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.product_key', 'consumibles:1')
            ->assertJsonPath('products.0.description', 'Guantes - Caja 100 piezas - Marca');
        $this->getJson($this->url().'?'.http_build_query($this->destination(['warehouse_id' => 2, 'inventory_destination' => 'consumibles'])))
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.product_key', 'consumibles:3');
        foreach (['consumibles:3', 'consumibles:4', 'insumos:1', 'oncologicos:1'] as $key) {
            $data = $this->payload(); $data['inventory_destination'] = 'consumibles'; $data['items'][0]['product_key'] = $key;
            $this->postJson($this->url('store'), $data)->assertUnprocessable()->assertJsonValidationErrors('items.0.product_key');
        }
    }

    public function test_order_type_is_derived_from_each_subwarehouse_and_does_not_reclassify_the_supplier(): void
    {
        $this->withoutPurchaseAuthorization();
        DB::table('suppliers')->insert(['name' => 'Proveedor prueba', 'category' => 'Proveedor mixto', 'status' => 'active']);
        DB::table('nutrition_medicines_catalog')->insert(['id' => 1, 'denominacion_generica' => 'Aminoácidos']);
        DB::table('nutrition_medicine_presentations')->insert(['id' => 1, 'nutrition_medicine_catalog_id' => 1, 'presentacion' => 'Bolsa']);
        DB::table('medicine_laboratory_stocks')->insert(['nutrition_medicine_presentation_id' => 1, 'laboratory_id' => 1, 'warehouse_id' => 1]);
        DB::table('diluents')->insert(['id' => 1, 'denominacion_generica' => 'Solución']);
        DB::table('diluent_presentations')->insert(['id' => 1, 'diluent_id' => 1, 'laboratory_id' => 1, 'warehouse_id' => 1, 'presentacion' => 'Bolsa']);
        DB::table('consumable_items')->insert(['id' => 1, 'name' => 'Guantes']);
        DB::table('consumable_lots')->insert(['id' => 1, 'consumable_item_id' => 1, 'warehouse_id' => 1, 'presentation' => 'Caja']);
        foreach (['oncologicos' => ['Medicamentos', 1], 'antibioticos' => ['Medicamentos', 2], 'nutricionales' => ['Medicamentos', 1],
            'insumos' => ['Insumos', 1], 'consumibles' => ['Insumos', 1]] as $destination => [$type, $id]) {
            $data = $this->payload(); $data['inventory_destination'] = $destination;
            $data['order_type'] = 'Tipo incorrecto enviado por el navegador';
            $data['items'][0]['product_key'] = $destination.':'.$id;
            $this->postJson($this->url('store').'?purchase_popup=1', $data)->assertCreated();
            $order = LaboratoryPurchaseOrder::latest('id')->first();
            $this->assertSame($type, $order->order_type);
            $this->assertSame($destination, $order->inventory_destination);
            $this->assertSame('Proveedor mixto', DB::table('suppliers')->value('category'));
            $html = view('admin.oncologicos.laboratory.purchase-orders.pdf', compact('order'))->render();
            $this->assertStringContainsString($order->inventoryDestinationLabel(), $html);
            $this->assertStringContainsString($type, $html);
            $this->assertStringNotContainsString('Tipo incorrecto enviado', $html);
        }
        $this->assertSame(['Oncológico', 'Antibióticos', 'Nutricional', 'Diluyentes', 'Consumibles'], array_values(LaboratoryPurchaseOrder::INVENTORY_DESTINATIONS));
    }

    private function payload(): array
    {
        return $this->destination() + [
            'department' => 'Compras', 'supplier' => 'Proveedor prueba', 'requested_at' => '2026-09-04',
            'invoice_to' => 'Empresa', 'invoice_address' => 'Domicilio', 'invoice_rfc' => 'AAA010101AAA',
            'delivery_address' => 'Destino', 'tax_rate' => 16, 'discount' => 10,
            'items' => [['product_key' => 'oncologicos:1', 'description' => 'Texto no confiable', 'quantity' => 2, 'unit_price' => 100]],
        ];
    }

    public function test_store_rejects_free_text_and_products_from_other_warehouses_or_subwarehouses(): void
    {
        $this->withoutPurchaseAuthorization();
        foreach (['', 'oncologicos:3', 'oncologicos:4', 'oncologicos:2', 'antibioticos:2', 'oncologicos:999'] as $key) {
            $data = $this->payload();
            $data['items'][0]['product_key'] = $key;
            $this->postJson($this->url('store'), $data)->assertUnprocessable()->assertJsonValidationErrors('items.0.product_key');
        }
        $this->assertSame(0, LaboratoryPurchaseOrder::count());
        $this->assertSame(0, DB::table('suppliers')->count());
    }

    public function test_store_preserves_all_lines_and_totals_with_canonical_catalog_descriptions(): void
    {
        $this->withoutPurchaseAuthorization();
        $data = $this->payload();
        $data['items'] = array_fill(0, 3, $data['items'][0]);
        $this->post($this->url('store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $order = LaboratoryPurchaseOrder::sole();
        $this->assertCount(3, $order->items);
        foreach ($order->items as $item) {
            $this->assertSame('oncologicos:1', $item['product_key']);
            $this->assertSame('Medicamento 1 - Frasco 100 mg - Marca', $item['description']);
        }
        $this->assertSame('600.00', $order->subtotal);
        $this->assertSame('684.40', $order->total);
        $this->assertSame('Norte - Central Uno', $order->delivery_attention);
        $this->assertSame('oncologicos', $order->inventory_destination);
        $this->assertEquals(1, $order->warehouse_id);
        $this->assertEquals(1, $order->delivery_laboratory_id);
    }

    public function test_popup_store_returns_the_created_order_and_download_url_without_leaving_the_form(): void
    {
        $this->withoutPurchaseAuthorization();
        $this->postJson($this->url('store').'?purchase_popup=1', $this->payload())
            ->assertCreated()->assertJsonPath('folio', 'OC001')
            ->assertJsonPath('download_url', route('admin.oncologicos.laboratory.purchase-orders.download', [1, 1]));
        $this->assertSame(1, LaboratoryPurchaseOrder::count());
        $this->assertSame('220.40', LaboratoryPurchaseOrder::sole()->total);
    }

    public function test_store_sends_the_order_to_the_central_purchase_order_system(): void
    {
        $this->withoutPurchaseAuthorization();
        $this->actingAs($this->farmasomaBuyer());
        $this->fakeFarmasoma();
        DB::table('suppliers')->insert(['name' => 'Datos locales desactualizados', 'rfc' => 'AAA010101AAA', 'status' => 'active']);

        $payload = array_replace($this->payload(), [
            'supplier_rfc' => 'AAA010101AAA',
            'supplier_bank_details' => 'Una cuenta capturada en el navegador',
            'oc_link_id' => self::FARMASOMA_LINK_ID,
            'is_credit' => 1,
            'credit_days' => 30,
            'due_date' => '2026-10-04',
        ]);

        $this->postJson($this->url('store').'?purchase_popup=1', $payload)
            ->assertCreated()
            ->assertJsonPath('oc_sync.status', 'synced')
            ->assertJsonPath('oc_sync.folio', 'OC-MP-1');

        $order = LaboratoryPurchaseOrder::sole();
        $this->assertSame('synced', $order->oc_sync_status);
        $this->assertSame('OC-MP-1', $order->oc_remote_folio);
        $this->assertSame('Proveedor autorizado', $order->supplier);
        $this->assertSame('Contacto de compras', $order->supplier_contact);
        $this->assertSame('55 1234 5678', $order->supplier_phone);
        $this->assertSame('Dirección fiscal', $order->supplier_address);
        $this->assertSame("Banco: Banco de prueba\nCuenta: 000123", $order->supplier_bank_details);
        $this->assertDatabaseHas('suppliers', ['name' => 'Datos locales desactualizados', 'rfc' => 'AAA010101AAA']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer secret')
            && $request['external_folio'] === $order->folio
            && $request['provider_rfc'] === 'AAA010101AAA'
            && $request['credit_days'] === 30);
    }

    public function test_purchase_form_lists_only_current_farmasoma_providers_for_the_linked_flow(): void
    {
        $this->actingAs($this->farmasomaBuyer());
        $this->fakeFarmasoma();
        DB::table('suppliers')->insert([
            ['name' => 'Datos locales desactualizados', 'rfc' => 'AAA010101AAA', 'status' => 'active'],
            ['name' => 'Proveedor solo local', 'rfc' => 'BBB010101BBB', 'status' => 'active'],
        ]);
        request()->merge(['purchase_popup' => true]);

        $view = app(LaboratoryPurchaseOrderController::class)->create(Laboratory::findOrFail(1), app(PurchaseOrderSyncService::class));

        $data = $view->getData();
        $this->assertSame(['Proveedor autorizado'], $data['supplierOptions']->pluck('name')->all());
        $this->assertSame('Contacto de compras', $data['supplierOptions']->sole()['contact_name']);
        $this->assertSame(self::FARMASOMA_LINK_ID, $data['farmasomaLinkId']);
        $this->assertTrue($data['useFarmasomaProviders']);
    }

    public function test_order_requires_a_current_authorized_provider_and_link(): void
    {
        $this->withoutPurchaseAuthorization();
        $this->actingAs($this->farmasomaBuyer());
        $this->fakeFarmasoma();

        foreach ([
            ['supplier_rfc' => 'BBB010101BBB', 'oc_link_id' => self::FARMASOMA_LINK_ID],
            ['supplier_rfc' => 'AAA010101AAA', 'oc_link_id' => '4eae9d6d-4271-4051-ab7c-ca98ae36d890'],
        ] as $data) {
            $this->postJson($this->url('store'), array_replace($this->payload(), $data))
                ->assertUnprocessable()->assertJsonValidationErrors('supplier_rfc');
        }

        $this->assertSame(0, LaboratoryPurchaseOrder::count());
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_catalog_reports_an_old_farmasoma_response_even_when_it_contains_a_valid_provider(): void
    {
        $buyer = $this->farmasomaBuyer();
        config()->set('services.purchase_orders.api_url', self::FARMASOMA_ORDERS_URL);
        config()->set('services.purchase_orders.token', 'secret');
        $basicProvider = ['name' => 'Proveedor autorizado', 'rfc' => 'AAA010101AAA'];
        $responses = Http::sequence()
            ->push(['providers' => [$basicProvider], 'link_id' => self::FARMASOMA_LINK_ID])
            ->push(['providers' => [$basicProvider + [
                'contact_name' => null, 'phone' => null, 'address' => null, 'bank_details' => null,
            ]], 'link_id' => self::FARMASOMA_LINK_ID]);
        Http::fake([self::FARMASOMA_ORDERS_URL.'/providers*' => $responses]);

        $service = app(PurchaseOrderSyncService::class);
        $oldCatalog = $service->providers($buyer);
        $this->assertSame('AAA010101AAA', $oldCatalog['options'][0]['rfc']);
        $this->assertStringContainsString('datos incompletos', $oldCatalog['error']);
        $this->assertNull($service->providers($buyer)['error']);
    }

    private function farmasomaBuyer(): User
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('model_id');
            $table->string('model_type');
        });
        Schema::create('personnel_profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->json('positions');
        });

        $buyer = User::create(['name' => 'Compradora', 'username' => 'compradora', 'is_active' => true]);
        $roleId = DB::table('roles')->insertGetId(['name' => 'Admin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_id' => $buyer->id, 'model_type' => $buyer->getMorphClass()]);
        DB::table('personnel_profiles')->insert(['user_id' => $buyer->id, 'positions' => json_encode(['Responsable sanitario'])]);

        return $buyer;
    }

    private function fakeFarmasoma(): void
    {
        config()->set('services.purchase_orders.api_url', self::FARMASOMA_ORDERS_URL);
        config()->set('services.purchase_orders.token', 'secret');
        Http::fake([
            self::FARMASOMA_ORDERS_URL.'/providers*' => Http::response([
                'providers' => [[
                    'name' => 'Proveedor autorizado', 'rfc' => 'AAA010101AAA', 'contact_name' => 'Contacto de compras',
                    'phone' => '55 1234 5678', 'address' => 'Dirección fiscal', 'bank_details' => "Banco: Banco de prueba\nCuenta: 000123",
                ]],
                'link_id' => self::FARMASOMA_LINK_ID,
            ]),
            self::FARMASOMA_ORDERS_URL => Http::response(['purchase_order' => ['id' => 99, 'folio' => 'OC-MP-1']], 201),
        ]);
    }

    public function test_one_order_cannot_mix_subwarehouses_or_warehouses_across_its_lines(): void
    {
        $this->withoutPurchaseAuthorization();
        foreach (['antibioticos:2', 'oncologicos:3', 'oncologicos:4'] as $foreignProduct) {
            $data = $this->payload();
            $data['items'] = array_fill(0, 4, $data['items'][0]);
            $data['items'][3]['product_key'] = $foreignProduct;
            $this->postJson($this->url('store'), $data)->assertUnprocessable()
                ->assertJsonValidationErrors('items.3.product_key');
        }
        $data = $this->payload();
        $data['inventory_destination'] = ['oncologicos', 'antibioticos'];
        $this->postJson($this->url('store'), $data)->assertUnprocessable()
            ->assertJsonValidationErrors('inventory_destination');
        $this->assertSame(0, LaboratoryPurchaseOrder::count());
        $this->assertSame(0, DB::table('suppliers')->count());
    }

    public function test_catalog_endpoint_requires_authentication_and_purchase_permission(): void
    {
        $this->getJson($this->url())->assertUnauthorized();
        $route = app('router')->getRoutes()->getByName('admin.oncologicos.laboratory.purchase-orders.products');
        $this->assertContains('can:oncologicos_laboratory_index', $route->gatherMiddleware());
        $this->assertContains('menu.access', $route->gatherMiddleware());
    }

    public function test_prepared_by_uses_the_logged_in_users_full_name_and_is_preserved_in_the_pdf(): void
    {
        $this->withoutPurchaseAuthorization();
        $user = User::create(['name' => 'Ana Maria', 'lastname' => 'Lopez Ruiz']);
        $data = $this->payload();
        $data['prepared_by'] = 'Nombre enviado manualmente';
        $this->actingAs($user)->post($this->url('store'), $data)->assertSessionHasNoErrors()->assertRedirect();

        $order = LaboratoryPurchaseOrder::sole()->load(['laboratory', 'deliveryLaboratory', 'warehouse', 'creator']);
        $this->assertSame($user->id, $order->created_by);
        $this->assertSame('Ana Maria Lopez Ruiz', $order->prepared_by);
        $html = view('admin.oncologicos.laboratory.purchase-orders.pdf', compact('order'))->render();
        $this->assertStringContainsString('>Ana Maria Lopez Ruiz</div>', $html);
        $this->assertStringNotContainsString('Nombre enviado manualmente', $html);

        // Historical orders retain the name captured when they were created.
        $order->creator->name = 'Otro nombre';
        $html = view('admin.oncologicos.laboratory.purchase-orders.pdf', compact('order'))->render();
        $this->assertStringContainsString('>Ana Maria Lopez Ruiz</div>', $html);
        $order->prepared_by = null;
        $html = view('admin.oncologicos.laboratory.purchase-orders.pdf', compact('order'))->render();
        $this->assertStringContainsString('>Otro nombre Lopez Ruiz</div>', $html);
    }
}
