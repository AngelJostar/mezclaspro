@php
    $inModal = $inModal ?? false;
@endphp
    <form action="{{ route('admin.nutricionales.medicines.update', $medicine) }}" method="POST"
        data-product-editor="nutrition" @if($inModal) data-product-editor-form @endif
        data-modal-title="Editar medicamento nutricional" data-modal-description="{{ $medicine->denominacion_generica }}"
        data-selected-presentation="{{ request('presentation_id') }}">
        @csrf
        @method('PUT')

        <input type="hidden" name="return_category" value="{{ request('return_category') }}">
        <div class="{{ $inModal ? 'product-modal-body' : 'bg-white rounded-lg p-6 shadow-lg mx-auto' }}">
        <div data-product-errors role="alert" tabindex="-1" class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-red-800" hidden></div>
        <x-validation-errors class="mb-4" />
        <fieldset data-product-fields class="min-w-0">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="mb-4">
                <x-label class="mb-2">
                    Denominación genérica
                </x-label>
                <x-input value="{{ old('denominacion_generica', $medicine->denominacion_generica) }}"
                    name="denominacion_generica" class="w-full"
                    placeholder="Escriba la denominación genérica del medicamento" />
            </div>

            <div class="mb-4">
                <x-label class="mb-2">
                    Categoría
                </x-label>
                <x-select class="w-full" name="category_id">
                    <option value="">Seleccione una categoría</option>
                    @foreach ($categories as $category)
                        <option @selected(old('category_id', $medicine->category_id) == $category->id) value="{{ $category->id }}">
                            {{ $category->name }}
                        </option>
                    @endforeach
                </x-select>
            </div>

            @include('admin.nutricionales.medicines._request-field', ['medicine' => $medicine])

            <div class="mb-4">
                <x-label class="mb-2">
                    Osmolaridad
                </x-label>
                <x-input type="number" step="0.001" min="0"
                    value="{{ old('osmolaridad', $medicine->osmolaridad) }}" name="osmolaridad" class="w-full"
                    placeholder="Escriba la osmolaridad" />
            </div>

            <div class="mb-4">
                <x-label class="mb-2">
                    Calorías (kcal/mL)
                </x-label>
                <x-input type="number" step="0.0001" min="0"
                    value="{{ old('calorias', $medicine->calorias) }}" name="calorias" class="w-full"
                    placeholder="Escriba las calorías" />
            </div>

            <div class="mb-4">
                <x-label class="mb-2">Densidad (g/mL)</x-label>
                <x-input type="number" step="0.0001" min="0.0001" max="100"
                    value="{{ old('densidad', $medicine->densidad) }}" name="densidad" class="w-full"
                    placeholder="Escriba la densidad" />
            </div>

            <div class="mb-4">
                <x-label class="mb-2">
                    Activo
                </x-label>
                <x-select class="w-full" name="is_active">
                    <option value="1" {{ old('is_active', $medicine->is_active ? 1 : 0) == 1 ? 'selected' : '' }}>
                        Sí</option>
                    <option value="0" {{ old('is_active', $medicine->is_active ? 1 : 0) == 0 ? 'selected' : '' }}>
                        No</option>
                </x-select>
            </div>
        </div>

        <hr class="my-6">

        <div class="flex items-center justify-between mb-4">
            <h2 class="text-xl font-semibold text-gray-800">Presentaciones comerciales</h2>
            <button type="button" data-editor-add-presentation
                class="text-white bg-azul-prodifem hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300 font-medium rounded-full text-sm px-5 py-2.5 text-center">
                <i class="fa-solid fa-plus pr-1"></i> Agregar presentación
            </button>
        </div>

        @php
            $oldPresentations = old('presentations');

            if (!$oldPresentations) {
                $oldPresentations = $medicine->presentations
                    ->map(function ($presentation) {
                        return [
                            'id' => $presentation->id,
                            'denominacion_comercial' => $presentation->denominacion_comercial,
                            'fabricante' => $presentation->fabricante,
                            'barcode' => $presentation->barcode,
                            'presentacion' => $presentation->presentacion,
                            'presentacion_ml' => $presentation->presentacion_ml,
                            'stability_hours' => $presentation->stability_hours,
                            'is_available' => $presentation->is_available ? 1 : 0,
                        ];
                    })
                    ->toArray();
            }

            if (empty($oldPresentations)) {
                $oldPresentations = [
                    [
                        'denominacion_comercial' => '',
                        'fabricante' => '',
                        'presentacion' => '',
                        'presentacion_ml' => '',
                        'stability_hours' => '',
                        'is_available' => 1,
                    ],
                ];
            }
        @endphp

        <div data-editor-presentation-rows class="space-y-4"></div>
        <script type="application/json" data-editor-presentations>@json($oldPresentations)</script>
        <template data-editor-presentation-template>
            <div class="presentation-row border rounded-lg p-4 bg-gray-50">
                <input type="hidden" data-field="id">
                <div class="flex justify-between items-center mb-4"><h3 class="title font-semibold text-gray-700">Presentación</h3><button type="button" class="remove text-red-600 font-semibold">Eliminar</button></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="text-sm">Denominación comercial<input required class="mt-1 w-full rounded border-gray-300" data-field="denominacion_comercial" placeholder="Ej. AA-ven 10%"></label>
                    <label class="text-sm">Fabricante<input class="mt-1 w-full rounded border-gray-300" data-field="fabricante" placeholder="Ej. Prodifem"></label>
                    <x-barcode-field id="edit-presentation-barcode" name="" data-field="barcode" />
                    <label class="text-sm">Presentación<input required class="mt-1 w-full rounded border-gray-300" data-field="presentacion" placeholder="Ej. Frasco 250 ml"></label>
                    <label class="text-sm">ML por presentación<input type="number" step="0.01" min="0" class="mt-1 w-full rounded border-gray-300" data-field="presentacion_ml" placeholder="Ej. 250"></label>
                    <label class="text-sm">Disponible<select class="mt-1 w-full rounded border-gray-300" data-field="is_available"><option value="1">Sí</option><option value="0">No</option></select></label>
                    <label class="text-sm">Estabilidad reconstituido (horas)<input type="number" min="1" max="8760" class="mt-1 w-full rounded border-gray-300" data-field="stability_hours" placeholder="Ej. 24"></label>
                </div>
            </div>
        </template>
        </fieldset>
        </div>
        <div class="{{ $inModal ? 'product-modal-footer' : 'flex justify-end gap-3 mt-4' }}">
            @if($inModal)<button type="button" data-close-product class="rounded border border-gray-300 px-5 py-2">Cancelar</button>@endif
            <button type="submit" data-save-product class="rounded bg-azul-prodifem px-5 py-2 font-semibold text-white"><span>Guardar cambios</span></button>
        </div>
    </form>
