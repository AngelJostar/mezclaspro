<x-admin-layout>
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
            <tbody data-preparation-rows>
                @include('admin.solicitudes._table-rows')
            </tbody>
        </table>
    </div>

    @if ($canViewNutrition)
        <livewire:nutricionales.inspeccion-nutricional />
    @endif

    @if ($canViewOncology)
        <livewire:oncologicos.inspeccion-mezcla />
    @endif

</x-admin-layout>
