<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgentCenter;
use App\Models\AiAgent;
use App\Models\User;
use App\Services\Agents\AgentOrder;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\AgentCenter as AgentFixture;
use Tests\TestCase;

class AgentCenterTest extends TestCase
{
    public function test_agent_order_is_persisted_per_super_administrator_and_rejects_incomplete_lists(): void
    {
        $first = AiAgent::create(['name'=>'Primero']); $second = AiAgent::create(['name'=>'Segundo']);
        Livewire::test(AgentCenter::class)->call('reorderAgents',[$second->id,$first->id])->assertHasNoErrors();
        $this->assertSame([$second->id,$first->id],\App\Services\Agents\AgentOrder::agents(auth()->user())->pluck('id')->all());
        Livewire::test(AgentCenter::class)->call('reorderAgents',[$first->id])->assertHasErrors('agentOrder');
        $other = User::forceCreate(['name'=>'Otro superadministrador']); $other->assignRole('Super Admin');
        $this->assertSame([$first->id,$second->id],\App\Services\Agents\AgentOrder::agents($other)->pluck('id')->all());
        $component = Livewire::test(AgentCenter::class); $this->actingAs(User::forceCreate(['name'=>'Sin permiso']));
        $component->call('reorderAgents',[$first->id,$second->id])->assertForbidden();
    }
    protected function setUp(): void
    {
        parent::setUp();
        AgentFixture::seed();
    }

    public function test_favorites_persist_per_user_without_changing_agent_or_selection(): void
    {
        $first = AiAgent::create(['name' => 'Primero']);
        $favorite = AiAgent::create(['name' => 'Segundo', 'instructions' => 'Consultar solamente']);
        $original = $favorite->fresh()->getAttributes();
        $component = Livewire::test(AgentCenter::class)->call('selectAgent', (string) $first->id)
            ->call('setAgentFavorite', $favorite->id, true)->assertHasNoErrors()
            ->call('setAgentFavorite', $favorite->id, true)
            ->assertSet('selection', (string) $first->id);

        $this->assertSame(1, DB::table('ai_agent_user_favorites')->count());
        $this->assertSame([$favorite->id, $first->id], AgentOrder::agents(auth()->user())->pluck('id')->all());
        $this->assertSame($original, $favorite->fresh()->getAttributes());
        Livewire::test(AgentCenter::class)->assertSeeInOrder([$favorite->name, $first->name]);
        $other = User::forceCreate(['name' => 'Otro superadministrador']);
        $other->assignRole('Super Admin');
        $this->assertSame([$first->id, $favorite->id], AgentOrder::agents($other)->pluck('id')->all());
        $this->assertFalse(AgentOrder::agents($other)->last()->is_favorite);

        $component->call('setAgentFavorite', $favorite->id, false)
            ->call('setAgentFavorite', $favorite->id, false)->assertSet('selection', (string) $first->id);
        $this->assertSame(0, DB::table('ai_agent_user_favorites')->count());
        $this->assertSame([$first->id, $favorite->id], AgentOrder::agents(auth()->user())->pluck('id')->all());
    }

    public function test_favorites_stay_first_and_keep_the_users_manual_order(): void
    {
        $agents = collect(['Uno', 'Dos', 'Tres', 'Cuatro'])->map(fn ($name) => AiAgent::create(['name' => $name]));
        [$one, $two, $three, $four] = $agents->all();
        $component = Livewire::test(AgentCenter::class)
            ->call('reorderAgents', [$four->id, $three->id, $two->id, $one->id])
            ->call('setAgentFavorite', $one->id, true)->call('setAgentFavorite', $three->id, true);
        $this->assertSame([$three->id, $one->id, $four->id, $two->id], AgentOrder::agents(auth()->user())->pluck('id')->all());
        $component->call('reorderAgents', [$four->id, $one->id, $three->id, $two->id]);
        $this->assertSame([$one->id, $three->id, $four->id, $two->id], AgentOrder::agents(auth()->user())->pluck('id')->all());
        $component->call('setAgentFavorite', $one->id, false);
        $this->assertSame([$three->id, $four->id, $one->id, $two->id], AgentOrder::agents(auth()->user())->pluck('id')->all());
    }

    public function test_favorites_require_super_admin_on_every_request(): void
    {
        $agent = AiAgent::create(['name' => 'Auditoria']);
        $component = Livewire::test(AgentCenter::class);
        $this->actingAs(User::forceCreate(['name' => 'Sin permiso']));
        $component->call('setAgentFavorite', $agent->id, true)->assertForbidden();
        $this->assertSame(0, DB::table('ai_agent_user_favorites')->count());
    }

