<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\HospitalCredentialList;
use Tests\TestCase;

class HospitalAccessCreationTest extends TestCase
{
    public function test_client_form_opens_without_warehouse_and_creates_a_hospital_account(): void
    {
        config(['database.default' => 'hospital_access_test', 'database.connections.hospital_access_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        $manager = HospitalCredentialList::seed();
        $manager->refresh();
        Schema::table('users', fn (Blueprint $table) => $table->string('lastname')->nullable());
        $hospital = HospitalCredentialList::hospital();
        $client = Role::findByName('Cliente');
        $client->givePermissionTo(Permission::findOrCreate('nutricionales_solicitudes_store', 'web'));

        $this->actingAs($manager)->get(route('admin.users.create', [
            'role' => 'Cliente', 'hospital_id' => $hospital->id,
        ]))->assertOk()->assertViewHas('selectedRoleIds', [$client->id])
            ->assertViewHas('selectedHospitalId', $hospital->id)
            ->assertSee('name="hospital_id"', false)->assertDontSee('name="warehouse_id"', false);

        $this->post(route('admin.users.store'), [
            'name' => 'Cuenta', 'lastname' => 'de prueba', 'username' => 'hospital.qa',
            'password' => 'clave-ficticia', 'password_confirmation' => 'clave-ficticia',
            'hospital_id' => $hospital->id, 'roles' => [$client->id],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index', ['section' => 'instituciones']));

        $user = User::where('username', 'hospital.qa')->sole();
        $this->assertFalse($user->isInstitutionAccount());
        $this->assertSame([$hospital->id], $user->accessibleHospitalIds());
        $this->assertTrue($user->hasRole('Cliente'));
        $this->assertTrue($user->can('nutricionales_solicitudes_store'));
        $this->get(route('admin.users.edit', $user))->assertOk()->assertDontSee('name="warehouse_id"', false);
    }
}
