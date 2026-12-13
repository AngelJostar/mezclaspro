<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MenuAccess;
use App\Support\AdminMenuAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\MenuAccessData;
use Tests\TestCase;

class MenuAccessProfilesTest extends TestCase
{
    private User $manager;
    private MenuAccess $access;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:', 'session.driver'=>'array','cache.default'=>'array']);
        DB::purge('sqlite');
        $this->manager = MenuAccessData::seed();
        $this->access = app(MenuAccess::class);
        $this->actingAs($this->manager);
    }
    private function configure(string $name='Verificador', string $key='menu.instituciones.hospitals'): Role
    {
        $role=Role::findByName($name);
        $this->access->save('role',$role->id,[$key=>MenuAccess::READ],0,$this->manager);
        return $role;
    }
    private function stub(string $name): void
    {
        $route=Route::getRoutes()->getByName($name);$action=$route->getAction();unset($action['controller']);$action['uses']=fn()=>response('OK');$route->setAction($action);
    }
    public function test_role_defaults_individual_precedence_isolation_and_reset_are_audited(): void
    {
        $role=$this->configure();$a=MenuAccessData::user('Ana',['Verificador']);$b=MenuAccessData::user('Bea',['Verificador']);
        $this->assertTrue($this->access->allows($a,'menu.instituciones.hospitals'));
        $this->assertFalse($this->access->allows($a,'menu.instituciones.hospitals','edit'));
        $this->access->save('user',$a->id,['menu.instituciones.hospitals'=>['visible'=>true,'read'=>false,'edit'=>true]],0,$this->manager);
        $this->assertTrue($this->access->allows($a,'menu.instituciones.hospitals','edit'));
        $this->assertTrue($this->access->allows($a,'menu.instituciones.hospitals','read'));
        $this->assertFalse($this->access->allows($b,'menu.instituciones.hospitals','edit'));
        $this->access->save('user',$a->id,['menu.instituciones.hospitals'=>['visible'=>false,'read'=>true,'edit'=>true]],1,$this->manager);
        $this->assertFalse($this->access->allows($a,'menu.instituciones.hospitals'));
        $this->access->save('user',$a->id,[],2,$this->manager,'reset');
        $this->assertTrue($this->access->allows($a,'menu.instituciones.hospitals'));
        $this->assertFalse($this->access->allows($a,'menu.instituciones.hospitals','edit'));
        $this->assertDatabaseHas('menu_access_audits',['subject_type'=>'user','subject_id'=>$a->id,'actor_id'=>$this->manager->id,'action'=>'reset']);
        $this->assertEquals(MenuAccess::READ,$this->access->roleAccess($role)['menu.instituciones.hospitals']);
    }
    public function test_multiple_positions_union_and_hidden_override_wins(): void
    {
        $this->configure();$this->configure('Preparador de mezclas','menu.distribucion.routes');
        $user=MenuAccessData::user('Uno',['Verificador','Preparador de mezclas']);
        $this->assertTrue($this->access->allows($user,'menu.distribucion.routes'));
        $this->assertTrue($this->access->allows($user,'menu.instituciones.hospitals'));
        $this->access->save('user',$user->id,['menu.distribucion.routes'=>MenuAccess::NONE],0,$this->manager);
        $this->assertFalse($this->access->allows($user,'menu.distribucion.routes'));
    }
    public function test_real_routes_allow_read_but_reject_writes_and_hidden_siblings(): void
    {
        $this->configure();$user=MenuAccessData::user('Lector',['Verificador','Capacitacion']);
        foreach(['admin.hospitals.index','admin.hospitals.update','admin.distribution.routes.index'] as $route)$this->stub($route);
        $this->actingAs($user)->get(route('admin.hospitals.index'))->assertOk();
        $this->putJson(route('admin.hospitals.update',1),[])->assertForbidden();
        $this->get(route('admin.distribution.routes.index'))->assertForbidden();
        $this->access->save('user',$user->id,['menu.instituciones.hospitals'=>['visible'=>true,'read'=>true,'edit'=>true]],0,$this->manager);
        $this->putJson(route('admin.hospitals.update',1),[])->assertOk();
        $this->access->save('user',$user->id,['menu.instituciones.hospitals'=>MenuAccess::NONE],1,$this->manager);
        $this->get(route('admin.hospitals.index'))->assertForbidden();
        $this->assertFalse(AdminMenuAccess::allows($user,'menu.instituciones'));
    }
    public function test_permissions_api_rejects_invalid_keys_stale_versions_and_non_managers(): void
    {
        $role=$this->configure();$url=route('admin.permissions.positions.save');
        $payload=['roles'=>[['id'=>$role->id,'version'=>0,'access'=>[]]]];
        $this->putJson($url,$payload)->assertStatus(409);
        $payload['roles'][0]['version']=1;$payload['roles'][0]['access']=['inventado'=>MenuAccess::READ];
        $this->putJson($url,$payload)->assertUnprocessable();
        $user=MenuAccessData::user('Lector',['Verificador']);$this->actingAs($user)->putJson($url,$payload)->assertForbidden();
        $this->assertEquals(1,DB::table('menu_access_profiles')->where('subject_type','role')->value('version'));
    }
    public function test_role_save_is_read_only_and_batch_is_atomic(): void
    {
        $role=Role::findByName('Verificador');
        $this->putJson(route('admin.permissions.positions.save'),['roles'=>[['id'=>$role->id,'version'=>0,'access'=>['menu.instituciones.hospitals'=>['visible'=>true,'read'=>false,'edit'=>true]]]]])->assertOk();
        $this->assertEquals(MenuAccess::READ,$this->access->roleAccess($role)['menu.instituciones.hospitals']);
        $other=Role::findByName('Preparador de mezclas');
        $this->putJson(route('admin.permissions.positions.save'),['roles'=>[['id'=>$other->id,'version'=>0,'access'=>[]],['id'=>$role->id,'version'=>0,'access'=>[]]]])->assertStatus(409);
        $this->assertNull($this->access->profile('role',$other->id));
    }
    public function test_user_save_rejects_changed_inheritance_and_protects_superadmin(): void
    {
        $role=$this->configure();$user=MenuAccessData::user('Uno',['Verificador']);
        $preview=$this->getJson(route('admin.permissions.user',$user))->assertOk()->json();
        $this->access->save('role',$role->id,[],1,$this->manager);
        $this->putJson(route('admin.permissions.user.save',$user),['access'=>[],'version'=>0,'revision'=>$preview['revision']])->assertStatus(409);
        $this->getJson(route('admin.permissions.user',$this->manager))->assertForbidden();
        $this->assertNull($this->access->profile('user',$user->id));
    }
    public function test_new_user_requires_review_and_inherits_positions_with_personal_exceptions(): void
    {
        $this->configure();
        $payload=['first_name'=>'Nueva','paternal_surname'=>'Persona','personal_email'=>'nueva@example.test','laboratory_id'=>1,'department'=>'Calidad','hire_date'=>'2026-01-01','employment_status'=>'hired','positions'=>['Verificador'],'username'=>'nueva.persona','password'=>'test-password'];
        $this->postJson(route('admin.capacitaciones.personal.store'),$payload)->assertUnprocessable()->assertJsonValidationErrors('access_reviewed');
        $preview=$this->getJson(route('admin.capacitaciones.personal.access-preview',['positions'=>['Verificador']]))->assertOk()->json();
        $payload+=['access_overrides'=>json_encode(['menu.instituciones.hospitals'=>['visible'=>true,'read'=>true,'edit'=>true]]),'access_revision'=>$preview['revision'],'access_reviewed'=>'1'];
        $this->post(route('admin.capacitaciones.personal.store'),$payload)->assertRedirect()->assertSessionHasNoErrors();
        $user=User::where('username','nueva.persona')->firstOrFail();
        $this->assertTrue($user->hasRole('Verificador'));
        $this->assertTrue($this->access->allows($user,'menu.instituciones.hospitals','edit'));
        $this->assertDatabaseHas('menu_access_audits',['subject_id'=>$user->id,'subject_type'=>'user','action'=>'create','actor_id'=>$this->manager->id]);
    }

    public function test_livewire_signed_page_blocks_mutation_and_property_side_effects_for_readers(): void
    {
        $this->configure();$user=MenuAccessData::user('Lector',['Verificador']);
        \Livewire\Livewire::component('menu-access-probe', MenuAccessProbe::class);
        $route=Route::getRoutes()->getByName('admin.hospitals.index');$action=$route->getAction();unset($action['controller']);
        $action['uses']=fn()=>response(\Illuminate\Support\Facades\Blade::render('@livewire("menu-access-probe")'));$route->setAction($action);
        $html=$this->actingAs($user)->get(route('admin.hospitals.index'))->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/',$html,$matches);$snapshot=html_entity_decode($matches[1],ENT_QUOTES);
        $payload=['components'=>[['snapshot'=>$snapshot,'updates'=>[],'calls'=>[['method'=>'save','params'=>[]]]]]];
        MenuAccessProbe::$writes=0;
        $this->postJson(\Livewire\Livewire::getUpdateUri(),$payload)->assertForbidden();
        $payload['components'][0]['calls']=[];$payload['components'][0]['updates']=['name'=>'No autorizado'];
        $this->postJson(\Livewire\Livewire::getUpdateUri(),$payload)->assertForbidden();
        $this->assertSame(0,MenuAccessProbe::$writes);
        $payload['components'][0]['updates']=['search'=>'consulta'];
        $this->postJson(\Livewire\Livewire::getUpdateUri(),$payload)->assertOk();
        $this->access->save('user',$user->id,['menu.instituciones.hospitals'=>['visible'=>true,'read'=>true,'edit'=>true]],0,$this->manager);
        $payload['components'][0]['updates']=[];$payload['components'][0]['calls']=[['method'=>'save','params'=>[]]];
        $this->postJson(\Livewire\Livewire::getUpdateUri(),$payload)->assertOk();$this->assertSame(1,MenuAccessProbe::$writes);
    }

    public function test_configured_role_sidebar_exposes_only_visible_submenus(): void
    {
        $this->configure('Verificador','menu.distribucion.routes');$user=MenuAccessData::user('Lector',['Verificador','Capacitacion']);$this->actingAs($user);
        $html=view('layouts.includes.admin.aside',['pendingSolicitudesCount'=>0,'myPurchaseOrdersCount'=>0])->render();
        $this->assertStringContainsString('href="'.route('admin.distribution.routes.index'),$html);
        $this->assertStringNotContainsString('href="'.route('admin.distribution.deliveries.index'),$html);
        $this->assertStringNotContainsString('href="'.route('admin.hospitals.index'),$html);
    }

    public function test_legacy_role_editor_cannot_bypass_the_permissions_matrix(): void
    {
        $role=$this->configure();
        $this->get(route('admin.roles.edit',$role))->assertRedirect(route('admin.permissions.index',['role'=>$role->id]));
        $user=MenuAccessData::user('Editor',['Verificador']);
        $this->access->save('user',$user->id,['menu.users.roles'=>['visible'=>true,'read'=>true,'edit'=>true]],0,$this->manager);
        $this->actingAs($user)->putJson(route('admin.roles.update',$role),['name'=>'Super Admin','permissions'=>[]])->assertForbidden();
        $this->assertEquals('Verificador',$role->fresh()->name);
    }
}

class MenuAccessProbe extends \Livewire\Component
{
    public static int $writes=0;
    public string $name='';
    public string $search='';
    public function save(): void { self::$writes++; }
    public function updatedName(): void { self::$writes++; }
    public function render() { return '<div>Prueba de accesos</div>'; }
}
