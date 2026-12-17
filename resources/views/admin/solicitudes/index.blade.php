<x-admin-layout>
    @php
        $isHospitalView = auth()->user()?->hasAnyRole(['Cliente', 'Institucion']) ?? false;
    @endphp
    @if (auth()->user()->isInstitutionAccount())
        <nav class="mb-4 flex flex-wrap items-center gap-2 text-sm" aria-label="Actividad de los hospitales">
            <span class="mr-2 font-semibold">Actividad de los hospitales</span>
            @foreach (['reportes' => 'Resumen por hospital', 'conciliacion' => 'Conciliaciones', 'facturacion' => 'Facturación', 'pagos' => 'Pagos'] as $section => $label)
                <a class="rounded-md border border-blue-200 px-3 py-2 text-blue-900" href="{{ route('admin.herramientas.index', ['seccion' => $section, 'institution_hospital' => request()->attributes->get('institution_hospital') ?? '']) }}">{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    <div class="mt-2 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <h1 class="text-2xl font-medium text-gray-800">Lista de Solicitudes</h1>
            @include('admin.solicitudes._type-selector', ['selectedType' => $selectedType ?? 'todas'])
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2 pb-1">
            @unless(auth()->user()->isInstitutionAccount())
            <div class="relative" data-request-create-menu x-data="{ open: false }">
                <button type="button" @click="open = !open"
                    class="inline-flex items-center gap-2 rounded-full bg-azul-prodifem px-5 py-2.5 text-sm font-medium text-white hover:bg-blue-800">
                    <i class="fa-solid fa-plus"></i>
                    Agregar
                    <i class="fa-solid fa-chevron-down text-xs"></i>
                </button>
                <div x-cloak x-show="open" @click.outside="open = false"
                    class="absolute right-0 z-30 mt-2 w-52 overflow-hidden rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                    @if ($canViewNutrition)
                        <a href="{{ route('admin.nutricionales.solicitudes.create') }}" data-request-create-popup="Solicitud de nutrición parenteral" @click="open = false"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Nutricional</a>
                    @endif
                    @if ($canViewOncology)
                        <a href="{{ route('admin.oncologicos.solicitudes.create', ['tipo_solicitud' => 'oncologicos']) }}" data-request-create-popup="Solicitud oncológica" @click="open = false"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Oncologica</a>
                        <a href="{{ route('admin.oncologicos.solicitudes.create', ['tipo_solicitud' => 'antibioticos']) }}" data-request-create-popup="Solicitud de antibióticos" @click="open = false"
                            class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Antibiotico</a>
                    @endif
                </div>
            </div>
            @endunless
            <a href="{{ route('admin.solicitudes.exportar', array_filter(['estado' => $statusFilter, 'tipo' => ($selectedType ?? 'todas') === 'todas' ? null : $selectedType])) }}"
                class="inline-flex items-center gap-2 rounded-full bg-green-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-green-800 focus:outline-none focus:ring-4 focus:ring-green-300">
                <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                Exportar a Excel
            </a>
        </div>
    </div>

    @include('admin.solicitudes._status-selector', [
        'activeStatus' => $statusFilter,
        'pendingApprovalCount' => $pendingApprovalCount,
        'routePendingCount' => $routePendingCount,
        'deliveryPendingCount' => $deliveryPendingCount,
    ])

    <div class="mt-4 overflow-x-auto" data-sticky-x-position="viewport">
        <table class="w-full text-sm text-left text-gray-500">
            <thead class="text-xs text-gray-700 bg-gray-50 uppercase">
                @include('admin.solicitudes._table-header')
            </thead>
            <tbody>
                @forelse ($requests as $requestRow)
                    @php
                        $solicitud = $requestRow['model'];
                        $isNutrition = $requestRow['type'] === 'nutricionales';
                        $mezcla = $requestRow['mixture'] ?? null;
                        $estado = str_replace('-', '_', mb_strtolower(trim((string) ($requestRow['status'] ?? 'pendiente'))));
                        $requestListUrl = request()->fullUrl();
                        $approvalUrl = null;

                        if ($estado === 'pendiente') {
                            $approvalUrl = $isNutrition
                                ? route('admin.nutricionales.solicitudes.edit', [
                                    'solicitud' => $solicitud,
                                    'approval' => 1,
                                    'approval_popup' => 1,
                                    'return_to' => $requestListUrl,
                                ])
                                : ($mezcla
                                    ? route('admin.oncologicos.mezclas.edit', [
                                        'mezcla' => $mezcla->id,
                                        'approval' => 1,
                                        'approval_popup' => 1,
                                        'return_to' => $requestListUrl,
                                    ])
                                    : null);
                        }

                        $approvalStateLabel = match (true) {
                            in_array($estado, ['aprobada', 'dispensada', 'preparada', 'revisada', 'entregada'], true) => 'Aprobada',
                            in_array($estado, ['cancelada', 'no_aprobada'], true) => 'Rechazada',
                            default => 'Sin acción',
                        };
                        if (($isNutrition ? $solicitud : $mezcla)?->currentAdjustment()?->isPending()
                            && ! in_array($estado, ['cancelada', 'no_aprobada'], true)) {
                            $estado = 'en_ajuste';
                        }
                    @endphp
                    <tr class="border-b" data-mixture-context="{{ \App\Support\MixtureWorkflowContext::label($isNutrition ? $solicitud->id : $mezcla?->id, $solicitud->hospital) }}">
                        <td class="px-2 py-2 text-center whitespace-nowrap">
                            @include('admin.solicitudes._type-badge', ['type' => $requestRow['type']])
                        </td>
                        <td class="px-2 py-2 text-center">{{ $requestRow['id'] ?? '—' }}</td>
                        <td class="px-2 py-2 text-center">
                            {{ $requestRow['model']->request_folio }}
                            @if ($requestRow['model']->request_quotation_id)
                                <a class="block text-xs text-teal-700 underline" href="{{ route('admin.solicitudes.cotizacion.index', ['buscar' => $requestRow['model']->quotation->folio]) }}">Cotizacion {{ $requestRow['model']->quotation->folio }}</a>
                            @endif
                        </td>
                        @include('admin.solicitudes._institution-cell', ['institutionHospital' => $solicitud->hospital])
                        <td class="px-2 py-2 text-center">{{ $requestRow['hospital'] }}</td>
                        <td class="px-2 py-2 text-center">{{ $requestRow['patient'] }}</td>
                        <td class="w-[11rem] min-w-[11rem] max-w-[11rem] px-2 py-2 text-center whitespace-nowrap">
                            {{ $requestRow['requested_at']?->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td class="w-[11rem] min-w-[11rem] max-w-[11rem] px-2 py-2 text-center whitespace-nowrap">
                            {{ $requestRow['delivery_at']?->format('Y-m-d H:i') ?? '—' }}
                        </td>
                        <td class="px-2 py-2 text-center">{{ $requestRow['lot'] ?: '—' }}</td>

                        <td class="px-2 py-2 text-center whitespace-nowrap">
                            <a href="{{ $isNutrition
                                ? route('admin.nutricionales.solicitudes.show', $solicitud)
                                : ($mezcla
                                    ? route('admin.oncologicos.mezclas.show', $mezcla)
                                    : route('admin.oncologicos.mezclas.index', $solicitud)) }}"
                                @if ($isNutrition && $isHospitalView) data-nutrition-detail-popup aria-haspopup="dialog" @endif
                                class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                Ver
                            </a>
                            @if (auth()->user()->isInstitutionAccount())
                                <details class="mt-2 text-left">
                                    <summary class="cursor-pointer text-sm text-blue-900">Documentos</summary>
                                    <div class="mt-1 grid gap-1 text-sm">
                                        <a href="{{ route($isNutrition ? 'admin.nutricionales.solicitudes.solicitud' : 'admin.oncologicos.mezclas.solicitudCompleta', $solicitud) }}" target="_blank" rel="noopener">Solicitud completa</a>
                                        <a href="{{ route($isNutrition ? 'admin.nutricionales.solicitudes.envio' : 'admin.oncologicos.mezclas.envio', $solicitud) }}" target="_blank" rel="noopener">Registros de envío</a>
                                        @if ($isNutrition || $mezcla)
                                            @foreach (['ordenPreparacion' => 'Orden de preparación', 'inspeccion' => 'Inspección'] as $document => $label)
                                                <a href="{{ route(($isNutrition ? 'admin.nutricionales.solicitudes.' : 'admin.oncologicos.mezclas.').$document, $isNutrition ? $solicitud : $mezcla) }}" target="_blank" rel="noopener">{{ $label }}</a>
                                            @endforeach
                                            @if (filled($requestRow['remission']))
                                                <a href="{{ $isNutrition ? route('admin.nutricionales.solicitudes.remision', $solicitud) : route('admin.oncologicos.mezclas.remision', ['solicitud' => $solicitud, 'mezcla' => $mezcla->id]) }}" target="_blank" rel="noopener">Remisión</a>
                                            @endif
                                        @endif
                                    </div>
                                </details>
                            @endif
                        </td>

                        @include('admin.solicitudes._messages-cell', ['messageTarget' => $isNutrition ? $solicitud : $mezcla, 'messageKind' => $requestRow['type']])
                        @include('admin.solicitudes._approval-cell', ['adjustmentTarget' => $isNutrition ? $solicitud : $mezcla])

                        <td class="w-[7rem] px-2 py-2 text-center">
                            @include('admin.solicitudes._status-badge', ['status' => $estado])
                        </td>

                        @unless ($isHospitalView)
                        <td class="px-2 py-2 text-center whitespace-nowrap">
                            <div class="flex min-w-max items-center justify-center gap-1.5">
                                @hasanyrole('Admin|Super Admin')
                                    @if ($isNutrition)
                                        @if ($estado === 'aprobada')
                                            <form method="POST"
                                                action="{{ route('admin.nutricionales.solicitudes.preparar', $solicitud) }}"
                                                class="inline-block" data-request-process-form
                                                data-confirm-title="¿Marcar solicitud como preparada?"
                                                data-confirm-text="La solicitud pasará al estado PREPARADA."
                                                data-confirm-button="Sí, preparar">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center justify-center rounded-full bg-slate-700 px-3 py-2 text-xs font-semibold text-white transition hover:bg-slate-800 focus:outline-none focus:ring-4 focus:ring-slate-300">
                                                    Preparada
                                                </button>
                                            </form>
                                        @elseif ($estado === 'preparada')
                                            <button type="button"
                                                onclick="window.Livewire.dispatch('abrir-modal-inspeccion-nutricional', { solicitudId: {{ $solicitud->id }} })"
                                                class="inline-flex items-center justify-center rounded-full bg-yellow-400 px-3 py-2 text-xs font-semibold text-white transition hover:bg-yellow-500 focus:outline-none focus:ring-4 focus:ring-yellow-300">
                                                Inspeccionar
                                            </button>
                                        @elseif ($estado === 'revisada')
                                            <form method="POST"
                                                action="{{ route('admin.nutricionales.solicitudes.entregar', $solicitud) }}"
                                                class="inline-block" data-request-process-form
                                                data-confirm-title="¿Marcar solicitud como entregada?"
                                                data-confirm-text="La solicitud quedará como ENTREGADA."
                                                data-confirm-icon="success" data-confirm-color="#374151"
                                                data-confirm-button="Sí, entregar">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center justify-center rounded-full bg-green-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-green-700 focus:outline-none focus:ring-4 focus:ring-green-300">
                                                    Entregar
                                                </button>
                                            </form>
                                        @else
                                            <button type="button" disabled
                                                class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                                Proceso
                                            </button>
                                        @endif
                                    @elseif ($mezcla)
                                            @if ($estado === 'aprobada')
                                                    <a href="{{ route('admin.oncologicos.mezclas.edit', [
                                                            'mezcla' => $mezcla->id,
                                                            'modo' => 'dispensacion',
                                                            'dispensing_popup' => 1,
                                                            'return_to' => $requestListUrl,
                                                        ]) }}"
                                                        data-dispensing-popup="dispensing-{{ $requestRow['type'] }}-{{ $mezcla->id }}"
                                                        title="{{ $mezcla->has_inspection_rejection ? 'Reiniciar fabricación: inspección rechazada' : 'Dispensar mezcla' }}"
                                                        class="inline-flex items-center justify-center rounded-full px-3 py-2 text-xs font-semibold transition focus:outline-none focus:ring-4 {{ $mezcla->has_inspection_rejection ? 'bg-red-600 text-white hover:bg-red-700 focus:ring-red-300' : 'bg-yellow-400 text-white hover:bg-yellow-500 focus:ring-yellow-300' }}">
                                                        Dispensar
                                                    </a>
                                            @elseif ($estado === 'dispensada')
                                                <form method="POST"
                                                    action="{{ route('admin.oncologicos.mezclas.update', $mezcla) }}"
                                                    class="inline-block" data-request-process-form
                                                    data-confirm-title="Marcar como preparada?"
                                                    data-confirm-text=""
                                                    data-confirm-button="Si"
                                                    data-confirm-cancel="No">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="return_to" value="{{ $requestListUrl }}">
                                                    <input type="hidden" name="accion" value="preparada">
                                                    <button type="submit"
                                                        title="{{ $mezcla->has_inspection_rejection ? 'Preparar nuevamente: rechazo previo en inspección' : 'Preparar mezcla' }}"
                                                        class="inline-flex items-center justify-center rounded-full px-3 py-2 text-xs font-semibold transition focus:outline-none focus:ring-4 {{ $mezcla->has_inspection_rejection ? 'bg-red-600 text-white hover:bg-red-700 focus:ring-red-300' : 'bg-yellow-400 text-gray-900 hover:bg-yellow-500 focus:ring-yellow-300' }}">
                                                        Preparar
                                                    </button>
                                                </form>
                                            @elseif ($estado === 'preparada')
                                                <button type="button"
                                                    onclick="window.dispatchEvent(new CustomEvent('abrir-modal-inspeccion', { detail: [{{ $mezcla->id }}] }))"
                                                    title="{{ $mezcla->has_inspection_rejection ? 'Inspeccionar nuevamente: rechazo previo en inspección' : 'Inspeccionar mezcla' }}"
                                                    class="inline-flex items-center justify-center rounded-full px-3 py-2 text-xs font-semibold transition focus:outline-none focus:ring-4 {{ $mezcla->has_inspection_rejection ? 'bg-red-600 text-white hover:bg-red-700 focus:ring-red-300' : 'bg-yellow-400 text-white hover:bg-yellow-500 focus:ring-yellow-300' }}">
                                                    Inspeccionar
                                                </button>
                                            @elseif ($estado === 'revisada')
                                                <form method="POST"
                                                    action="{{ route('admin.oncologicos.mezclas.update', $mezcla) }}"
                                                    class="inline-block" data-request-process-form
                                                    data-confirm-title="¿Marcar mezcla como entregada?"
                                                    data-confirm-text="La mezcla quedará como ENTREGADA."
                                                    data-confirm-icon="success" data-confirm-color="#374151"
                                                    data-confirm-button="Sí, entregar">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="return_to" value="{{ $requestListUrl }}">
                                                    <input type="hidden" name="accion" value="entregada">
                                                    <button type="submit"
                                                        class="inline-flex items-center justify-center rounded-full bg-green-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-green-700 focus:outline-none focus:ring-4 focus:ring-green-300">
                                                        Entregar
                                                    </button>
                                                </form>
                                            @else
                                                <button type="button" disabled
                                                    class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                                    Proceso
                                                </button>
                                            @endif
                                    @else
                                        <button type="button" disabled
                                            class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                            Proceso
                                        </button>
                                    @endif
                                @else
                                    <button type="button" disabled
                                        class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                        Proceso
                                    </button>
                                @endhasanyrole
                            </div>
                        </td>

                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            <a href="{{ $isNutrition
                                ? route('admin.nutricionales.solicitudes.solicitud', $solicitud)
                                : route('admin.oncologicos.mezclas.solicitudCompleta', $solicitud) }}"
                                target="_blank" rel="noopener"
                                class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                Solicitud completa
                            </a>
                        </td>

                        @foreach ([
                            ['label' => 'Inspección', 'nutritionRoute' => 'admin.nutricionales.solicitudes.inspeccion', 'oncologyRoute' => 'admin.oncologicos.mezclas.inspeccion'],
                            ['label' => 'Etiqueta', 'nutritionRoute' => 'admin.nutricionales.solicitudes.etiqueta', 'oncologyRoute' => 'admin.oncologicos.mezclas.etiqueta'],
                            ['label' => 'Orden de preparación', 'nutritionRoute' => 'admin.nutricionales.solicitudes.ordenPreparacion', 'oncologyRoute' => 'admin.oncologicos.mezclas.ordenPreparacion'],
                        ] as $documentAction)
                            <td class="px-4 py-2 text-center whitespace-nowrap">
                                <div class="flex min-w-max items-center justify-center gap-1.5">
                                    @if ($isNutrition)
                                        <a href="{{ route($documentAction['nutritionRoute'], $solicitud) }}"
                                            target="_blank" rel="noopener"
                                            class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                            {{ $documentAction['label'] }}
                                        </a>
                                    @elseif ($mezcla)
                                        <a href="{{ route($documentAction['oncologyRoute'], $mezcla) }}"
                                            target="_blank" rel="noopener"
                                            title="{{ $documentAction['label'] }} de la mezcla #{{ $mezcla->id }}"
                                            class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                            {{ $documentAction['label'] }}
                                        </a>
                                    @else
                                            <button type="button" disabled
                                                class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                                {{ $documentAction['label'] }}
                                            </button>
                                    @endif
                                </div>
                            </td>
                        @endforeach

                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            <a href="{{ $isNutrition
                                ? route('admin.nutricionales.solicitudes.envio', $solicitud)
                                : route('admin.oncologicos.mezclas.envio', $solicitud) }}"
                                target="_blank" rel="noopener"
                                class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                Registros de envío
                            </a>
                        </td>
                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            @if ($isNutrition || $mezcla)
                                <a href="{{ $isNutrition
                                    ? route('admin.nutricionales.solicitudes.remision', $solicitud)
                                    : route('admin.oncologicos.mezclas.remision', [
                                        'solicitud' => $solicitud,
                                        'mezcla' => $mezcla,
                                    ]) }}"
                                    target="_blank" rel="noopener"
                                    class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                    Remisión
                                </a>
                            @else
                                <button type="button" disabled
                                    class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                    Remisión
                                </button>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-center whitespace-nowrap">
                            @if (($requestRow['has_subdistributor_remission'] ?? false) && ($isNutrition || $mezcla))
                                <a href="{{ $isNutrition
                                    ? route('admin.nutricionales.solicitudes.remision', ['solicitud' => $solicitud, 'subdistribuidor' => 1])
                                    : route('admin.oncologicos.mezclas.remision', [
                                        'solicitud' => $solicitud,
                                        'mezcla' => $mezcla,
                                        'subdistribuidor' => 1,
                                    ]) }}"
                                    target="_blank" rel="noopener"
                                    class="inline-flex items-center justify-center rounded-full bg-azul-prodifem px-3 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300">
                                    Remisión Subdistribuidor
                                </a>
                            @else
                                <button type="button" disabled title="La lista de precios no tiene un subdistribuidor configurado"
                                    class="inline-flex cursor-not-allowed items-center justify-center rounded-full bg-gray-300 px-3 py-2 text-xs font-semibold text-gray-500 opacity-80">
                                    Remisión Subdistribuidor
                                </button>
                            @endif
                        </td>
                        @endunless
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isHospitalView ? 14 : 22 }}" class="px-4 py-10 text-center text-sm text-gray-500">
                            No se encontraron solicitudes.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($canViewNutrition)
        <livewire:nutricionales.inspeccion-nutricional />
    @endif

    @if ($canViewOncology)
        <livewire:oncologicos.inspeccion-mezcla />
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            let inspectionReloadScheduled = false;

            const reloadAfterInspection = () => {
                if (inspectionReloadScheduled) {
                    return;
                }

                inspectionReloadScheduled = true;
                window.setTimeout(() => window.location.reload(), 150);
            };

            window.addEventListener('nutricional-inspeccionada', reloadAfterInspection);
            window.addEventListener('mezcla-inspeccionada', reloadAfterInspection);
        });
    </script>
</x-admin-layout>