    public function test_favoriting_a_missing_agent_is_not_found(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(AgentCenter::class)->call('setAgentFavorite', 999, true);
    }

    public function test_create_persists_an_agent_and_selects_its_information(): void
    {
        $component = Livewire::test(AgentCenter::class)->assertSet('selection', '')
            ->assertDontSee('No hay agentes registrados.')->call('selectAgent', 'all')->assertSee('No hay agentes registrados.')
            ->call('openCreate')->set('agentName', '  Revision de prueba  ')
            ->set('agentDescription', 'Descripcion')->set('agentInstructions', "Paso uno\nPaso dos")
            ->call('saveAgent')->assertHasNoErrors()->assertSet('showAgentForm', false)
            ->assertSee('Agente creado.')->assertSee('Revision de prueba');
        $agent = AiAgent::firstOrFail();
        $this->assertSame('Revision de prueba', $agent->name);
        $this->assertSame("Paso uno\nPaso dos", $agent->instructions);
        $this->assertSame(auth()->id(), (int) $agent->created_by);
        $this->assertFalse($agent->is_active);
        $component->assertSet('selection', (string) $agent->id);
        Livewire::test(AgentCenter::class)->assertSet('selection', '')->assertSee($agent->name)
            ->assertDontSee($agent->instructions)->call('selectAgent', (string) $agent->id)->assertSee($agent->instructions);
    }

    public function test_selection_and_all_toggle_information_without_removing_carousel_buttons(): void
    {
        $first = AiAgent::create(['name' => 'Primero', 'description' => 'Detalle uno']);
        $second = AiAgent::create(['name' => 'Segundo', 'description' => 'Detalle dos']);
        Livewire::test(AgentCenter::class)->assertSet('selection', '')
            ->assertDontSee('Detalle uno')->assertDontSee('Detalle dos')
            ->call('selectAgent', 'all')->assertSee('Detalle uno')->assertSee('Detalle dos')
            ->call('selectAgent', (string) $first->id)->assertSee('Detalle uno')->assertDontSee('Detalle dos')
            ->assertSee('Segundo')->call('selectAgent', (string) $first->id)->assertSet('selection', '')
            ->assertDontSee('Detalle uno')->assertSee('Primero')
            ->call('selectAgent', (string) $second->id)->assertSee('Detalle dos')
            ->call('selectAgent', 'all')->assertSee('Detalle uno')->assertSee('Detalle dos')
            ->call('selectAgent', 'all')->assertSet('selection', '')->assertDontSee('Detalle dos');
        $this->assertSame(2, AiAgent::count());
    }

    public function test_create_cancel_and_edit_keep_existing_agents_intact_until_save(): void
    {
        $agent = AiAgent::create(['name' => 'Original', 'description' => 'Descripcion original']);
        $component = Livewire::test(AgentCenter::class)->call('openCreate')->set('agentName', 'Sin guardar')
            ->call('closeAgentForm')->assertSet('showAgentForm', false)
            ->call('openCreate')->assertSet('agentName', '')->call('closeAgentForm')
            ->call('editAgent', $agent->id)->assertSet('agentName', 'Original')
            ->set('agentName', 'Cambio cancelado')->call('closeAgentForm');
        $this->assertSame(1, AiAgent::count());
        $this->assertSame('Original', $agent->fresh()->name);
        $component->call('editAgent', $agent->id)->set('agentName', 'Actualizado')
            ->call('saveAgent')->assertHasNoErrors()->assertSee('Agente actualizado.');
        $this->assertSame('Actualizado', $agent->fresh()->name);
        $this->assertSame(1, AiAgent::count());
    }

    public function test_validation_rejects_blank_duplicate_and_oversized_values(): void
    {
        AiAgent::create(['name' => 'Existente']);
        $component = Livewire::test(AgentCenter::class)->call('openCreate')->set('agentName', '   ')
            ->call('saveAgent')->assertHasErrors(['agentName' => 'required'])->assertSet('showAgentForm', true)
            ->set('agentName', 'Existente')->call('saveAgent')->assertHasErrors(['agentName' => 'unique'])
            ->set('agentName', str_repeat('a', 121))->set('agentDescription', str_repeat('a', 1001))
            ->set('agentInstructions', str_repeat('a', 20001))->call('saveAgent')
            ->assertHasErrors(['agentName' => 'max', 'agentDescription' => 'max', 'agentInstructions' => 'max']);
        $this->assertSame(1, AiAgent::count());
    }

