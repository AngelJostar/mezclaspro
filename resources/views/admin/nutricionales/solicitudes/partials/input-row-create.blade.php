@php
    $fieldName = 'i_' . $input->input_id . '_' . $input->unidad;
    $oldValue = old($fieldName);
    $offersMl = \App\Services\NutritionComponentQuantity::offersMilliliters(
        (int) $input->input_id, (int) $input->category_id, (string) $input->unidad, (float) $input->mult, (float) $input->div
    );

    $presentations = $input->presentations_disponibles ?? collect();
    $presentation = null;

    if ($input->presentation_precargada_id ?? null) {
        $presentation = $presentations->firstWhere('id', $input->presentation_precargada_id);
    }

    if (!$presentation && $presentations->count() > 0) {
        $presentation = $presentations->first();
    }

    // Los nombres extensos necesitan toda la tarjeta para no reducir el campo de cantidad.
    $stackQuantity = mb_strlen(trim((string) $input->description)) > 48;
@endphp

<div data-nutrition-component
    data-npt-field
    data-tipo-input="{{ $input->tipo_input ?: 'ambos' }}"
    data-input-id="{{ $input->input_id }}"
    data-category-id="{{ $input->category_id }}"
    data-mult="{{ $input->mult }}"
    data-div="{{ $input->div }}"
    @if ($layoutSortable ?? false) data-layout-card @endif>
    <div class="mb-4 flex flex-col gap-2 w-full border rounded-lg p-3 bg-gray-50">
        @if ($layoutSortable ?? false)
            <div data-drag-handle class="hidden items-center justify-between rounded-md bg-emerald-100 px-3 py-2 text-xs font-semibold text-emerald-800">
                <span><i class="fa-solid fa-grip-vertical mr-2"></i>Arrastra y suelta arriba o abajo de otra tarjeta</span>
                <span>{{ $layoutCategoryLabel ?? 'Campo nutricional' }}</span>
            </div>
        @endif
        <div class="flex flex-wrap items-end gap-x-2 gap-y-2 w-full">
            <x-label @class([
                'min-w-0 whitespace-normal break-words font-bold leading-tight',
                'w-full basis-full' => $stackQuantity,
                'flex-[1_1_18rem]' => !$stackQuantity,
            ])>
                {{ $input->description }}:
            </x-label>

            <div @class([
                'flex min-w-[14rem] items-center',
                'w-full basis-full' => $stackQuantity,
                'flex-[1_1_14rem]' => !$stackQuantity,
            ])>
                <x-input-solicitud type="number" class="min-w-0 w-full" value="{{ $oldValue }}" name="{{ $fieldName }}"
                    id="{{ $fieldName }}" step="0.0001" min="0" max="1000000" placeholder="" />

                @if ($offersMl)
                    <select name="nutrition_capture_unit[{{ $input->input_id }}]" data-nutrition-capture-unit
                        aria-label="Unidad de captura de {{ $input->description }}"
                        class="shrink-0 rounded-md border-gray-300 py-1 pl-2 pr-8 text-sm">
                        <option value="catalog" data-original-unidad="{{ $input->unidad }}"
                            @class(['unidad-span' => in_array($input->category_id, [1, 2, 3]), 'unidad-span-electrolitos' => $input->category_id == 4])
                            @selected(old('nutrition_capture_unit.'.$input->input_id) !== 'ml')>{{ $input->unidad }}</option>
                        <option value="ml" @selected(old('nutrition_capture_unit.'.$input->input_id) === 'ml')>mL</option>
                    </select>
                @else
                <input type="hidden" name="nutrition_capture_unit[{{ $input->input_id }}]" value="catalog">
                <span
                    @if ($input->category_id == 4) data-original-unidad="{{ $input->unidad }}" class="unidad-span-electrolitos inline-flex shrink-0 whitespace-nowrap"
                    @elseif(in_array($input->category_id, [1, 2, 3]))
                        data-original-unidad="{{ $input->unidad }}" class="unidad-span inline-flex shrink-0 whitespace-nowrap"
                    @else class="inline-flex shrink-0 whitespace-nowrap" @endif>
                    {{ $input->unidad }}
                </span>
                @endif
            </div>
        </div>
        @error($fieldName)<p class="text-sm text-red-700">{{ $message }}</p>@enderror

        @hasanyrole('Admin|Super Admin')
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Presentación de referencia</label>
                <input type="text" class="w-full rounded border-gray-300 bg-gray-100"
                    value="{{ $presentation?->denominacion_comercial ?? 'Sin presentación activa' }}" readonly>
                <p class="mt-1 text-xs text-gray-500">El lote y la caducidad se asignan al aprobar la mezcla.</p>
            </div>
        @endhasanyrole
    </div>
</div>
