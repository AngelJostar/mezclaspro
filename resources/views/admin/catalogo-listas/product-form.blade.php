<x-admin-layout>
    @php
        $isSupplies = $category === 'insumos';
    @endphp

    <div class="rounded-xl bg-white p-5 shadow-sm">
        @include('admin.catalogo-listas.partials.section-nav', [
            'categories' => $categories,
            'category' => $category,
            'mode' => $mode,
        ])

        <div class="mb-5 flex flex-col gap-3 border-b border-gray-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-bold text-gray-900">
                    {{ $isSupplies ? 'Nuevo insumo' : 'Nuevo producto - ' . $categories[$category]['label'] }}
                </h2>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $isSupplies
                        ? 'Registra el insumo y su presentacion comercial en el catalogo.'
                        : 'Registra el producto y su presentacion comercial en la categoria seleccionada.' }}
                </p>
            </div>

            <a href="{{ route('admin.catalogo-listas.catalog', ['category' => $category]) }}"
                class="text-sm font-semibold text-blue-700 hover:text-blue-900">
                &larr; Volver al catalogo
            </a>
        </div>

        @include('admin.catalogo-listas.partials.product-form')
    </div>

    @if ($isSupplies)
        @php
            $warehousesByLaboratory = ($laboratories ?? collect())->mapWithKeys(fn ($laboratory) => [
                (string) $laboratory->id => $laboratory->warehouses->map(fn ($warehouse) => [
                    'id' => $warehouse->id,
                    'name' => $warehouse->name,
                ])->values(),
            ]);
        @endphp
        @push('js')
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const laboratorySelect = document.getElementById('supply_laboratory_id');
                    const warehouseSelect = document.getElementById('supply_warehouse_id');
                    const selectedWarehouse = warehouseSelect?.dataset.selected || '';
                    const warehousesByLaboratory = @json($warehousesByLaboratory);

                    const populateWarehouses = (preferredValue = '') => {
                        if (!laboratorySelect || !warehouseSelect) {
                            return;
                        }

                        const warehouses = warehousesByLaboratory[laboratorySelect.value] || [];
                        warehouseSelect.innerHTML = '<option value="">Selecciona un subalmacen</option>';

                        warehouses.forEach((warehouse) => {
                            const option = document.createElement('option');
                            option.value = warehouse.id;
                            option.textContent = warehouse.name;
                            option.selected = String(warehouse.id) === String(preferredValue);
                            warehouseSelect.appendChild(option);
                        });

                        if (!warehouseSelect.value && warehouses.length > 0) {
                            warehouseSelect.value = warehouses[0].id;
                        }
                    };

                    laboratorySelect?.addEventListener('change', () => populateWarehouses());
                    populateWarehouses(selectedWarehouse);
                });
            </script>
        @endpush
    @endif
</x-admin-layout>
