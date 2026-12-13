<section class="agent-center" aria-labelledby="agent-center-title"
    x-data="{
        ...window.agentCarouselOrder($wire),
        previous: false, next: false,
        updateNavigation() {
            const track = this.$refs.agentTrack;
            this.previous = track.scrollLeft > 2;
            this.next = track.scrollLeft < track.scrollWidth - track.clientWidth - 2;
        },
        move(direction) {
            this.$refs.agentTrack.scrollBy({ left: direction * 240, behavior: 'smooth' });
        }
    }"
    x-init="$nextTick(() => updateNavigation())" @resize.window.debounce.100ms="updateNavigation()" @operational-agent-changed.window="$wire.$refresh()"
    @agent-saved.window="$nextTick(() => { updateNavigation(); $refs.agentTrack.querySelector('[aria-pressed=true][data-agent-select]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }); })">
    <div class="agent-center-heading">
        <h2 id="agent-center-title">Centro de agentes</h2>
        <span class="agent-count">{{ $agents->count() }}</span>
        <button type="button" class="agent-edit" wire:click="toggleProviderForm" title="Configurar OpenAI" aria-label="Configurar OpenAI">
            <span aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="settings"></i></span>
        </button>
        <div class="agent-state-legend" aria-label="Estados de los agentes">
            <span><i class="agent-state-dot" data-active="true" aria-hidden="true"></i> Activo</span>
            <span><i class="agent-state-dot" data-active="false" aria-hidden="true"></i> Inactivo</span>
        </div>
    </div>

    <p class="agent-order-help">Marca la estrella para agregar favoritos al principio. Arrastra los recuadros para ordenar cada grupo o usa Alt + flecha izquierda o derecha.</p>

    <div class="agent-carousel">
        <button type="button" class="agent-carousel-arrow" @click="move(-1)" :disabled="!previous" disabled
            aria-label="Agentes anteriores" title="Agentes anteriores">
            <span aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="chevron-left"></i></span>
        </button>
        <div class="agent-carousel-track" x-ref="agentTrack" @scroll.debounce.50ms="updateNavigation()"
            @pointerdown="startOrder($event)" @pointermove.window="moveOrder($event)" @pointerup.window="finishOrder($event)" @pointercancel.window="cancelOrder()" @keydown="keyOrder($event)" @click.capture="suppressOrderClick($event)" @dragstart.prevent
            data-disable-sticky-x role="group" aria-label="Seleccionar agente">
            <button type="button" class="agent-choice" wire:click="selectAgent('all')"
                aria-pressed="{{ $selection === 'all' ? 'true' : 'false' }}"
                aria-expanded="{{ $selection === 'all' ? 'true' : 'false' }}" aria-controls="agent-information">
                <span class="agent-choice-icon" aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="layout-grid"></i></span>
                <span class="agent-choice-name">Todos</span>
            </button>
            @foreach ($agents as $agent)
                <div class="agent-choice-wrap" wire:key="agent-button-{{ $agent->id }}" data-agent-order-card="{{ $agent->id }}" data-favorite="{{ $agent->is_favorite ? 'true' : 'false' }}">
                <button type="button" class="agent-choice"
                    wire:click="selectAgent('{{ $agent->id }}')" data-agent-select="{{ $agent->id }}"
                    data-active="{{ $agent->is_active ? 'true' : 'false' }}"
                    aria-pressed="{{ $selection === (string) $agent->id ? 'true' : 'false' }}"
                    aria-expanded="{{ $selection === 'all' || $selection === (string) $agent->id ? 'true' : 'false' }}"
                    aria-controls="agent-information" aria-label="{{ $agent->name }}" aria-describedby="agent-state-{{ $agent->id }}"
                    title="{{ $agent->name }}: {{ $agent->is_active ? 'Activo' : 'Inactivo' }}">
                    <span class="agent-state-dot agent-choice-state" data-active="{{ $agent->is_active ? 'true' : 'false' }}" aria-hidden="true"></span>
                    <span class="sr-only" id="agent-state-{{ $agent->id }}">{{ $agent->is_active ? 'Activo' : 'Inactivo' }}</span>
                    <span class="agent-choice-icon" aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="bot"></i></span>
                    <span class="agent-choice-name">{{ $agent->name }}</span>
                </button>
                @include('livewire.admin.agent-favorite-button', ['favorite' => $agent->is_favorite, 'favoritePlacement' => 'agent-favorite-card'])
                </div>
            @endforeach
            <button type="button" class="agent-choice agent-create" wire:click="openCreate" aria-haspopup="dialog">
                <span aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="plus"></i></span>
                <span class="agent-choice-name">Crear nuevo</span>
            </button>
        </div>
        <button type="button" class="agent-carousel-arrow" @click="move(1)" :disabled="!next"
            aria-label="Agentes siguientes" title="Agentes siguientes">
            <span aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="chevron-right"></i></span>
        </button>
    </div>

    @if ($status)
        <p class="agent-status" role="status">{{ $status }}</p>
    @endif
    @error('execution')<p class="agent-error" role="alert">{{ $message }}</p>@enderror
    @error('agentConfig')<p class="agent-error" role="alert">{{ $message }}</p>@enderror
    @error('agentOrder')<p class="agent-error" role="alert">{{ $message }}</p>@enderror
    <p class="agent-error" role="alert" x-show="favoriteError" x-text="favoriteError" x-cloak></p>
    <div id="agent-information" aria-live="polite">
        @if ($selection !== '')
            @forelse ($agents->filter(fn ($agent) => $selection === 'all' || $selection === (string) $agent->id) as $agent)
                <article class="agent-information" wire:key="agent-information-{{ $agent->id }}" data-agent-information="{{ $agent->id }}">
                    @if (\App\Services\Agents\OperationalAgents::handles($agent))
                        <livewire:admin.operational-agent-panel :agent-id="$agent->id" :manage-access="true" :is-favorite="$agent->is_favorite" :key="'operational-agent-'.$agent->id" />
                    @else
                    @include('livewire.admin.agent-overview')
                    @if ($agent->integration_key === \App\Services\Clinical\ClinicalEvidence::KEY)
                        @include('livewire.admin.agent-clinical-details')
                    @else
                        @include('livewire.admin.agent-center-details')
                    @endif
                    @endif
                </article>
            @empty
                <p class="agent-empty">No hay agentes registrados.</p>
            @endforelse
        @endif
    </div>

    @if ($showAgentForm)
        <div class="agent-modal-overlay" wire:key="agent-form-{{ $editingAgentId ?? 'new' }}">
            <section class="agent-modal" role="dialog" aria-modal="true" aria-labelledby="agent-form-title"
                x-data x-trap.inert.noscroll="true" x-init="$nextTick(() => $refs.agentName.focus())"
                @keydown.escape.prevent.stop="$wire.closeAgentForm()">
                <header class="agent-modal-header">
                    <h3 id="agent-form-title">{{ $editingAgentId ? 'Editar agente' : 'Crear nuevo agente' }}</h3>
                    <button type="button" class="agent-edit" wire:click="closeAgentForm" aria-label="Cerrar formulario de agente" title="Cerrar">
                        <span aria-hidden="true" wire:ignore x-init="$nextTick(() => window.refreshAgentIcons?.($el))"><i data-agent-icon="x"></i></span>
                    </button>
                </header>
                <form wire:submit="saveAgent">
                    <div class="agent-form-fields">
                        <div>
                            <label for="agent-name">Nombre</label>
                            <input id="agent-name" type="text" wire:model="agentName" x-ref="agentName" required maxlength="120"
                                aria-invalid="{{ $errors->has('agentName') ? 'true' : 'false' }}" aria-describedby="agent-name-error">
                            <p id="agent-name-error" class="agent-error" role="alert">@error('agentName'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="agent-description">Descripción</label>
                            <textarea id="agent-description" wire:model="agentDescription" rows="2" maxlength="1000"
                                aria-invalid="{{ $errors->has('agentDescription') ? 'true' : 'false' }}" aria-describedby="agent-description-error"></textarea>
                            <p id="agent-description-error" class="agent-error" role="alert">@error('agentDescription'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="agent-instructions">Instrucciones</label>
                            <textarea id="agent-instructions" wire:model="agentInstructions" rows="6" maxlength="20000"
                                aria-invalid="{{ $errors->has('agentInstructions') ? 'true' : 'false' }}" aria-describedby="agent-instructions-error"></textarea>
                            <p id="agent-instructions-error" class="agent-error" role="alert">@error('agentInstructions'){{ $message }}@enderror</p>
                        </div>
                        @if (!$editingAgentId || \App\Models\AiAgent::find($editingAgentId)?->integration_key !== \App\Services\Clinical\ClinicalEvidence::KEY)
                            @include('livewire.admin.agent-center-config')
                        @endif
                    </div>
                    <footer class="agent-modal-actions">
                        <button type="button" class="agent-cancel" wire:click="closeAgentForm" wire:loading.attr="disabled" wire:target="saveAgent">Cancelar</button>
                        <button type="submit" class="agent-save" wire:loading.attr="disabled" wire:target="saveAgent">
                            <span wire:loading.remove wire:target="saveAgent">Guardar</span>
                            <span wire:loading wire:target="saveAgent">Guardando...</span>
                        </button>
                    </footer>
                </form>
            </section>
        </div>
    @endif
    @include('livewire.admin.agent-center-dialogs')
    @include('livewire.admin.agent-access-dialog')
</section>
