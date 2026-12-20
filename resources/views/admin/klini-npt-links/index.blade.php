<x-admin-layout>
    <section class="rounded-lg bg-white p-5 shadow">
        <h1 class="mb-2 text-xl font-semibold">Invitaciones NPT de Klini</h1>
        <p class="mb-4">Aceptar vincula estos hospitales solamente para nutrición parenteral.</p>
        @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
        @php($labels = ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada', 'expired' => 'Vencida'])
        <ul>
            @forelse($links as $link)
                @php($status = $link->effectiveStatus())
                <li class="border-b py-4">
                    <strong>{{ $link->klini_unit_name }} (Klini) → {{ $link->hospital?->name ?? 'Hospital no disponible' }}</strong>
                    <p>CLUES: {{ $link->clues }} · {{ $labels[$status] }} · Vence: {{ $link->expires_at->format('d/m/Y H:i') }}</p>
                    @if($status === 'pending')
                        <form method="post" action="{{ route('admin.superadministrator.klini-npt-links.decide', $link) }}">
                            @csrf
                            <x-button name="decision" value="accepted">Aceptar vínculo</x-button>
                            <x-button name="decision" value="rejected">Rechazar invitación</x-button>
                        </form>
                    @endif
                </li>
            @empty
                <li>No hay invitaciones.</li>
            @endforelse
        </ul>
        {{ $links->links() }}
    </section>
</x-admin-layout>
