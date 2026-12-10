@php
    $inModal = $inModal ?? false;
@endphp
        <form method="POST" action="{{ route('admin.oncologicos.medicines.catalog.update', $medicamento) }}" data-product-editor="oncology" @if($inModal) data-product-editor-form @endif
            data-modal-title="Editar medicamento {{ $medicamento->catalog_category === 'antibioticos' ? 'antibiótico' : 'oncológico' }}"
            data-modal-description="{{ $medicamento->denominacion }}"
            data-selected-presentation="{{ request('presentation_id') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="return_category" value="{{ request('return_category') }}">
            <div class="{{ $inModal ? 'product-modal-body' : 'rounded-lg bg-white p-6 shadow' }}">
            <div data-product-errors role="alert" tabindex="-1" class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-red-800" hidden></div>
            <x-validation-errors class="mb-4" />
            <fieldset data-product-fields class="min-w-0 space-y-6">
            <section class="grid gap-4 md:grid-cols-2">
                <div><x-label>Denominacion generica</x-label><x-input class="mt-1 w-full" name="denominacion" value="{{ old('denominacion', $medicamento->denominacion) }}" required /></div>
                <div class="grid grid-cols-2 gap-3"><label class="text-sm">Conc. minima<x-input class="mt-1 w-full" type="number" step=".01" min="0" name="conc_min" value="{{ old('conc_min', $medicamento->conc_min) }}" /></label><label class="text-sm">Conc. maxima<x-input class="mt-1 w-full" type="number" step=".01" min="0" name="conc_max" value="{{ old('conc_max', $medicamento->conc_max) }}" /></label></div>
                <label class="text-sm"><input type="hidden" name="requires_infusor" value="0"><input type="checkbox" name="requires_infusor" value="1" @checked(old('requires_infusor', $medicamento->requires_infusor))> Requiere infusor</label>
            </section>
            <section class="grid gap-5 md:grid-cols-2">
                <div><p class="mb-2 text-sm font-semibold">Diluyentes permitidos</p><div class="max-h-40 space-y-1 overflow-auto rounded border p-3">@foreach($diluents as $diluent)<label class="block text-sm"><input type="checkbox" name="diluents[]" value="{{ $diluent->id }}" @checked(in_array($diluent->id, old('diluents', $selectedDiluents)))> {{ $diluent->denominacion_generica }}</label>@endforeach</div></div>
                <div><p class="mb-2 text-sm font-semibold">Vias de administracion</p><div class="max-h-40 space-y-1 overflow-auto rounded border p-3">@foreach($routes as $route)<label class="block text-sm"><input type="checkbox" name="routes[]" value="{{ $route->id }}" @checked(in_array($route->id, old('routes', $selectedRoutes)))> {{ $route->name }}</label>@endforeach</div></div>
            </section>
            @php
                $presentations = old('presentations', $medicamento->presentations->map(fn ($presentation) => $presentation->only(['id', 'presentacion', 'marca', 'fabricante', 'barcode', 'contenido_valor', 'contenido_unidad', 'cantidad_medicamento', 'volumen_diluyente', 'precio_frasco', 'stability_hours', 'is_available']))->values()->all());
            @endphp
            <section><div class="mb-3 flex justify-between"><h2 class="text-lg font-semibold">Presentaciones</h2><button type="button" data-editor-add-presentation class="rounded bg-blue-900 px-3 py-2 text-sm font-semibold text-white">Agregar presentacion</button></div><div data-editor-presentation-rows class="space-y-4"></div></section>
            <script type="application/json" data-editor-presentations>@json($presentations)</script>
    <template data-editor-presentation-template>
        <div class="presentation-row rounded border bg-gray-50 p-4">
            <div class="mb-3 flex justify-between"><strong class="title">Presentacion</strong><button type="button" class="remove text-sm font-semibold text-red-600">Eliminar</button></div>
            <input type="hidden" data-field="id">
            <div class="grid gap-3 md:grid-cols-3">
                <label class="text-sm">Presentacion<input required class="mt-1 w-full rounded border-gray-300" data-field="presentacion"></label>
                <label class="text-sm">Marca<input class="mt-1 w-full rounded border-gray-300" data-field="marca"></label>
                <label class="text-sm">Fabricante<input class="mt-1 w-full rounded border-gray-300" data-field="fabricante"></label>
                <x-barcode-field id="edit-presentation-barcode" name="" data-field="barcode" />
                <label class="text-sm">Contenido<input required type="number" step=".0001" min="0" class="mt-1 w-full rounded border-gray-300" data-field="contenido_valor"></label>
                <label class="text-sm">Unidad<select class="mt-1 w-full rounded border-gray-300" data-field="contenido_unidad"><option>mg</option><option>g</option><option>ml</option><option>UI</option><option>smg</option></select></label>
                <label class="text-sm">Medicamento (mg)<input type="number" step=".0001" min="0" class="mt-1 w-full rounded border-gray-300" data-field="cantidad_medicamento"></label>
                <label class="text-sm">Volumen (mL)<input type="number" step=".0001" min="0" class="mt-1 w-full rounded border-gray-300" data-field="volumen_diluyente"></label>
                <label class="text-sm">Precio por frasco<input type="number" step=".0001" min="0" class="mt-1 w-full rounded border-gray-300" data-field="precio_frasco"></label>
                <label class="text-sm">Estabilidad reconstituido (horas)<input type="number" min="1" max="8760" class="mt-1 w-full rounded border-gray-300" data-field="stability_hours"></label>
                <label class="text-sm"><input type="hidden" data-field="is_available" value="0"><input type="checkbox" data-field="is_available" value="1"> Disponible</label>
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
