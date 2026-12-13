<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgentCenter;
use App\Livewire\Admin\AgentPurchaseFollowUp;
use App\Models\AiAgent;
use App\Models\Oncologicos\LaboratoryPurchaseOrder;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\AgentPurchaseData;
use Tests\TestCase;

class AgentPurchaseFollowUpTest extends TestCase
{
    public function test_purchases_are_available_without_running_the_agent_and_include_every_buyer_and_line(): void
    {
        $agent = AgentPurchaseData::seed();
        Livewire::test(AgentCenter::class)->call('selectAgent', (string) $agent->id)->assertSee('Compras registradas');
        $before = LaboratoryPurchaseOrder::orderBy('id')->get()->toArray();
        Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])
            ->assertDontSee('Proveedor Alfa')->call('openPurchases')->assertSet('showPurchases', true)
            ->assertSee('Insumo de prueba A · Caja de 20 piezas')->assertSee('Insumo de prueba B')
            ->assertSee('$125.50')->assertSee('$376.50')->assertSee('1.25')->assertSee('$12.50')->assertDontSee('$999.00')
            ->assertSee('11/12/2026')->assertSee('María Compras')->assertSee('Carlos Almacén')
            ->assertSee('Proveedor Alfa')->assertSee('Proveedor Beta')->assertSee('Pendiente revision')
            ->assertSee('Descripción histórica de compra 3')->assertSee('Solicitante histórico')->assertSee('Cancelada')
            ->assertSee('Compra sin desglose de partidas registrado.')->assertSee('Sin registrar')->assertDontSee('$0.00')
            ->call('closePurchases')->assertSet('showPurchases', false)->assertDontSee('Proveedor Alfa');
        $this->assertSame($before, LaboratoryPurchaseOrder::orderBy('id')->get()->toArray());
        $this->assertSame(0, $agent->runs()->count());
    }

    public function test_all_orders_are_accessible_through_pagination_and_reopening_starts_at_the_first_page(): void
    {
        $agent = AgentPurchaseData::seed(27);
        Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->call('openPurchases')
            ->assertSee('OC-PRUEBA-027')->assertDontSee('OC-PRUEBA-003')
            ->assertViewHas('orders', fn ($orders) => $orders->total() === 27 && $orders->count() === 25)
            ->call('nextPage', 'purchasesPage')->assertSee('OC-PRUEBA-003')->assertSee('OC-PRUEBA-004')->assertDontSee('OC-PRUEBA-027')
            ->call('closePurchases')->call('openPurchases')->assertSee('OC-PRUEBA-027')->assertDontSee('OC-PRUEBA-003');
    }

    public function test_empty_orders_zero_prices_and_missing_line_totals_are_displayed_without_fabricating_amounts(): void
    {
        $agent = AgentPurchaseData::seed(0);
        $component = Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->call('openPurchases')->assertSee('No hay compras registradas.');
        LaboratoryPurchaseOrder::create([
            'laboratory_id' => 1, 'folio' => 'OC-ZERO', 'requested_at' => '2026-12-01', 'supplier' => 'Proveedor', 'details' => 'Compra',
            'items' => [['description' => '<script>test</script>', 'quantity' => 2, 'unit_price' => 0], ['description' => 'Partida', 'quantity' => 2.5, 'unit_price' => 30]],
        ]);
        $component->call('openPurchases')->assertSee('$0.00')->assertSee('$75.00')->assertSee('Sin usuario registrado')
            ->assertSee('<script>test</script>')->assertDontSee('<script>test</script>', false);
    }

    public function test_only_super_admins_can_read_purchases_including_after_permissions_change(): void
    {
        $agent = AgentPurchaseData::seed();
        $component = Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->call('openPurchases');
        $this->actingAs(User::forceCreate(['name' => 'Sin acceso']));
        $component->call('nextPage', 'purchasesPage')->assertForbidden();
        Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->assertForbidden();
    }

    public function test_other_agents_do_not_expose_purchase_follow_up(): void
    {
        AgentPurchaseData::seed(0);
        $agent = AiAgent::create(['name' => 'Otro agente']);
        Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->assertNotFound();
        Livewire::test(AgentCenter::class)->call('selectAgent', (string) $agent->id)->assertDontSee('Compras registradas');
    }

    public function test_client_cannot_replace_the_agent_identifier(): void
    {
        $agent = AgentPurchaseData::seed(0);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(AgentPurchaseFollowUp::class, ['agentId' => $agent->id])->set('agentId', 999);
    }
}
