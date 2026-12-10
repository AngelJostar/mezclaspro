<x-admin-layout>
    <div class="mt-2 mb-4">
        <h1 class="text-2xl font-medium text-gray-800">Editar medicamento</h1>
    </div>

    <form action="{{ route('admin.nutricionales.medicines.update', $medicine) }}" method="POST"
        class="bg-white rounded-lg p-6 shadow-lg lg:w-[70rem] mx-auto">
        @csrf
        @method('PUT')

        <x-validation-errors class="mb-4" />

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
            <button type="button" id="add-presentation"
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

        <div id="presentations-container" class="space-y-4">
            @foreach ($oldPresentations as $index => $presentation)
                <div class="presentation-item border rounded-lg p-4 bg-gray-50">
                    @if (!empty($presentation['id']))
                        <input type="hidden" name="presentations[{{ $index }}][id]" value="{{ $presentation['id'] }}">
                    @endif
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="font-semibold text-gray-700">Presentación #{{ $index + 1 }}</h3>
                        <button type="button"
                            class="remove-presentation text-red-600 hover:text-red-800 font-semibold">
                            Eliminar
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <x-label class="mb-2">
                                Denominación comercial
                            </x-label>
                            <x-input name="presentations[{{ $index }}][denominacion_comercial]"
                                value="{{ $presentation['denominacion_comercial'] ?? '' }}" class="w-full"
                                placeholder="Ej. AA-ven 10%" />
                        </div>

                        <div>
                            <x-label class="mb-2">
                                Fabricante
                            </x-label>
                            <x-input name="presentations[{{ $index }}][fabricante]"
                                value="{{ $presentation['fabricante'] ?? '' }}" class="w-full"
                                placeholder="Ej. Prodifem" />
                        </div>


                        <div>
                            <x-label class="mb-2" for="barcode-{{ $index }}">Código de barras</x-label>
                            <x-input type="text" id="barcode-{{ $index }}" name="presentations[{{ $index }}][barcode]"
                                value="{{ $presentation['barcode'] ?? '' }}" maxlength="100" autocomplete="off" class="w-full" />
                        </div>

                        <div>
                            <x-label class="mb-2">
                                Presentación
                            </x-label>
                            <x-input name="presentations[{{ $index }}][presentacion]"
                                value="{{ $presentation['presentacion'] ?? '' }}" class="w-full"
                                placeholder="Ej. Frasco 250 ml" />
                        </div>

                        <div>
                            <x-label class="mb-2">
                                ML por presentación
                            </x-label>
                            <x-input type="number" step="0.01" min="0"
                                name="presentations[{{ $index }}][presentacion_ml]"
                                value="{{ $presentation['presentacion_ml'] ?? '' }}" class="w-full"
                                placeholder="Ej. 250" />
                        </div>

                        <div>
                            <x-label class="mb-2">
                                Disponible
                            </x-label>
                            <x-select class="w-full" name="presentations[{{ $index }}][is_available]">
                                <option value="1"
                                    {{ ($presentation['is_available'] ?? 1) == 1 ? 'selected' : '' }}>Sí</option>
                                <option value="0"
                                    {{ ($presentation['is_available'] ?? 1) == 0 ? 'selected' : '' }}>No</option>
                            </x-select>
                        </div>
                        <div>
                            <x-label class="mb-2">Estabilidad reconstituido (horas)</x-label>
                            <x-input type="number" min="1" max="8760"
                                name="presentations[{{ $index }}][stability_hours]"
                                value="{{ $presentation['stability_hours'] ?? '' }}" class="w-full"
                                placeholder="Ej. 24" />
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex justify-end mt-6">
            <x-button>
                Actualizar medicamento
            </x-button>
        </div>
    </form>

    <section class="mt-6 rounded-lg border border-red-200 bg-red-50 p-5 shadow-sm lg:w-[70rem] mx-auto">
        <h2 class="text-lg font-semibold text-red-800">Eliminar medicamento definitivamente</h2>
        @if ($deletionBlockers === [])
            <p class="mt-2 text-sm text-red-700">
                Esta acción eliminará el medicamento, todas sus presentaciones y su campo de la solicitud nutricional. No se puede deshacer.
            </p>
            <form id="delete-medicine-form" class="mt-4"
                action="{{ route('admin.nutricionales.medicines.destroy', $medicine) }}" method="POST">
                @csrf
                @method('DELETE')
                <input type="hidden" name="confirmation" id="delete-medicine-confirmation">
                <button type="button" id="delete-medicine-button"
                    class="inline-flex items-center gap-2 rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus:ring-4 focus:ring-red-300">
                    <i class="fa-solid fa-trash" aria-hidden="true"></i>
                    Eliminar medicamento
                </button>
            </form>
        @else
            <p class="mt-2 text-sm text-red-700">
                No puede eliminarse porque tiene {{ implode(', ', $deletionBlockers) }}. Puedes marcarlo como inactivo para conservar el historial.
            </p>
        @endif
    </section>

    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const container = document.getElementById('presentations-container');
                const addBtn = document.getElementById('add-presentation');

                function updateTitles() {
                    const items = container.querySelectorAll('.presentation-item');
                    items.forEach((item, index) => {
                        const title = item.querySelector('h3');
                        if (title) {
                            title.textContent = `Presentación #${index + 1}`;
                        }
                    });
                }

                function bindRemoveButtons() {
                    const buttons = container.querySelectorAll('.remove-presentation');
                    buttons.forEach(button => {
                        button.onclick = function() {
                            const items = container.querySelectorAll('.presentation-item');
                            if (items.length === 1) {
                                Swal.fire({
                                    icon: 'info',
                                    title: 'Mínimo requerido',
                                    text: 'Debes capturar al menos una presentación.'
                                });
                                return;
                            }

                            this.closest('.presentation-item').remove();
                            updateTitles();
                        };
                    });
                }

                addBtn.addEventListener('click', function() {
                    const index = container.querySelectorAll('.presentation-item').length;

                    const html = `
                        <div class="presentation-item border rounded-lg p-4 bg-gray-50">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="font-semibold text-gray-700">Presentación #${index + 1}</h3>
                                <button type="button"
                                    class="remove-presentation text-red-600 hover:text-red-800 font-semibold">
                                    Eliminar
                                </button>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        Denominación comercial
                                    </label>
                                    <input
                                        name="presentations[${index}][denominacion_comercial]"
                                        class="w-full rounded border-gray-300"
                                        placeholder="Ej. AA-ven 10%" />
                                </div>

                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        Fabricante
                                    </label>
                                    <input
                                        name="presentations[${index}][fabricante]"
                                        class="w-full rounded border-gray-300"
                                        placeholder="Ej. Prodifem" />
                                </div>
                                <div>
                                    <label for="barcode-${index}" class="block mb-2 text-sm font-medium text-gray-700">Código de barras</label>
                                    <input type="text" id="barcode-${index}" name="presentations[${index}][barcode]"
                                        maxlength="100" autocomplete="off" class="w-full rounded border-gray-300" />
                                </div>
                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        Presentación
                                    </label>
                                    <input
                                        name="presentations[${index}][presentacion]"
                                        class="w-full rounded border-gray-300"
                                        placeholder="Ej. Frasco 250 ml" />
                                </div>

                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        ML por presentación
                                    </label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        name="presentations[${index}][presentacion_ml]"
                                        class="w-full rounded border-gray-300"
                                        placeholder="Ej. 250" />
                                </div>

                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        Disponible
                                    </label>
                                    <select class="w-full rounded border-gray-300" name="presentations[${index}][is_available]">
                                        <option value="1" selected>Sí</option>
                                        <option value="0">No</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block mb-2 text-sm font-medium text-gray-700">
                                        Estabilidad reconstituido (horas)
                                    </label>
                                    <input type="number" min="1" max="8760"
                                        name="presentations[${index}][stability_hours]"
                                        class="w-full rounded border-gray-300"
                                        placeholder="Ej. 24" />
                                </div>
                            </div>
                        </div>
                    `;

                    container.insertAdjacentHTML('beforeend', html);
                    bindRemoveButtons();
                    updateTitles();
                });

                bindRemoveButtons();
                updateTitles();

                const deleteButton = document.getElementById('delete-medicine-button');
                if (deleteButton) {
                    const expectedName = @json($medicine->denominacion_generica);
                    deleteButton.addEventListener('click', async function() {
                        const escapedName = expectedName.replace(/[&<>'"]/g, character => ({
                            '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;'
                        })[character]);
                        const result = await Swal.fire({
                            icon: 'warning',
                            title: 'Eliminar medicamento definitivamente',
                            html: `Para confirmar, escribe exactamente:<br><strong>${escapedName}</strong>`,
                            input: 'text',
                            inputAttributes: { autocomplete: 'off' },
                            showCancelButton: true,
                            confirmButtonText: 'Eliminar definitivamente',
                            cancelButtonText: 'Cancelar',
                            confirmButtonColor: '#b91c1c',
                            preConfirm: value => {
                                if (value !== expectedName) {
                                    Swal.showValidationMessage('La denominación no coincide.');
                                    return false;
                                }
                                return value;
                            }
                        });

                        if (result.isConfirmed) {
                            document.getElementById('delete-medicine-confirmation').value = result.value;
                            document.getElementById('delete-medicine-form').submit();
                        }
                    });
                }
            });
        </script>
    @endpush
</x-admin-layout>
