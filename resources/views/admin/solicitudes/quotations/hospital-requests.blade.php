<x-admin-layout>
    <h1 class="text-2xl font-medium text-gray-800">Solicitudes de cotización de hospitales</h1>
    <a class="text-emerald-700" href="{{ route('admin.solicitudes.cotizacion.index') }}">Volver a cotizaciones</a>
    @if(session('status'))<p class="mt-2 text-emerald-700" role="status">{{ session('status') }}</p>@endif
    @foreach($errors->all() as $error)<p class="mt-2 text-red-700" role="alert">{{ $error }}</p>@endforeach
    <div class="mt-4 space-y-4">
        @forelse ($requests as $request)
            <section id="hospital-quote-{{ $request->id }}" class="rounded-lg border bg-white p-4">
                <h2 class="font-semibold">{{ $request->folio }} · {{ $request->hospital?->name }}</h2>
                <p class="text-sm text-gray-600">{{ $request->category }} · {{ $request->summary()['status'] }} · {{ $request->created_at->format('d/m/Y H:i') }}</p>
                <p class="text-sm">Ventas: {{ $request->summary()['seller'] }}</p>
                @if ($request->patient_name) <p>Paciente: {{ $request->patient_name }}</p> @endif
                @foreach (collect($request->items)->groupBy(fn ($item) => $item['mixture_number'] ?? 0) as $number => $items)
                    @if ($number)<h3 class="mt-3 font-medium">Mezcla {{ $number }}</h3>@endif
                    <ul class="my-2 list-inside list-disc">@foreach ($items as $item)<li>{{ $item['name'] }} · {{ $item['quantity'] }} {{ $item['unit'] === 'ml' ? 'mL' : $item['unit'] }}@if(filled($item['presentation'] ?? null)) · {{ $item['presentation'] }}@endif</li>@endforeach</ul>
                @endforeach
                <p class="whitespace-pre-wrap">{{ $request->observations }}</p>
                <div class="mt-3 flex gap-3">
                    @if ($request->attachment_path)<a class="rounded border px-4 py-2 text-emerald-700" target="_blank" rel="noopener" href="{{ route('admin.solicitudes.cotizacion.hospital-requests.attachment', $request) }}">Ver receta adjunta</a>@endif
                    @if ($request->klini_npt_link_id)
                        <div>
                            <p class="font-medium">Klini · {{ $request->klini_quote_folio }}</p>
                            @if (isset($request->capture_data['pricing_snapshot']['total']))
                                <p class="text-sm">Estimación con la lista del hospital: ${{ number_format($request->capture_data['pricing_snapshot']['total'], 2) }} MXN</p>
                            @endif
                            @if ($request->klini_total_cents !== null)
                                <p>${{ number_format($request->klini_total_cents / 100, 2) }} MXN · Importe registrado</p>
                            @else
                                <form class="mt-2 flex flex-wrap items-end gap-2" method="post" action="{{ route('admin.solicitudes.cotizacion.hospital-requests.klini-price', $request) }}">
                                    @csrf @method('PATCH')
                                    <label>Importe total (MXN)<input class="block rounded border-gray-300" type="number" name="amount" min="0.01" max="999999999.99" step="0.01" required></label>
                                    <button class="rounded bg-emerald-700 px-4 py-2 text-white">Registrar importe para Klini</button>
                                </form>
                                <p class="mt-1 text-sm text-gray-600">El importe se captura una vez. No genera una orden de preparación.</p>
                            @endif
                        </div>
                    @elseif (!$request->quotation_id)<a class="rounded bg-emerald-600 px-4 py-2 text-white" href="{{ route('admin.solicitudes.cotizacion.index', ['hospital_request_id' => $request->id]) }}">Cotizar solicitud</a>@else<p>{{ $request->quotation?->folio }}</p>@endif
                </div>
            </section>
        @empty <p>No hay solicitudes de hospitales.</p> @endforelse
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
</x-admin-layout>
