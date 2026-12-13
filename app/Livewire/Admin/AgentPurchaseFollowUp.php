<?php

namespace App\Livewire\Admin;

use App\Models\AiAgent;
use App\Models\Oncologicos\LaboratoryPurchaseOrder;
use App\Services\Agents\AgentConfiguration;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AgentPurchaseFollowUp extends Component
{
    use WithPagination;

    #[Locked] public int $agentId;
    #[Locked] public bool $showPurchases = false;

    public static function supports(AiAgent $agent): bool
    {
        return $agent->name === AgentConfiguration::rules()['purchases']['name']
            || in_array('purchases', $agent->configuration['rules'] ?? [], true);
    }

    private function authorizeAccess(): void
    {
        abort_unless(Auth::user()?->hasRole('Super Admin'), 403);
        abort_unless(self::supports(AiAgent::findOrFail($this->agentId)), 404);
    }

    public function mount(int $agentId): void
    {
        $this->agentId = $agentId;
        $this->authorizeAccess();
    }

    public function openPurchases(): void
    {
        $this->authorizeAccess();
        $this->resetPage('purchasesPage');
        $this->showPurchases = true;
    }

    public function closePurchases(): void
    {
        $this->authorizeAccess();
        $this->showPurchases = false;
        $this->dispatch('agent-purchases-closed');
    }

    public function render()
    {
        $this->authorizeAccess();
        $orders = $this->showPurchases
            ? LaboratoryPurchaseOrder::query()->with('creator:id,name')
                ->orderByDesc('requested_at')->orderByDesc('id')
                ->paginate(25, ['id', 'folio', 'supplier', 'requested_at', 'items', 'details', 'created_by', 'prepared_by', 'status'], 'purchasesPage')
            : null;

        return view('livewire.admin.agent-purchase-follow-up', ['orders' => $orders]);
    }
}
