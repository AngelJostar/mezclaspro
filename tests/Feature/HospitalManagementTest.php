<?php

namespace Tests\Feature;

use App\Models\Hospital;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\HospitalCredentialList;
use Tests\Fixtures\HospitalManagement;
use Tests\TestCase;

class HospitalManagementTest extends TestCase
{
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = HospitalManagement::seed();
        $this->actingAs($this->fixture['manager']);
    }

    public function test_edit_form_supports_embedded_and_standalone_dialog_and_json_save(): void
    {
        $hospital = $this->fixture['hospital'];
        $this->get(route('admin.hospitals.edit', $hospital))->assertOk()->assertSee('data-hospital-edit-dialog', false)->assertSee('Cerrar edición del hospital');
        $this->get(route('admin.hospitals.edit', [$hospital, 'hospital_popup' => 1]))->assertOk()
            ->assertSee('data-hospital-general-form', false)->assertDontSee('data-hospital-edit-dialog', false)
            ->assertSee('Hospital de prueba')->assertSee('Lista oncológica')->assertSee('Lista nutricional');
        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => '', 'is_active' => 1])->assertUnprocessable();
        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => 'Hospital editado', 'is_active' => 0, 'address_changed' => 0])
            ->assertOk()->assertJsonPath('redirect', route('admin.hospitals.index'));
        $this->assertSame('Hospital editado', $hospital->fresh()->name);
        $this->assertEquals(0, $hospital->fresh()->is_active);
        $this->assertSame('Avenida Salud', $hospital->fresh()->street);
    }

    public function test_edit_form_captures_clues_normalizes_it_and_leaves_it_untouched_when_absent(): void
    {
        $hospital = $this->fixture['hospital'];
        $this->get(route('admin.hospitals.edit', $hospital))->assertOk()->assertSee('name="clues"', false);

        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => 'Hospital editado', 'is_active' => 1, 'clues' => '  mcssa000123 '])
            ->assertOk();
        $this->assertSame('MCSSA000123', $hospital->fresh()->clues);

        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => 'Hospital editado', 'is_active' => 1])->assertOk();
        $this->assertSame('MCSSA000123', $hospital->fresh()->clues);

        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => 'Hospital editado', 'is_active' => 1, 'clues' => ''])->assertOk();
        $this->assertNull($hospital->fresh()->clues);

        $this->putJson(route('admin.hospitals.update', $hospital), ['name' => 'Hospital editado', 'is_active' => 1, 'clues' => str_repeat('A', 31)])
            ->assertUnprocessable();
    }

    public function test_confirmed_deletion_removes_only_the_selected_hospital_from_lists_and_preserves_history(): void
    {
        $hospital = HospitalCredentialList::hospital('Hospital sin operaciones');
        $hospital->instituciones()->attach($this->fixture['institution']);
        $this->deleteJson(route('admin.hospitals.destroy', $hospital), ['confirmed' => 1])->assertOk();
        $this->assertFalse(Hospital::whereKey($hospital->id)->exists());
        $this->assertTrue(Hospital::withTrashed()->findOrFail($hospital->id)->trashed());
        $this->assertTrue(DB::table('cliente_hospital')->where('hospital_id', $hospital->id)->exists());
        $this->assertFalse($this->fixture['institution']->hospitals()->whereKey($hospital->id)->exists());
        $this->assertTrue(Hospital::whereKey($this->fixture['hospital']->id)->exists());
        $this->assertTrue($this->fixture['hospital']->instituciones()->exists());
    }

    public function test_confirmation_and_hospital_permission_are_required(): void
    {
        $hospital = HospitalCredentialList::hospital();
        $this->deleteJson(route('admin.hospitals.destroy', $hospital))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->actingAs($this->fixture['client']);
        $this->deleteJson(route('admin.hospitals.destroy', $hospital), ['confirmed' => 1])->assertForbidden();
        $this->assertTrue(Hospital::whereKey($hospital->id)->exists());
    }

    public function test_deletion_disables_users_and_preserves_operations_and_hospital_names(): void
    {
        $hospital = $this->fixture['hospital'];
        $this->deleteJson(route('admin.hospitals.destroy', $hospital), ['confirmed' => 1])->assertOk();
        $this->assertTrue($hospital->users()->exists());
        $this->assertFalse((bool) $this->fixture['account']->fresh()->is_active);
        $this->assertTrue($this->fixture['account']->fresh()->isBlockedByHospital());
        $this->assertSame($hospital->name, $this->fixture['account']->fresh()->hospital->name);
        $this->get(route('admin.hospitals.edit', $hospital))->assertNotFound();
        Schema::create('hospital_conciliation_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hospital_id')->constrained()->cascadeOnDelete();
        });
        $other = HospitalCredentialList::hospital('Hospital con conciliación');
        DB::table('hospital_conciliation_submissions')->insert(['hospital_id' => $other->id]);
        $this->deleteJson(route('admin.hospitals.destroy', $other), ['confirmed' => 1])->assertOk();
        $this->assertFalse(Hospital::whereKey($other->id)->exists());
        $this->assertSame(1, DB::table('hospital_conciliation_submissions')->where('hospital_id', $other->id)->count());
    }
}