    public function test_agent_content_is_escaped_instead_of_executed(): void
    {
        AiAgent::create(['name' => '<script>alert(1)</script>', 'instructions' => '<img src=x onerror=alert(1)>']);
        Livewire::test(AgentCenter::class)->call('selectAgent', 'all')->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_only_super_administrators_can_access_or_write_the_center(): void
    {
        $other = User::forceCreate(['name' => 'Sin permiso']);
        $component = Livewire::test(AgentCenter::class)->call('openCreate')->set('agentName', 'No autorizado');
        $this->actingAs($other);
        $component->call('saveAgent')->assertForbidden();
        Livewire::test(AgentCenter::class)->assertForbidden();
        $this->assertSame(0, AiAgent::count());
    }

    public function test_editing_id_cannot_be_replaced_by_client_input(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(AgentCenter::class)->call('openCreate')->set('editingAgentId', 99);
    }

    public function test_invalid_selection_does_not_expose_another_record(): void
    {
        Livewire::test(AgentCenter::class)->call('selectAgent', 'unknown')->assertNotFound();
    }

    public function test_activation_persists_independently_and_repeated_requests_are_idempotent(): void
    {
        $agent = AiAgent::create(['name' => 'Auditoria', 'instructions' => 'Solo consultar']);
        $other = AiAgent::create(['name' => 'Inventario']);
        $component = Livewire::test(AgentCenter::class)->call('selectAgent', (string) $agent->id)
            ->assertSeeHtml('aria-checked="false"')
            ->call('setAgentActive', $agent->id, true)->assertSet('status', '')
            ->assertDontSee('Agente activo')->assertDontSee('Agente inactivo')
            ->assertSet('selection', (string) $agent->id)->assertSeeHtml('aria-checked="true"');
        $this->assertTrue($agent->fresh()->is_active);
        $this->assertFalse($other->fresh()->is_active);
        $this->assertSame('Solo consultar', $agent->fresh()->instructions);
        $component->call('setAgentActive', $agent->id, true);
        $this->assertTrue($agent->fresh()->is_active);

        Livewire::test(AgentCenter::class)->assertSet('selection', '')
            ->call('selectAgent', 'all')->assertSeeHtml('aria-checked="true"')->assertSeeHtml('aria-checked="false"')
            ->call('setAgentActive', $agent->id, false)->assertSet('selection', 'all')
            ->assertSet('status', '')->assertSeeHtml('aria-checked="false"')
            ->assertDontSee('Agente activo')->assertDontSee('Agente inactivo');
        $this->assertFalse($agent->fresh()->is_active);
        $this->assertSame(2, AiAgent::count());
    }

    public function test_editing_does_not_reset_activation(): void
    {
        $agent = AiAgent::create(['name' => 'Auditoria', 'is_active' => true]);
        Livewire::test(AgentCenter::class)->call('editAgent', $agent->id)
            ->set('agentDescription', 'Nueva descripcion')->call('saveAgent')->assertHasNoErrors();
        $this->assertTrue($agent->fresh()->is_active);
        $this->assertSame('Nueva descripcion', $agent->fresh()->description);
    }

    public function test_activation_requires_super_admin_on_every_request(): void
    {
        $agent = AiAgent::create(['name' => 'Auditoria']);
        $component = Livewire::test(AgentCenter::class);
        $this->actingAs(User::forceCreate(['name' => 'Sin permiso']));
        $component->call('setAgentActive', $agent->id, true)->assertForbidden();
        $this->assertFalse($agent->fresh()->is_active);
    }

    public function test_activation_of_a_missing_agent_is_not_found(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(AgentCenter::class)->call('setAgentActive', 999, true);
    }

    public function test_migration_preserves_existing_profiles_and_initializes_them_inactive(): void
    {
        $migration = require database_path('migrations/2026_09_11_000001_add_is_active_to_ai_agents_table.php');
        $migration->down();
        $id = \Illuminate\Support\Facades\DB::table('ai_agents')->insertGetId([
            'name' => 'Perfil existente', 'description' => 'Descripcion existente', 'instructions' => 'Sin motor',
        ]);
        $migration->up();
        $agent = AiAgent::findOrFail($id);
        $this->assertFalse($agent->is_active);
        $this->assertSame('Descripcion existente', $agent->description);
        $this->assertSame('Sin motor', $agent->instructions);
    }
}
