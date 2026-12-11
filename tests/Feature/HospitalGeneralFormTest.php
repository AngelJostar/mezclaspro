<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\Institucion;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\HospitalGeneralForm;
use Tests\TestCase;

class HospitalGeneralFormTest extends TestCase
{
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = HospitalGeneralForm::seed();
        $this->actingAs($this->fixture['manager']);
    }

    private function url(): string
    {
        return route('admin.instituciones.hospitals.general.edit', [$this->fixture['institution'], $this->fixture['hospital']]);
    }

    private function data(array $changes = []): array
    {
        return array_replace(HospitalGeneralForm::profile(), [
            'name_hp' => 'Hospital actualizado', 'coordinates' => '20.5, -100.2', 'address_changed' => 0,
            'laboratory_id' => $this->fixture['nextLaboratory']->id,
            'access_user_id' => $this->fixture['account']->id, 'access_username' => 'hospital.actual',
            'access_password' => '', 'hospital_version' => $this->get($this->url())->assertOk()->viewData('hospitalVersion'),
        ], $changes);
    }

    public function test_popup_forms_include_all_existing_fields_and_edit_prefills_current_values(): void
    {
        $response = $this->get($this->url().'?hospital_popup=1')->assertOk()->assertSee('hospital-form-embedded', false);
        $prefill = $response->viewData('prefill');
        foreach (HospitalGeneralForm::profile() as $field => $value) $this->assertSame($value, $prefill[$field]);
        $this->assertSame('hospital.actual', $prefill['access_username']);
        $this->assertSame('19.4, -99.1', $prefill['coordinates']);
        foreach (['name_hp', 'short_name', 'fiscal_name', 'laboratory_id', 'contact_name', 'access_username', 'street'] as $field) {
            $response->assertSee('name="'.$field.'"', false);
        }
        $response->assertDontSee('Actual-password9', false)->assertSee('Guardar cambios');
        $this->get(route('admin.instituciones.hospitals.create', $this->fixture['institution']).'?hospital_popup=1')
            ->assertOk()->assertSee('hospital-form-embedded', false)->assertSee('data-hospital-general-form', false)
            ->assertSee('data-auto-open="false"', false)->assertDontSee('value="hospital.actual"', false);
        $this->get($this->url())->assertOk()->assertSee('Editar información general del hospital');
    }

    public function test_full_edit_saves_fields_without_changing_unrelated_assignments_or_password(): void
    {
        $password = $this->fixture['account']->password;
        $address = $this->fixture['hospital']->adress;
        $data = $this->data(['operation_days' => [], 'service_oncology' => false, 'email' => 'nuevo@example.test',
            'access_username' => 'hospital.nuevo', 'internal_key' => 'H-002', 'is_active' => false]);
        $this->putJson($this->url(), $data)->assertOk()->assertJsonStructure(['redirect']);
        $hospital = $this->fixture['hospital']->fresh();
        $this->assertSame('Hospital actualizado', $hospital->name);
        $this->assertSame([], $hospital->operation_days);
        $this->assertSame('nuevo@example.test', $hospital->email);
        $this->assertFalse($hospital->is_active);
        $this->assertFalse($hospital->offersService('oncology'));
        $this->assertSame('H-002', $hospital->internal_key);
        $this->assertSame($address, $hospital->adress);
        $this->assertEquals($data['laboratory_id'], $hospital->laboratory_id);
        $this->assertSame(20.5, $hospital->latitude);
        $this->assertSame(-100.2, $hospital->longitude);
        $this->assertEquals(14, $hospital->onco_medicine_list_id);
        $this->assertCount(1, $hospital->distributionRoutes);
        $this->assertCount(1, $hospital->salespeople);
        $this->assertCount(1, $hospital->instituciones);
        $this->assertSame('hospital.nuevo', $this->fixture['account']->fresh()->username);
        $this->assertSame($password, $this->fixture['account']->fresh()->password);
        $this->putJson($this->url(), $data)->assertConflict();
    }

    public function test_address_and_password_are_updated_when_explicitly_supplied(): void
    {
        $data = $this->data(['address_changed' => 1, 'access_password' => 'Nueva-password9'])
            + array_replace(HospitalGeneralForm::address(), ['street' => 'Calle Nueva']);
        $this->putJson($this->url(), $data)->assertOk();
        $this->assertStringContainsString('Calle Nueva 120-B Int. 0', $this->fixture['hospital']->fresh()->full_address);
        $this->assertSame('01234', $this->fixture['hospital']->fresh()->postal_code);
        $this->assertTrue(Hash::check('Nueva-password9', $this->fixture['account']->fresh()->password));
    }

    public function test_validation_prevents_partial_updates_and_rejects_invalid_centrals(): void
    {
        $data = $this->data(['email' => 'invalid', 'coordinates' => '999, 0', 'laboratory_id' => $this->fixture['inactiveLaboratory']->id]);
        $this->putJson($this->url(), $data)->assertUnprocessable()->assertJsonValidationErrors(['email', 'laboratory_id']);
        $this->assertSame('Hospital de prueba', $this->fixture['hospital']->fresh()->name);
        $this->putJson($this->url(), $this->data(['coordinates' => '999, 0']))
            ->assertUnprocessable()->assertJsonValidationErrors('coordinates');
        $this->fixture['otherHospital']->update(['internal_key' => 'DUPLICADA']);
        $this->putJson($this->url(), $this->data(['internal_key' => 'DUPLICADA', 'access_username' => $this->fixture['client']->username]))
            ->assertUnprocessable()->assertJsonValidationErrors(['internal_key', 'access_username']);
    }

    public function test_permission_membership_and_account_ownership_are_enforced(): void
    {
        $data = $this->data();
        $other = Institucion::create(['nombre' => 'Institución ajena']);
        $url = route('admin.instituciones.hospitals.general.edit', [$other, $this->fixture['hospital']]);
        $this->get($url)->assertNotFound();
        $this->putJson($url, $data)->assertNotFound();
        $this->putJson($this->url(), array_replace($data, ['access_user_id' => $this->fixture['manager']->id]))->assertNotFound();
        $this->actingAs($this->fixture['client']);
        $this->get($this->url())->assertForbidden();
        $this->putJson($this->url(), $data)->assertForbidden();
        $editor = $this->fixture['nextSeller'];
        $editor->syncRoles('Admin');
        Permission::findOrCreate('menu.instituciones.hospitals', 'web');
        $editor->givePermissionTo('menu.instituciones.hospitals');
        $this->actingAs($editor);
        $this->get($this->url())->assertOk()->assertDontSee('name="access_username"', false);
        $this->putJson($this->url(), $data)->assertForbidden();
        unset($data['access_username'], $data['access_password'], $data['access_user_id']);
        $this->putJson($this->url(), $data)->assertOk();
    }

    public function test_creation_from_popup_saves_hospital_and_returns_json_instead_of_navigation(): void
    {
        $data = array_replace(HospitalGeneralForm::profile(), HospitalGeneralForm::address(), [
            'name_hp' => 'Nuevo hospital popup', 'internal_key' => 'H-NEW', 'laboratory_id' => $this->fixture['laboratory']->id,
            'access_username' => 'hospital.popup', 'access_password' => 'Popup-password9',
        ]);
        $this->postJson(route('admin.instituciones.hospitals.store', $this->fixture['institution']), $data)
            ->assertOk()->assertJsonPath('redirect', route('admin.instituciones.hospitals', $this->fixture['institution']));
        $hospital = Hospital::where('name', 'Nuevo hospital popup')->firstOrFail();
        $this->assertTrue($this->fixture['institution']->hospitals()->whereKey($hospital->id)->exists());
        $this->assertSame('hospital.popup', $hospital->users()->first()->username);
        $this->assertSame('01234', $hospital->postal_code);
    }
}
