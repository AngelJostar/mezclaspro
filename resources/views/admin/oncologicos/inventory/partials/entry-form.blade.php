@php
    $inModal = $inModal ?? false;
@endphp
    <form method="POST" action="{{ route('admin.oncologicos.inventory.registrarIngreso') }}"
        data-inventory-entry @if($inModal) data-new-product-form @endif
        data-selected-presentation="{{ old('medicine_presentation_id', request('presentation_id')) }}">
        @csrf

        <input type="hidden" name="laboratory_id" value="{{ $laboratoryId }}">
        <input type="hidden" name="warehouse_id" value="{{ $warehouseId }}">
        <input type="hidden" name="category" value="{{ $category ?? '' }}">

        <script type="application/json" data-inventory-catalogs>@json($catalogs)</script>
        <div class="{{ $inModal ? 'product-modal-body' : 'bg-white rounded-lg shadow p-6' }}">
        <div data-product-errors role="alert" tabindex="-1" class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-red-800" hidden></div>
        <fieldset data-product-fields class="min-w-0 space-y-6">
        <div class="bg-blue-50 border border-blue-200 text-blue-800 rounded p-3 text-sm">
            Si el lote ya existe para la misma presentación, se sumarán los frascos al inventario existente.
            Si el lote ya está registrado en otra presentación, el sistema no permitirá guardarlo.
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label for="catalog-select" class="block text-sm font-medium text-gray-700 mb-1">
                    Medicamento
                </label>

                <select id="catalog-select" class="w-full rounded border-gray-300">
                    <option value="">Seleccionar...</option>

                    @foreach ($catalogs as $catalogRows)
                        @php
                            $catalog = $catalogRows->first();
                        @endphp

                        <option value="{{ $catalog->catalog_id }}">
                            {{ $catalog->denominacion }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-barcode-field id="inventory_barcode" />
                <p class="barcode-status" data-barcode-match role="status" aria-live="polite"></p>
            </div>
            <div class="md:col-span-2">
                <label for="presentation-select" class="block text-sm font-medium text-gray-700 mb-1">
                    Presentación
                </label>

                <select id="presentation-select" name="medicine_presentation_id"
                    class="w-full rounded border-gray-300" required>
                    <option value="">Seleccionar...</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Lote
                </label>

                <input type="text" name="lote" value="{{ old('lote') }}"
                    class="w-full rounded border-gray-300" required>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Caducidad
                </label>

                <input type="date" name="caducidad" value="{{ old('caducidad') }}"
                    class="w-full rounded border-gray-300" required>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Frascos ingresados
                </label>

                <input type="number" step="1" min="1" name="frascos_ingresados" id="frascos-input"
                    value="{{ old('frascos_ingresados') }}"
                    class="w-full rounded border-gray-300" required>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Contenido por frasco
                </label>

                <input type="text" id="contenido-por-frasco"
                    class="w-full rounded border-gray-200 bg-gray-100" readonly>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Total de unidades
                </label>

                <input type="text" id="contenido-total"
                    class="w-full rounded border-gray-200 bg-gray-100" readonly>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">
                Fecha ingreso
            </label>

            <input type="date" name="fecha_ingreso"
                value="{{ old('fecha_ingreso', now()->format('Y-m-d')) }}"
                class="w-full rounded border-gray-300">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="min-w-0">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Número de factura
                </label>

                <input type="text" name="numero_factura" value="{{ old('numero_factura') }}"
                    class="w-full rounded border-gray-300">
            </div>

            <div class="min-w-0">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    Notas
                </label>

                <textarea name="notes" rows="3" class="w-full rounded border-gray-300">{{ old('notes') }}</textarea>
            </div>
        </div>

        </fieldset>
        </div>
        <div class="{{ $inModal ? 'product-modal-footer' : 'flex justify-end gap-3 mt-4' }}">
            @if($inModal)
                <button type="button" data-close-product class="rounded border border-gray-300 px-5 py-2">Cancelar</button>
            @endif
            <button type="submit" data-save-product class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-6 rounded">
                <span>Registrar ingreso</span>
            </button>
        </div>
    </form>
