@php
    $showCategoryColumn = $category === 'todos';
    $columnOffset = $showCategoryColumn ? 2 : 1;
    $isSuppliesCatalog = $category === 'insumos';
    $supplySection = $supplySection ?? 'diluyentes';
    $isConsumablesCatalog = $isSuppliesCatalog && $supplySection === 'consumibles';
    $supplyName = $isConsumablesCatalog ? 'consumible' : 'diluyente';
    $canEditGenericMedication = auth()->user()?->hasRole('Super Admin');
    $canEditBarcode = auth()->user()?->hasAnyRole(['Super Admin', 'Admin']);
@endphp

<x-admin-layout>
    <div class="rounded-xl bg-white p-5 shadow-sm">
        @include('admin.catalogo-listas.partials.section-nav', [
            'categories' => $categories,
            'category' => $category,
            'mode' => $mode,
            'catalogRouteQuery' => $isSuppliesCatalog ? ['tipo_insumo' => $supplySection] : [],
        ])

        <div @class(['mt-6 flex flex-col flex-wrap gap-3 md:flex-row md:items-center md:justify-between', 'supply-catalog-toolbar' => $isSuppliesCatalog])>
            @if ($isSuppliesCatalog)
                <nav class="supply-catalog-switch" aria-label="Tipo de insumo">
                    @foreach (['diluyentes' => 'Diluyentes', 'consumibles' => 'Consumibles'] as $section => $label)
                        <a href="{{ route('admin.catalogo-listas.catalog', ['category' => 'insumos', 'tipo_insumo' => $section]) }}"
                            @if ($supplySection === $section) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @else
            <div>
                <h2 class="text-xl font-bold text-gray-900">
                    Catalogo - {{ $categories[$category]['label'] }}
                </h2>
                <p class="text-sm text-gray-500">
                    Consulta productos, presentaciones y precios de compra registrados.
                </p>
            </div>
            @endif

            <div @class(['catalog-actions flex w-full min-w-0 max-w-full flex-wrap items-center gap-2 md:w-auto', 'supply-catalog-actions' => $isSuppliesCatalog])>
                <input type="search" id="catalogSearch"
                    class="min-w-0 flex-1 basis-48 rounded-lg border-gray-300 text-sm md:w-80"
                    aria-label="{{ $isSuppliesCatalog ? 'Buscar ' . $supplyName : 'Buscar producto' }}"
                    placeholder="{{ $isSuppliesCatalog ? 'Buscar ' . $supplyName . '...' : 'Buscar producto...' }}">

                @unless ($showCategoryColumn)
                    <x-table-action-link href="{{ $isConsumablesCatalog ? route('admin.consumables.catalog.create') : route('admin.catalogo-listas.products.create', ['category' => $category]) }}" variant="green" icon="fa-solid fa-plus"
                        :data-new-diluent="$isSuppliesCatalog && !$isConsumablesCatalog ? 'true' : null"
                        :data-new-consumable="$isConsumablesCatalog ? 'true' : null"
                        :data-new-product="!$isSuppliesCatalog ? 'true' : null"
                        class="shrink-0">
                        {{ $isSuppliesCatalog ? 'Nuevo ' . $supplyName : 'Nuevo producto' }}
                    </x-table-action-link>
                @endunless
                <x-table-action-link
                    href="{{ route('admin.catalogo-listas.catalog.export', ['category' => $category, ...($isSuppliesCatalog ? ['tipo_insumo' => $supplySection] : [])]) }}"
                    icon="fa-solid fa-download" class="shrink-0"
                    title="Descargar catalogo completo en Excel">
                    Descargar
                </x-table-action-link>
            </div>
        </div>

        @if ($isSuppliesCatalog && !$isConsumablesCatalog)
            @include('admin.catalogo-listas.partials.diluent-modal')
        @elseif ($isConsumablesCatalog)
            @include('admin.catalogo-listas.partials.consumable-modal')
        @else
            @include('admin.catalogo-listas.partials.product-modal')
        @endif

        @if ($canEditBarcode && !$isConsumablesCatalog)
            @include('admin.catalogo-listas.partials.barcode-modal')
        @endif
        <p id="catalogStatusMessage" class="mt-3 text-sm" role="status" hidden></p>
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200"
            data-sticky-x-position="viewport">
            @if ($isConsumablesCatalog)
                @include('admin.catalogo-listas.partials.consumables-table')
            @elseif ($isSuppliesCatalog)
                <table class="min-w-[1550px] divide-y divide-gray-200 text-xs" id="catalogTable">
                    <thead class="bg-gray-50 text-gray-700">
                        <tr>
                            <x-filterable-table-header column="0" trigger-class="js-catalog-column-filter">Insumo</x-filterable-table-header>
                            <x-filterable-table-header column="1" trigger-class="js-catalog-column-filter" align="center">Volumen</x-filterable-table-header>
                            <x-filterable-table-header column="2" trigger-class="js-catalog-column-filter">Presentacion</x-filterable-table-header>
                            <x-filterable-table-header column="3" trigger-class="js-catalog-column-filter">Nombre comercial</x-filterable-table-header>
                            <x-filterable-table-header column="4" trigger-class="js-catalog-column-filter">Fabricante</x-filterable-table-header>
                            <x-filterable-table-header column="5" trigger-class="js-catalog-column-filter">Central</x-filterable-table-header>
                            <x-filterable-table-header column="6" trigger-class="js-catalog-column-filter">Subalmacen de insumos</x-filterable-table-header>
                            <x-filterable-table-header column="7" trigger-class="js-catalog-column-filter">Lote</x-filterable-table-header>
                            <x-filterable-table-header column="8" trigger-class="js-catalog-column-filter" align="center">Caducidad</x-filterable-table-header>
                            <x-filterable-table-header column="9" trigger-class="js-catalog-column-filter" align="right">Existencia</x-filterable-table-header>
                            <x-filterable-table-header column="10" trigger-class="js-catalog-column-filter" align="center">Estado</x-filterable-table-header>
                            <x-filterable-table-header column="11" trigger-class="js-catalog-column-filter">Código de barras</x-filterable-table-header>
                            @if ($canEditBarcode)
                                <th class="whitespace-nowrap px-3 py-2 text-center font-bold uppercase">Editar código</th>
                            @endif
                            @if ($canEditGenericMedication)
                                <th class="whitespace-nowrap px-3 py-2 text-center font-bold uppercase">Editar</th>
                            @endif
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse ($rows as $row)
                            @php($searchBase = Str::lower(($row->product ?? '') . ' ' . ($row->dose ?? '') . ' ' . ($row->presentation ?? '') . ' ' . ($row->commercial_name ?? '') . ' ' . ($row->manufacturer ?? '') . ' ' . ($row->central ?? '') . ' ' . ($row->warehouse ?? '') . ' ' . ($row->lot ?? '')))
                            <tr class="catalog-row hover:bg-gray-50"
                                data-search-base="{{ $searchBase }}" data-search="{{ $searchBase . ' ' . ($row->barcode ?? '') }}">
                                <td class="max-w-xs px-3 py-2 font-semibold text-gray-900">{{ $row->product }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-center font-semibold tabular-nums text-gray-700">{{ $row->dose }}</td>
                                <td class="max-w-xs px-3 py-2 text-gray-700">{{ $row->presentation ?: '-' }}</td>
                                <td class="max-w-xs px-3 py-2 text-gray-700">{{ $row->commercial_name ?: '-' }}</td>
                                <td class="max-w-xs px-3 py-2 text-gray-700">{{ $row->manufacturer ?: '-' }}</td>
                                <td class="max-w-sm px-3 py-2 text-gray-700">{{ $row->central ?: '-' }}</td>
                                <td class="max-w-xs px-3 py-2 font-semibold text-gray-700">{{ $row->warehouse ?: '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-700">{{ $row->lot ?: '-' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-center text-gray-600">
                                    {{ $row->expiry_date ? \Carbon\Carbon::parse($row->expiry_date)->format('d/m/Y') : '-' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right font-semibold tabular-nums text-gray-700">
                                    {{ number_format((float) $row->stock_actual, 2) }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-center">
                                    @if ($row->is_active)
                                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-1 text-[11px] font-bold text-emerald-700">Activo</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-1 text-[11px] font-bold text-gray-600">Inactivo</span>
                                    @endif
                                </td>
                                <td data-catalog-barcode-value class="whitespace-nowrap px-3 py-2 text-gray-700 tabular-nums">{{ filled($row->barcode ?? null) ? $row->barcode : 'Sin registrar' }}</td>
                                @if ($canEditBarcode)
                                    @include('admin.catalogo-listas.partials.barcode-action')
                                @endif
                                @if ($canEditGenericMedication)
                                    <td class="px-3 py-2 text-center">
                                        @if ($row->edit_url !== '#')
                                            <x-table-action-link href="{{ $row->edit_url }}" icon="fa-solid fa-pen">
                                                Editar
                                            </x-table-action-link>
                                        @else
                                            <span class="text-gray-400">-</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ 12 + ($canEditBarcode ? 1 : 0) + ($canEditGenericMedication ? 1 : 0) }}" class="px-3 py-8 text-center text-sm text-gray-500">
                                    No hay diluyentes registrados para esta categoria.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            @else
            <table class="min-w-[1500px] divide-y divide-gray-200 text-xs" id="catalogTable">
                <thead class="bg-gray-50 text-gray-700">
                    <tr>
                        @if ($showCategoryColumn)
                            <x-filterable-table-header column="0" trigger-class="js-catalog-column-filter">Categoría</x-filterable-table-header>
                        @endif
                        <x-filterable-table-header :column="$columnOffset - 1" trigger-class="js-catalog-column-filter">Estado</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset" trigger-class="js-catalog-column-filter">Producto</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 1" trigger-class="js-catalog-column-filter" align="center">Dosis</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 2" trigger-class="js-catalog-column-filter">Presentacion</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 3" trigger-class="js-catalog-column-filter">Denominacion Comercial</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 4" trigger-class="js-catalog-column-filter" align="center">Estabilidad Reconstituido</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 5" trigger-class="js-catalog-column-filter" align="right">Precio compra mas bajo</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 6" trigger-class="js-catalog-column-filter" align="center">Fecha</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 7" trigger-class="js-catalog-column-filter" align="right">Ultimo precio de compra</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 8" trigger-class="js-catalog-column-filter" align="center">Fecha</x-filterable-table-header>
                        <x-filterable-table-header :column="$columnOffset + 9" trigger-class="js-catalog-column-filter">Código de barras</x-filterable-table-header>
                        @if ($canEditBarcode)
                            <th class="whitespace-nowrap px-3 py-2 text-center font-bold uppercase">Editar código</th>
                        @endif
                        @if ($canEditGenericMedication)
                            <th class="whitespace-nowrap px-3 py-2 text-center font-bold uppercase">Editar</th>
                        @endif
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse ($rows as $row)
                        @php($searchBase = Str::lower(($row->category_label ?? '') . ' ' . ($row->product ?? '') . ' ' . ($row->presentation ?? '') . ' ' . ($row->commercial_name ?? '') . ' ' . ($row->stability_hours ?? 'sin capturar')))
                        <tr class="catalog-row hover:bg-gray-50"
                            data-search-base="{{ $searchBase }}" data-search="{{ $searchBase . ' ' . ($row->barcode ?? '') }}">
                            @if ($showCategoryColumn)
                                <td class="whitespace-nowrap px-3 py-2">
                                    <span @class([
                                        'inline-flex rounded border px-2 py-1 font-semibold',
                                        'border-indigo-200 bg-indigo-50 text-indigo-700' => $row->category_key === 'oncologicos',
                                        'border-emerald-200 bg-emerald-50 text-emerald-700' => $row->category_key === 'nutricionales',
                                        'border-rose-200 bg-rose-50 text-rose-700' => $row->category_key === 'antibioticos',
                                        'border-amber-200 bg-amber-50 text-amber-700' => $row->category_key === 'insumos',
                                    ])>
                                        {{ $row->category_label }}
                                    </span>
                                </td>
                            @endif
                            <td class="px-3 py-2">
                                @if (isset($row->status_url))
                                    <form method="POST" action="{{ $row->status_url }}" data-catalog-status-form>
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_available" value="{{ $row->is_available ? 0 : 1 }}">
                                        <button type="submit" role="switch" class="catalog-status-switch"
                                            aria-checked="{{ $row->is_available ? 'true' : 'false' }}"
                                            aria-label="Estado de {{ $row->product }} {{ $row->presentation }} {{ $row->commercial_name }}"
                                            title="{{ $row->is_available ? 'Inactivar' : 'Activar' }} en el catalogo de productos"
                                            @disabled(!$canEditGenericMedication)>
                                            <span class="catalog-status-track" aria-hidden="true"><span></span></span>
                                            <span data-status-label>{{ $row->is_available ? 'Activo' : 'Inactivo' }}</span>
                                        </button>
                                    </form>
                                @else
                                    {{ ($row->is_active ?? true) ? 'Activo' : 'Inactivo' }}
                                @endif
                            </td>
                            <td class="max-w-xs px-3 py-2 font-semibold text-gray-900">
                                {{ $row->product }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-center font-semibold tabular-nums text-gray-700">
                                {{ $row->dose }}
                            </td>
                            <td class="max-w-xs px-3 py-2 text-gray-700">
                                {{ $row->presentation ?: '-' }}
                            </td>
                            <td class="max-w-xs px-3 py-2 text-gray-700">
                                {{ $row->commercial_name ?: '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-center font-semibold tabular-nums">
                                @if ($row->stability_hours !== null && (int) $row->stability_hours > 0)
                                    <span class="text-gray-700">{{ number_format((int) $row->stability_hours) }} h</span>
                                @else
                                    <span class="inline-flex rounded border border-amber-200 bg-amber-50 px-2 py-1 text-amber-700">
                                        Sin capturar
                                    </span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums text-gray-700">
                                {{ $row->lowest_price !== null ? '$' . number_format((float) $row->lowest_price, 2) : '-' }}
                            </td>
                            <td class="px-3 py-2 text-center text-gray-600">
                                {{ $row->lowest_date ? \Carbon\Carbon::parse($row->lowest_date)->format('d/m/Y') : '-' }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums text-gray-700">
                                {{ $row->last_price !== null ? '$' . number_format((float) $row->last_price, 2) : '-' }}
                            </td>
                            <td class="px-3 py-2 text-center text-gray-600">
                                {{ $row->last_date ? \Carbon\Carbon::parse($row->last_date)->format('d/m/Y') : '-' }}
                            </td>
                            <td data-catalog-barcode-value class="whitespace-nowrap px-3 py-2 text-gray-700 tabular-nums">{{ filled($row->barcode ?? null) ? $row->barcode : 'Sin registrar' }}</td>
                            @if ($canEditBarcode)
                                @include('admin.catalogo-listas.partials.barcode-action')
                            @endif
                            @if ($canEditGenericMedication)
                                <td class="px-3 py-2 text-center">
                                    @if ($row->edit_url !== '#')
                                        <x-table-action-link href="{{ $row->edit_url }}" icon="fa-solid fa-pen"
                                            :data-edit-product="($row->edit_in_modal ?? false) ? 'true' : null" :data-return-category="$category">
                                            Editar
                                        </x-table-action-link>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ($showCategoryColumn ? 12 : 11) + ($canEditBarcode ? 1 : 0) + ($canEditGenericMedication ? 1 : 0) }}" class="px-3 py-8 text-center text-sm text-gray-500">
                                No hay productos registrados para esta categoria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @endif
        </div>
        <p id="catalogSearchEmpty" class="hidden py-6 text-center text-sm text-gray-500" role="status">No hay resultados para esta busqueda.</p>
    </div>

    @push('js')
        <script>
            @include('admin.catalogo-listas.partials.column-filter-script')

            document.addEventListener('DOMContentLoaded', function() {
                const input = document.getElementById('catalogSearch');
                const rows = Array.from(document.querySelectorAll('.catalog-row'));

                const normalize = (value) => String(value || '')
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .trim();

                const applyFilters = () => {
                    const term = normalize(input?.value);

                    rows.forEach((row) => {
                        const matchesSearch = term === '' || normalize(row.dataset.search).includes(term);
                        const matchesColumns = row.dataset.columnFilterMatch !== '0';

                        row.classList.toggle('hidden', !matchesSearch || !matchesColumns);
                    });
                    document.getElementById('catalogSearchEmpty')?.classList.toggle('hidden',
                        rows.length === 0 || rows.some((row) => !row.classList.contains('hidden')));
                };

                const columnFilters = window.createExcelColumnFilters({
                    tableId: 'catalogTable',
                    rowSelector: '.catalog-row',
                    triggerSelector: '.js-catalog-column-filter',
                    instanceId: 'catalog',
                    onChange: applyFilters,
                });

                input?.addEventListener('input', applyFilters);
                document.addEventListener('catalog-status-updated', () => columnFilters?.apply());
                applyFilters();
            });
        </script>
    @endpush
</x-admin-layout>
