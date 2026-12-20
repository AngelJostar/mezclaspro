<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\User;
use App\Services\InstitutionBillingPendingSummaryService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SupplierCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'services.purchase_orders.supplier_buyer_id' => 0,
        ]);
        DB::purge('sqlite');
        foreach ([
            '2014_10_12_000000_create_users_table.php',
            '2014_10_12_200000_add_two_factor_columns_to_users_table.php',
            '2024_04_11_013606_create_permission_tables.php',
            '2024_05_21_124030_create_notifications_table.php',
            '2026_08_19_000007_add_credential_password_to_users_table.php',
            '2026_08_19_000008_add_training_credentials_to_users_table.php',
            '2026_08_20_000007_create_suppliers_table.php',
            '2026_08_20_000009_add_registration_fields_to_suppliers_table.php',
            '2026_12_17_000001_add_farmasoma_link_to_suppliers.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable();
        });
        Schema::create('personnel_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->json('positions');
            $table->timestamps();
        });
        // The admin sidebar counts requests and orders when the supplier views render.
        Schema::create('solicituds', fn (Blueprint $table) => $table->string('estado')->nullable());
        Schema::create('solicitud_oncos', function (Blueprint $table) {
            $table->string('tipo_solicitud');
            $table->string('estado')->nullable();
        });
        Schema::create('laboratory_purchase_orders', fn (Blueprint $table) => $table->foreignId('created_by'));

        $this->mock(InstitutionBillingPendingSummaryService::class)
            ->shouldReceive('counts')->andReturn(['yellow' => 0, 'red' => 0]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_superadministrator_can_open_and_filter_the_supplier_catalog(): void
    {
        Supplier::create([
            'name' => 'Farmaceutica Nacional, S.A. de C.V.',
            'rfc' => 'FNA180215KQ2',
            'contact_name' => 'Laura Mendoza',
            'phone' => '55 4890 2176',
            'email' => 'laura@farmnacional.mx',
            'category' => 'Medicamentos',
            'location' => 'CDMX',
            'status' => Supplier::STATUS_ACTIVE,
        ]);

        Supplier::create([
            'name' => 'Servicios Biomedicos Integrales',
            'category' => 'Servicios',
            'status' => Supplier::STATUS_INACTIVE,
        ]);

        $this->actingAs($this->superadministrator())
            ->get(route('admin.suppliers.index', ['search' => 'Farmaceutica']))
            ->assertOk()
            ->assertSee('Catalogo de proveedores')
            ->assertSee('Alta de proveedor')
            ->assertSee('Farmaceutica Nacional')
            ->assertSee('data-column="1"', false)
            ->assertSee('data-sort-column="1"', false)
            ->assertSee('js-supplier-filter-row', false)
            ->assertDontSee('Servicios Biomedicos Integrales');
    }

    public function test_superadministrator_can_create_and_update_a_supplier(): void
    {
        $manager = $this->superadministrator();
        Storage::fake('local');

        $this->actingAs($manager)
            ->post(route('admin.suppliers.store'), [
                'assigned_buyer_id' => $manager->id,
                'name' => 'MedSupply Mexico, S.A. de C.V.',
                'commercial_name' => 'MedSupply Mexico',
                'rfc' => 'msm200410ab7',
                'contact_name' => 'Carlos Robles',
                'phone' => '55 7612 4380',
                'email' => 'carlos@medsupply.mx',
                'category' => 'Material de curacion',
                'subcategory' => 'Material de curacion',
                'location' => 'Estado de Mexico',
                'municipality' => 'Naucalpan',
                'postal_code' => '53000',
                'address' => 'Av. Industria 100, Naucalpan, Estado de Mexico',
                'bank_name' => 'BBVA',
                'bank_account' => '1234567890',
                'bank_clabe' => '012345678901234567',
                'bank_reference' => 'MEDSUPPLY-COMPRAS',
                'status' => Supplier::STATUS_ACTIVE,
                'tax_certificate' => UploadedFile::fake()->create('constancia.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $supplier = Supplier::where('rfc', 'MSM200410AB7')->firstOrFail();
        Storage::disk('local')->assertExists($supplier->tax_certificate_path);

        $this->assertSame($manager->id, $supplier->assigned_buyer_id);
        $this->assertStringContainsString('CLABE: 012345678901234567', $supplier->bank_details);

        $this->actingAs($manager)
            ->put(route('admin.suppliers.update', $supplier), [
                'assigned_buyer_id' => $manager->id,
                'name' => $supplier->name,
                'commercial_name' => $supplier->commercial_name,
                'rfc' => $supplier->rfc,
                'contact_name' => $supplier->contact_name,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'category' => $supplier->category,
                'subcategory' => $supplier->subcategory,
                'location' => $supplier->location,
                'municipality' => $supplier->municipality,
                'postal_code' => $supplier->postal_code,
                'address' => $supplier->address,
                'bank_name' => $supplier->bank_name,
                'bank_account' => $supplier->bank_account,
                'bank_clabe' => $supplier->bank_clabe,
                'bank_reference' => $supplier->bank_reference,
                'status' => Supplier::STATUS_REVIEW,
            ])
            ->assertRedirect(route('admin.suppliers.show', $supplier));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'status' => Supplier::STATUS_REVIEW,
        ]);
    }

    public function test_superadministrator_can_open_the_complete_supplier_registration_form(): void
    {
        $this->actingAs($this->superadministrator())
            ->get(route('admin.suppliers.create'))
            ->assertOk()
            ->assertSee('Nuevo proveedor')
            ->assertSee('Comprador asignado')
            ->assertSee('Contacto y domicilio')
            ->assertSee('Datos bancarios')
            ->assertSee('Documentaci&oacute;n', false)
            ->assertSee('Guardar proveedor');
    }

    public function test_farmasoma_import_and_registration_use_the_configured_buyer_and_keep_pending_records(): void
    {
        $buyer = User::factory()->create(['hospital_id' => null, 'is_active' => true]);
        $buyer->assignRole(Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']));
        $buyer->personnelProfile()->create(['positions' => ['Responsable sanitario']]);
        $link = (string) Str::uuid();
        $url = 'https://farmasoma.example.test/api/integrations/mezclas/purchase-orders/suppliers';
        config([
            'services.purchase_orders.supplier_buyer_id' => $buyer->id,
            'services.purchase_orders.api_url' => Str::beforeLast($url, '/suppliers'),
            'services.purchase_orders.token' => 'test-token',
        ]);
        $existing = Supplier::create([
            'rfc' => 'LOC010101AAA', 'name' => 'Ficha local', 'phone' => '5551234500',
        ]);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($url, $link, $buyer) {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-token'));
            if ($request->method() === 'GET') {
                $this->assertSame($url.'?creator_id='.$buyer->id, $request->url());

                return Http::response(['link_id' => $link, 'suppliers' => [
                    ['id' => 21, 'rfc' => 'IMP010101AAA', 'name' => 'Importado de Farmasoma'],
                    ['id' => 23, 'rfc' => 'LOC010101AAA', 'name' => 'Nombre de Farmasoma',
                        'phone' => '5551234599', 'bank_name' => 'Banco de Farmasoma'],
                ]]);
            }

            $this->assertSame($url, $request->url());
            $this->assertSame((string) $buyer->id, $request['creator_id']);
            $this->assertSame($link, $request['link_id']);
            $this->assertSame('alta@example.test', $request['email']);
            $this->assertSame('NUE010101AAA', $request['rfc']);

            return $request['name'] === 'Alta pendiente'
                ? Http::response([], 503)
                : Http::response(['provider' => ['id' => 22, 'rfc' => $request['rfc']]], 201);
        });

        $this->actingAs($this->superadministrator())
            ->post(route('admin.suppliers.farmasoma.import'))->assertRedirect();
        $this->post(route('admin.suppliers.farmasoma.import'))->assertRedirect();
        $this->assertSame(1, Supplier::where('rfc', 'IMP010101AAA')->count());
        $this->assertDatabaseHas('suppliers', [
            'id' => $existing->id, 'farmasoma_provider_id' => 23, 'assigned_buyer_id' => $buyer->id,
            'name' => 'Ficha local', 'phone' => '5551234500', 'bank_name' => 'Banco de Farmasoma',
        ]);
        $this->get(route('admin.suppliers.index'))->assertOk()->assertSee('Importado de Farmasoma');

        $this->post(route('admin.suppliers.store'), [
            'assigned_buyer_id' => $buyer->id, 'name' => 'Alta pendiente', 'rfc' => 'nue010101aaa',
            'contact_name' => 'Contacto de prueba', 'phone' => '5551234567', 'email' => 'alta@example.test',
            'category' => 'Medicamentos', 'subcategory' => 'Prueba', 'location' => 'CDMX',
            'municipality' => 'Cuauhtémoc', 'postal_code' => '06000', 'address' => 'Domicilio de prueba',
            'bank_name' => 'Banco de prueba', 'bank_account' => '01234', 'bank_clabe' => '012345678901234567',
            'bank_reference' => 'PRUEBA', 'status' => Supplier::STATUS_ACTIVE,
        ])->assertRedirect()->assertSessionHas('supplier_sync_warning');

        $supplier = Supplier::where('rfc', 'NUE010101AAA')->firstOrFail();
        $this->assertNull($supplier->farmasoma_provider_id);
        $this->assertSame($link, $supplier->farmasoma_link_id);
        $supplier->update(['name' => 'Alta confirmada']);

        $this->post(route('admin.suppliers.farmasoma.send', $supplier))
            ->assertRedirect()->assertSessionHas('supplier_sync_success');
        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id, 'farmasoma_provider_id' => 22]);
    }

    private function superadministrator(): User
    {
        $user = User::factory()->create(['hospital_id' => null]);
        $user->assignRole(Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]));

        return $user;
    }
}
