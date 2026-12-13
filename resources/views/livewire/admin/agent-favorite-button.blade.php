<button type="button" class="agent-favorite-toggle {{ $favoritePlacement ?? '' }}"
    data-agent-favorite="{{ $agent->id }}" aria-pressed="{{ $favorite ? 'true' : 'false' }}"
    aria-label="{{ $favorite ? 'Quitar de favoritos: ' : 'Agregar a favoritos: ' }}{{ $agent->name }}"
    title="{{ $favorite ? 'Quitar de favoritos' : 'Agregar a favoritos' }}"
    :disabled="favoriteSaving || orderSaving"
    @click="saveFavorite($event, {{ $agent->id }}, {{ $favorite ? 'false' : 'true' }})">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="m12 3 2.8 5.7 6.3.9-4.6 4.5 1.1 6.3-5.6-3-5.6 3 1.1-6.3-4.6-4.5 6.3-.9L12 3Z" />
    </svg>
</button>
