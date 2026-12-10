<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\RequestQuotationCaptureData;
use Tests\TestCase;

class MobileHospitalMixtureAccessTest extends TestCase
{
    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        RequestQuotationCaptureData::seed();
        Schema::table('hospitals', function (Blueprint $table) {
            $table->unsignedBigInteger('antibiotic_medicine_list_id')->nullable();
            $table->boolean('service_lines_configured')->default(false);
            $table->boolean('service_oncology')->default(false);
            $table->boolean('service_antibiotics')->default(false);
            $table->boolean('service_nutrition')->default(false);
        });
        DB::table('medicine_lists')->insert(['id' => 2, 'name' => 'Lista antibióticos', 'catalog_category' => 'antibioticos']);
        DB::table('medicines_catalog')->insert(['id' => 2, 'denominacion' => 'Antibiótico de prueba', 'state' => 1, 'catalog_category' => 'antibioticos']);
        DB::table('medicine_presentations')->insert(['id' => 3, 'catalog_id' => 2, 'presentacion' => 'Frasco', 'is_available' => 1]);
        DB::table('medicine_list_presentation')->insert(['medicine_list_id' => 2, 'medicine_presentation_id' => 3, 'precio' => 1, 'is_active' => true]);
        Hospital::findOrFail(1)->update(['antibiotic_medicine_list_id' => 2]);
        $this->client = User::findOrFail(2);
        $this->client->forceFill(['hospital_id' => 1, 'is_active' => true])->save();
        $this->client->syncRoles(Role::findOrCreate('Cliente', 'web'));
        foreach (['oncologicos', 'nutricionales'] as $kind) {
            foreach (['create', 'store'] as $action) {
                $this->client->givePermissionTo(Permission::findOrCreate($kind.'_solicitudes_'.$action, 'web'));
            }
        }
        $this->actingAs($this->client);
    }

    public function test_options_use_current_hospital_grants_and_catalogs_without_mutating_orders(): void
    {
        $before = [DB::table('solicitud_oncos')->count(), DB::table('solicituds')->count()];
        $this->getJson('/api/mobile/hospital/mixture-request/options')->assertOk()
            ->assertJsonPath('hospital.id', 1)->assertJsonCount(3, 'categories')
            ->assertJsonPath('categories.0.category', 'oncologicos')
            ->assertJsonPath('categories.1.category', 'antibioticos')
            ->assertJsonPath('categories.2.category', 'nutricionales');
        $this->client->revokePermissionTo('oncologicos_solicitudes_store');
        $this->getJson('/api/mobile/hospital/mixture-request/options')->assertOk()->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.category', 'nutricionales');
        Hospital::findOrFail(1)->update(['nutri_medicine_list_id' => null]);
        $this->getJson('/api/mobile/hospital/mixture-request/options')->assertOk()->assertJsonCount(0, 'categories')
            ->assertJsonStructure(['message']);
        $this->assertSame($before, [DB::table('solicitud_oncos')->count(), DB::table('solicituds')->count()]);
    }

    public function test_each_category_opens_its_existing_form_as_the_same_hospital_once(): void
    {
        foreach (['oncologicos', 'antibioticos', 'nutricionales'] as $category) {
            $this->actingAs($this->client);
            $response = $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => $category])->assertOk();
            $url = $response->json('url');
            $token = basename(parse_url($url, PHP_URL_PATH));
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);
            $key = 'mobile:mixture-request-access:'.hash('sha256', $token);
            $this->assertSame($this->client->id, Cache::get($key)['user_id']);
            $this->assertFalse(Cache::has('mobile:mixture-request-access:'.$token));
            $this->flushSession();
            Auth::forgetGuards();
            $opened = $this->get($url)->assertStatus(303);
            $this->assertAuthenticatedAs($this->client, 'web');
            $expected = $category === 'nutricionales' ? '/admin/nutricionales/solicitudes/create' : '/admin/oncologicos/solicitudes/create';
            $expected .= '?request_popup=1';
            if ($category === 'antibioticos') $expected .= '&tipo_solicitud=antibioticos';
            $this->assertSame($expected, $opened->headers->get('Location'));
            $this->assertSame('no-referrer', $opened->headers->get('Referrer-Policy'));
            $this->assertFalse(Cache::has($key));
            $this->get($url)->assertForbidden();
        }
    }

    public function test_handoff_rechecks_revoked_permissions_hospital_scope_and_access(): void
    {
        $issue = fn () => $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos'])
            ->assertOk()->json('url');
        $url = $issue();
        $this->client->revokePermissionTo('oncologicos_solicitudes_store');
        $this->flushSession();
        Auth::forgetGuards();
        $this->get($url)->assertForbidden();
        $this->assertGuest('web');
        $this->client->givePermissionTo('oncologicos_solicitudes_store');
        $this->actingAs($this->client);
        $url = $issue();
        $this->client->forceFill(['hospital_id' => 2])->save();
        $this->flushSession();
        Auth::forgetGuards();
        $this->get($url)->assertForbidden();
        $this->assertGuest('web');
        $this->client->forceFill(['hospital_id' => 1])->save();
        $this->actingAs($this->client);
        $url = $issue();
        Hospital::findOrFail(1)->update(['access_is_active' => false]);
        $this->flushSession();
        Auth::forgetGuards();
        $this->get($url)->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_signature_expiry_and_payload_cannot_bypass_the_handoff(): void
    {
        $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => 'other'])->assertUnprocessable();
        $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos', 'hospital_id' => 2])->assertUnprocessable();
        $url = $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos'])->assertOk()->json('url');
        $this->flushSession();
        Auth::forgetGuards();
        $this->get($url.'&category=nutricionales')->assertForbidden();
        $this->assertGuest('web');
        $this->travel(121)->seconds();
        $this->get($url)->assertForbidden();
        $this->assertGuest('web');
        $this->travelBack();
    }

    public function test_only_secure_or_local_origins_can_issue_access_and_service_flags_are_respected(): void
    {
        $this->postJson('http://public.example/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos'])->assertStatus(503);
        $this->postJson('https://public.example/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos'])
            ->assertOk()->assertJsonPath('url', fn ($url) => str_starts_with($url, 'https://public.example/mobile/hospital/mixture-request/'));
        Hospital::findOrFail(1)->update(['service_lines_configured' => true, 'service_nutrition' => true]);
        $this->getJson('/api/mobile/hospital/mixture-request/options')->assertOk()->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.category', 'nutricionales');
        $this->postJson('/api/mobile/hospital/mixture-request/access', ['category' => 'oncologicos'])->assertForbidden();
        $this->client->forceFill(['is_active' => false])->save();
        $this->getJson('/api/mobile/hospital/mixture-request/options')->assertForbidden();
    }
}
