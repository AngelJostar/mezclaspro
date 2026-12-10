<x-admin-layout>
    @php
        $inventoryTypeLabel = match ($category ?? '') {
            'oncologicos' => 'oncológico',
            'antibioticos' => 'de antibióticos',
            default => 'de medicamentos',
        };
    @endphp

    <div class="mt-2 mb-4 flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-medium text-gray-800">
                Agregar producto al inventario {{ $inventoryTypeLabel }}
            </h1>

            <div class="text-sm text-gray-600 mt-1">
                Central de mezclas:
                <span class="font-semibold text-gray-800">
                    {{ $laboratory->nombre }}
                </span>
                <span class="mx-1 text-gray-300">|</span>
                Almacén: <span class="font-semibold text-gray-800">{{ $warehouse->name }}</span>
            </div>
        </div>

        <a href="{{ route('admin.oncologicos.inventory.index', ['laboratory_id' => $laboratoryId, 'warehouse_id' => $warehouseId, 'category' => $category ?? '']) }}"
            class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold py-2 px-4 rounded">
            Volver
        </a>
    </div>

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 rounded p-3 mb-4">
            {{ $errors->first() }}
        </div>
    @endif

    @include('admin.oncologicos.inventory.partials.entry-form')
</x-admin-layout>
