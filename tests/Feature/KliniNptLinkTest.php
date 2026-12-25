<?php

namespace Tests\Feature;

use App\Models\KliniNptLink;
use App\Models\Hospital;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Fixtures\KliniNptLinkHospital;
use Tests\TestCase;

class KliniNptLinkTest extends TestCase
{
    public function test_only_accepted_link_grants_npt_access_and_legacy_access_is_unchanged(): void
    {
        [$admin, $client] = KliniNptLinkHospital::seed();
        $token = $client->createToken('qa', ['npt-links:manage', 'catalogs:read', 'requests:prevalidate'])->plainTextToken;
        $legacy = $client->createToken('legacy', ['catalogs:read'])->plainTextToken;
        $id = (string) Str::uuid();
        $uri = '/api/internal/v1/klini-npt-links';
        Auth::guard('web')->logout();
        $this->withToken($legacy)->getJson($uri.'/matches?clues=QA001')->assertForbidden();
        $this->flushHeaders();
        Auth::forgetGuards();
        $this->withToken($token)->getJson($uri.'/matches?clues=QA001')->assertOk()->assertJsonPath('data.0.external_code', 'QA-EXT');
        $body = ['id' => $id, 'external_code' => 'QA-EXT', 'clues' => 'QA001', 'klini_unit_reference' => '1', 'klini_unit_name' => 'Klini QA'];
        $this->postJson($uri, $body)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson($uri, $body)->assertOk();
        $this->assertDatabaseCount('klini_npt_links', 1);
        $this->withHeader('X-Klini-Npt-Link', $id)->getJson('/api/internal/v1/medical-units/QA-EXT/catalogs/npt')->assertForbidden();
        $decision = route('admin.superadministrator.klini-npt-links.decide', $id);
        $this->flushHeaders()->actingAs($client)->post($decision, ['decision' => 'accepted'])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.superadministrator.klini-npt-links.index'))->assertOk()->assertSee('Aceptar vínculo');
        $this->post($decision, ['decision' => 'accepted'])->assertRedirect();
        $this->assertSame($admin->id, (int) KliniNptLink::findOrFail($id)->decided_by);
        $this->post($decision, ['decision' => 'rejected'])->assertConflict();
        $this->post($decision, ['decision' => 'accepted'])->assertRedirect();

        Auth::guard('web')->logout();
        Auth::forgetGuards();
        $this->withToken($token)->withHeader('X-Klini-Npt-Link', $id)
            ->getJson('/api/internal/v1/medical-units/QA-EXT/catalogs/npt')->assertOk()->assertJsonPath('data.medical_unit.external_code', 'QA-EXT');
        $this->getJson('/api/internal/v1/medical-units/QA-EXT/catalogs/oncology')->assertForbidden();

        $guard = app(\App\Services\Integrations\DrSam\KliniNptLinkAccess::class);
        $request = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['HTTP_X_KLINI_NPT_LINK' => $id]);
        $request->setUserResolver(fn () => $client->withAccessToken(\Laravel\Sanctum\PersonalAccessToken::findToken($token)));
        $guard->check($request, 'QA-EXT');
        $foreign = \Illuminate\Http\Request::create('/', 'GET', [], [], [], ['HTTP_X_KLINI_NPT_LINK' => $id]);
        $foreign->setUserResolver(fn () => $client->withAccessToken(\Laravel\Sanctum\PersonalAccessToken::findToken($token)));
        try {
            $guard->check($foreign, 'UNLINKED');
            $this->fail('El vínculo no debe permitir otro hospital.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $old = \Illuminate\Http\Request::create('/', 'GET');
        $old->setUserResolver(fn () => $client->withAccessToken(\Laravel\Sanctum\PersonalAccessToken::findToken($legacy)));
        $guard->check($old, 'UNLINKED');
        $this->assertSame('accepted', KliniNptLink::findOrFail($id)->status);
    }

    public function test_expired_invitation_is_not_accepted(): void
    {
        [$admin, $client] = KliniNptLinkHospital::seed();
        $link = KliniNptLink::create([
            'id' => (string) Str::uuid(), 'hospital_id' => $client->hospital_id, 'integration_user_id' => $client->id,
            'klini_unit_reference' => '1', 'klini_unit_name' => 'Klini QA',
            'clues' => 'QA001', 'status' => 'pending', 'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin)->post(route('admin.superadministrator.klini-npt-links.decide', $link), ['decision' => 'accepted'])
            ->assertConflict();
        $this->assertSame('expired', $link->fresh()->effectiveStatus());
        $this->assertNull($link->fresh()->decided_by);
    }

    public function test_admin_token_links_a_hospital_without_clues_or_catalog_without_granting_orders(): void
    {
        [, $client] = KliniNptLinkHospital::seed();
        $hospital = Hospital::create(['name' => 'Otro hospital', 'adress' => 'QA', 'is_active' => true, 'access_is_active' => true]);
        $catalogToken = $client->createToken('orders', ['npt-links:manage', 'catalogs:read'])->plainTextToken;
        $adminToken = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;
        $id = (string) Str::uuid();
        $url = '/api/internal/v1/klini-npt-links';
        $body = ['id' => $id, 'hospital_id' => $hospital->id, 'klini_unit_reference' => '77', 'klini_unit_name' => 'Hospital QA',
            'klini_actor_reference' => '19', 'enable_npt' => false];

        Auth::guard('web')->logout();
        $this->withToken($catalogToken)->postJson($url.'/activate', $body)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($adminToken)->postJson($url.'/activate', $body)->assertOk()
            ->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.npt_enabled', false);
        $this->postJson($url.'/activate', $body)->assertOk();
        $this->postJson($url.'/activate', array_replace($body, ['id' => (string) Str::uuid()]))->assertConflict();
        $this->getJson('/api/internal/v1/medical-units/QA-EXT/catalogs/npt')->assertForbidden();
        $this->assertDatabaseHas('klini_hospital_links', ['id' => $id, 'hospital_id' => $hospital->id, 'klini_actor_reference' => '19']);
        $this->assertDatabaseMissing('klini_npt_links', ['hospital_id' => $hospital->id]);
        $this->assertNull($hospital->fresh()->external_code);
        $this->assertNull($hospital->fresh()->clues);
    }

    public function test_admin_directory_filters_by_exact_clues_for_batch_linking(): void
    {
        [, $client] = KliniNptLinkHospital::seed();
        $match = Hospital::create(['name' => 'Hospital con CLUES', 'adress' => 'QA', 'is_active' => true, 'access_is_active' => true]);
        $other = Hospital::create(['name' => 'Otro con CLUES', 'adress' => 'QA', 'is_active' => true, 'access_is_active' => true]);
        $inactive = Hospital::create(['name' => 'Inactivo con CLUES', 'adress' => 'QA', 'is_active' => false, 'access_is_active' => true]);
        Hospital::whereKey($match->id)->update(['clues' => ' mcimb000123 ']);
        Hospital::whereKey($other->id)->update(['clues' => 'MCIMB000999']);
        Hospital::whereKey($inactive->id)->update(['clues' => 'MCIMB000555']);
        $adminToken = $client->createToken('admin', ['npt-links:activate'])->plainTextToken;
        $manageToken = $client->createToken('orders', ['npt-links:manage'])->plainTextToken;
        $url = '/api/internal/v1/klini-npt-links/hospitals?clues[]=MCIMB000123&clues[]=mcimb000555&clues[]=MCIMB000777';

        Auth::guard('web')->logout();
        $this->withToken($manageToken)->getJson($url)->assertForbidden();
        Auth::forgetGuards();
        $response = $this->withToken($adminToken)->getJson($url)->assertOk();
        $response->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $match->id)
            ->assertJsonPath('data.items.0.name', 'Hospital con CLUES')->assertJsonPath('data.more', false);
        $this->assertSame(' mcimb000123 ', $response->json('data.items.0.clues'));

        $this->getJson('/api/internal/v1/klini-npt-links/hospitals?clues[]=MCIMB000123&clues[]=MCIMB000999')
            ->assertOk()->assertJsonCount(2, 'data.items');
        $this->getJson('/api/internal/v1/klini-npt-links/hospitals?clues='.str_repeat('A', 5))->assertStatus(422);
    }
}
