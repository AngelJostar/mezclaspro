<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InstitucionController;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Support\HospitalAddress;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\InstitutionHospitalFields;
use Tests\TestCase;

class HospitalAddressTest extends TestCase
{
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = InstitutionHospitalFields::seed();
        (require database_path('migrations/2026_12_09_120000_add_structured_address_to_hospitals.php'))->up();
        Schema::table('hospitals', fn (Blueprint $table) => $table->string('country')->nullable());
        $this->actingAs($this->fixture['manager']);
    }

    private function address(array $overrides = []): array
    {
        return array_merge(['street' => 'Avenida Salud', 'exterior_number' => '120-B', 'interior_number' => '0',
            'municipality' => 'Benito Juárez', 'state' => 'Ciudad de México', 'postal_code' => '01234',
            'neighborhood' => 'Del Valle', 'country' => 'México'], $overrides);
    }

    private function url(): string
    {
        return route('admin.instituciones.hospitals.address.edit', [$this->fixture['institution'], $this->fixture['hospital']]);
    }

    public function test_creation_saves_separate_fields_and_the_complete_address(): void
    {
        $this->post(route('admin.instituciones.hospitals.store', $this->fixture['institution']), $this->address() + [
            'name_hp' => 'Hospital nuevo', 'unit_type' => 'Hospital general',
            'access_username' => 'hospital.address.test', 'access_password' => 'Test-password9',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.instituciones.hospitals', $this->fixture['institution']));
        $hospital = Hospital::where('name', 'Hospital nuevo')->firstOrFail();
        $this->assertSame('01234', $hospital->postal_code);
        $this->assertSame('0', $hospital->interior_number);
        $this->assertSame('Avenida Salud 120-B Int. 0, Del Valle, Benito Juárez, Ciudad de México, C.P. 01234, México', $hospital->full_address);
        $this->assertSame($hospital->full_address, $hospital->adress);
        $this->assertTrue($this->fixture['institution']->hospitals()->whereKey($hospital->id)->exists());
    }

    public function test_address_editor_updates_only_address_and_the_table_displays_it(): void
    {
        $version = $this->getJson($this->url())->assertOk()->json('version');
        $this->patchJson($this->url(), $this->address() + ['version' => $version, 'name' => 'No cambiar'])->assertOk();
        $hospital = $this->fixture['hospital']->fresh();
        $this->assertSame('Hospital de prueba', $hospital->name);
        $this->assertSame('Avenida Salud 120-B Int. 0', $hospital->street_number);
        $this->assertSame($hospital->full_address, $hospital->adress);
        $this->assertCount(1, $hospital->distributionRoutes);
        $this->assertCount(1, $hospital->salespeople);
        $html = app(InstitucionController::class)->hospitales(Request::create('/'), $this->fixture['institution'])->render();
        $this->assertStringContainsString('Dirección completa', $html);
        $this->assertStringContainsString(e($hospital->full_address), $html);
    }

    public function test_interior_is_optional_and_required_fields_are_enforced(): void
    {
        $version = $this->getJson($this->url())->json('version');
        $this->patchJson($this->url(), $this->address(['street' => '', 'exterior_number' => '']) + ['version' => $version])
            ->assertUnprocessable()->assertJsonValidationErrors(['street', 'exterior_number']);
        $this->assertSame('Direccion de prueba', $this->fixture['hospital']->fresh()->adress);
        $this->patchJson($this->url(), $this->address(['exterior_number' => 'S/N', 'interior_number' => '']) + ['version' => $version])->assertOk();
        $this->assertStringNotContainsString('Int.', $this->fixture['hospital']->fresh()->full_address);
    }

    public function test_stale_edits_do_not_overwrite_the_new_address(): void
    {
        $version = $this->getJson($this->url())->json('version');
        $this->patchJson($this->url(), $this->address() + ['version' => $version])->assertOk();
        $this->patchJson($this->url(), $this->address(['street' => 'Anterior']) + ['version' => $version])->assertConflict();
        $this->assertSame('Avenida Salud', $this->fixture['hospital']->fresh()->street);
    }

    public function test_permission_and_institution_membership_are_required(): void
    {
        $other = Institucion::create(['nombre' => 'Ajena']);
        $url = route('admin.instituciones.hospitals.address.edit', [$other, $this->fixture['hospital']]);
        $this->getJson($url)->assertNotFound();
        $this->patchJson($url, $this->address())->assertNotFound();
        $this->actingAs($this->fixture['client']);
        $this->getJson($this->url())->assertForbidden();
        $this->patchJson($this->url(), $this->address())->assertForbidden();
    }

    public function test_existing_free_text_and_incomplete_addresses_remain_visible(): void
    {
        $hospital = $this->fixture['hospital'];
        $this->assertSame('Direccion de prueba', $hospital->full_address);
        $hospital->adress = '';
        $hospital->municipality = 'Metepec';
        $hospital->state = 'Estado de México';
        $this->assertSame('Metepec, Estado de México', $hospital->full_address);
    }

    public function test_general_edit_keeps_old_address_unless_the_popup_is_applied(): void
    {
        $hospital = $this->fixture['hospital'];
        $url = route('admin.hospitals.update', $hospital);
        $this->put($url, ['name' => 'Nombre nuevo', 'is_active' => 1, 'address_changed' => 0])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Direccion de prueba', $hospital->fresh()->adress);
        $this->put($url, $this->address() + ['name' => 'Nombre nuevo', 'is_active' => 1, 'address_changed' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(HospitalAddress::format($this->address()), $hospital->fresh()->full_address);
    }
}
