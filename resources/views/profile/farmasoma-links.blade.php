<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-gray-800">Vínculos con Farmasoma</h1>
    </x-slot>

    <div class="mx-auto max-w-3xl space-y-4 px-4 py-8">
        @if (session('farmasoma_link_status'))
            <p role="status" class="rounded-lg bg-emerald-50 p-4 text-emerald-900">{{ session('farmasoma_link_status') }}</p>
        @endif
        @error('decision')
            <p role="alert" class="rounded-lg bg-red-50 p-4 text-red-900">{{ $message }}</p>
        @enderror

        @if ($requests === null)
            <p role="status" class="rounded-lg bg-white p-5">No se pudo consultar Farmasoma. Recarga esta página para actualizar las solicitudes.</p>
        @elseif (count($requests) === 0)
            <p class="rounded-lg bg-white p-5">Todavía no tienes solicitudes de vínculo.</p>
        @else
            @php $labels = ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada', 'expired' => 'Vencida']; @endphp
            @foreach ($requests as $linkRequest)
                <article class="space-y-3 rounded-lg border border-gray-200 bg-white p-5">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">{{ $linkRequest['buyer_name'] }}</h2>
                            <p class="text-sm text-gray-600">{{ $linkRequest['buyer_email'] }}</p>
                        </div>
                        <span class="rounded bg-gray-100 px-2 py-1 text-sm text-gray-700">{{ $labels[$linkRequest['status']] ?? $linkRequest['status'] }}</span>
                    </div>
                    <p class="text-sm text-gray-600">Solicitó {{ $linkRequest['requested_by'] }} · Vencimiento {{ \Illuminate\Support\Carbon::parse($linkRequest['expires_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
                    @if ($linkRequest['status'] === 'pending')
                        @if ($canAccept)
                            <p class="text-sm text-gray-700">Al aceptar, Farmasoma registrará tus nuevas órdenes a nombre de la cuenta indicada.</p>
                        @else
                            <p class="text-sm text-gray-700">Para aceptar necesitas el rol Admin y el puesto actual Responsable sanitario.</p>
                        @endif
                        <form method="POST" action="{{ route('profile.farmasoma-links.decide', $linkRequest['id']) }}" class="flex flex-wrap gap-2">
                            @csrf
                            @if ($canAccept)
                                <button type="submit" name="decision" value="accepted" class="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-blue-500">Aceptar vínculo</button>
                            @endif
                            <button type="submit" name="decision" value="rejected" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 focus-visible:ring-2 focus-visible:ring-blue-500">Rechazar solicitud</button>
                        </form>
                    @endif
                </article>
            @endforeach
        @endif
    </div>
</x-app-layout>
