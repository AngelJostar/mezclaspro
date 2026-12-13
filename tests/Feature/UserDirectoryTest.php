<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TrainingPersonnelController;
use App\Models\User;
use App\Services\MenuAccess;
use App\Support\PersonnelCredentialDisplay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\MenuAccessData;
use Tests\TestCase;

class UserDirectoryTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:', 'session.driver'=>'array', 'cache.default'=>'array']);
        DB::purge('sqlite');
        $this->admin = MenuAccessData::seed();
        $this->actingAs($this->admin);
        app()->bind(\App\View\Components\AdminLayout::class, fn () => new \Tests\Fixtures\HospitalCredentialList());
    }

    public function test_directory_uses_personnel_accounts_and_updates_the_same_independent_logins(): void
    {
        $user = MenuAccessData::user('Ana', ['Verificador']);
        $user->forceFill(['username'=>'ana.demo', 'password'=>Hash::make('software-demo'), 'credential_password'=>'software-demo',
            'training_username'=>'cap.ana.demo', 'training_password'=>Hash::make('training-demo'), 'training_credential_password'=>'training-demo'])->save();
        $external = MenuAccessData::user('Hospital externo', ['Institucion']);
        $response = $this->get(route('admin.roles.index'));
        $response->assertOk()->assertSee('Acceso al software')->assertSee('Acceso a capacitación')
            ->assertSee('software-demo')->assertSee('training-demo')->assertDontSee($external->username);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $updates = ['username'=>'ana.actualizada', 'password'=>'software-nueva', 'training_username'=>'cap.ana.actualizada', 'training_password'=>'training-nueva'];
        foreach ($updates as $field => $value) {
            $routeField = str_replace('_', '-', $field);
            $this->patchJson(route('admin.users.'.$routeField.'.update', $user), [$field=>$value])->assertOk();
        }
        $user->refresh();
        $this->assertTrue(Hash::check('software-nueva', $user->password));
        $this->assertTrue(Hash::check('training-nueva', $user->training_password));
        $personnel = app(TrainingPersonnelController::class)->index(Request::create('/admin/capacitaciones/personal'))->getData()['persistedPersonnel'];
        $samePerson = collect($personnel)->first(fn ($person) => $person['user']->id === $user->id)['user'];
        $this->assertSame(PersonnelCredentialDisplay::forUser($user), PersonnelCredentialDisplay::forUser($samePerson));
        $this->assertSame($user->username, $samePerson->username);
        $this->assertSame($user->training_username, $samePerson->training_username);
        $this->get(route('admin.roles.index', ['q'=>'cap.ana.actualizada']))->assertOk()->assertSee('software-nueva')->assertSee('training-nueva');
        $this->get(route('admin.roles.index', ['q'=>'Ana Prueba']))->assertOk()->assertSee('ana.actualizada')->assertDontSee($this->admin->username);
    }

    public function test_readonly_user_directory_has_no_editors_and_cannot_change_credentials(): void
    {
        $access = app(MenuAccess::class);
        $role = Role::findByName('Verificador');
        $access->save('role', $role->id, ['menu.users.roles'=>MenuAccess::READ], 0, $this->admin);
        $reader = MenuAccessData::user('Lector', ['Verificador']);
        $target = MenuAccessData::user('Cuenta', ['Preparador de mezclas']);
        $this->actingAs($reader)->get(route('admin.roles.index'))->assertOk()->assertDontSee('type="button" data-inline-start', false);
        $url = route('admin.users.password.update', $target);
        $this->patchJson($url, ['password'=>'nueva-clave'])->assertForbidden();
        $access->save('user', $reader->id, ['menu.users.roles'=>['visible'=>true,'read'=>true,'edit'=>true]], 0, $this->admin);
        $this->patchJson($url, ['password'=>'nueva-clave'])->assertOk();
        $this->assertTrue(Hash::check('nueva-clave', $target->fresh()->password));
        $access->save('user', $reader->id, ['menu.users.roles'=>MenuAccess::NONE], 1, $this->admin);
        $this->get(route('admin.roles.index'))->assertForbidden();
    }

    public function test_stale_copies_are_not_displayed_as_current_passwords(): void
    {
        $user = MenuAccessData::user('Clave antigua', ['Preparador de mezclas']);
        $user->forceFill(['credential_password'=>'clave-obsoleta'])->save();
        $this->get(route('admin.roles.index'))->assertOk()->assertSee('Configurada (no recuperable)')->assertDontSee('clave-obsoleta');
    }
}
