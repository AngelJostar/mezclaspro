@php
    require_once app_path('Helpers/helpers.php');

    $aguaCalculada = 0.0;

    foreach ($inputs as $inputCalc) {
        if ($inputCalc->category_id == 7) {
            $aguaCalculada = (float) renderInputMLSection($inputCalc->input_id, $inputs_solicitud);
        }
    }

    $volumenTotalFinal = $solicitud->solicitud_detail->volumen_total_final;

    $bolsaSeleccionada = $inputs
        ->filter(function ($input) use ($volumenTotalFinal) {
            $presentations = $input->presentations_disponibles ?? collect();

            return $input->category_id == 6 &&
                $presentations->contains(function ($presentation) use ($volumenTotalFinal) {
                    return (float) $presentation->presentacion_ml >= (float) $volumenTotalFinal;
                });
        })
        ->sortBy(function ($input) {
            $presentations = $input->presentations_disponibles ?? collect();
            return optional($presentations->first())->presentacion_ml ?? 999999;
        })
        ->first();

    $bolsaSeleccionadaId = $bolsaSeleccionada ? $bolsaSeleccionada->input_id : null;

    $bolsaEvaSolicitud = collect($inputs_solicitud)->first(function ($item) {
        return optional($item->input)->category_id == 6;
    });

    if ($bolsaEvaSolicitud) {
        $bolsaSeleccionadaId = $bolsaEvaSolicitud->input_id;
    }

    $originalCaptures = collect($inputs_solicitud)->keyBy('input_id');
    $renderInputRow = function ($input) use ($inputs_solicitud, $originalCaptures) {
        $inputValue = old('i_' . $input->input_id, renderInputSection($input->input_id, $inputs_solicitud));
        $hasData = $inputValue !== null && $inputValue !== '';

        $presentations = $input->presentations_disponibles ?? collect();

        $presentation = null;

        if ($input->presentation_precargada_id ?? null) {
            $presentation = $presentations->firstWhere('id', $input->presentation_precargada_id);
        }

        if (!$presentation && ($input->presentation_activa_id ?? null)) {
            $presentation = $presentations->firstWhere('id', $input->presentation_activa_id);
        }

        if (!$presentation && $presentations->count() > 0) {
            $presentation = $presentations->first();
        }

        $loteValue = old(
            'l_' . $input->input_id,
            $input->lote_precargado ?? renderLoteSection($input->input_id, $inputs_solicitud),
        );

        $caducidadValue = old(
            'c_' . $input->input_id,
            $input->caducidad_precargada ?? renderCaducidadSection($input->input_id, $inputs_solicitud),
        );

        if ($caducidadValue) {
            try {
                $caducidadValue = \Carbon\Carbon::parse($caducidadValue)->format('Y-m-d');
            } catch (\Throwable $e) {
                $caducidadValue = '';
            }
        }

        return [
            'inputValue' => $inputValue,
            'originalCapture' => $originalCaptures->get($input->input_id),
            'hasData' => $hasData,
            'presentation' => $presentation,
            'presentationId' => old('p_' . $input->input_id, $presentation?->id),
            'loteValue' => $loteValue,
            'caducidadValue' => $caducidadValue,
        ];
    };

    $secciones = [
        'AMINOÁCIDOS' => [1, 8],
        'CARBOHIDRATOS' => [2],
        'LÍPIDOS' => [3],
        'ELECTROLITOS' => [4],
        'ADITIVOS' => [5],
    ];

    $estadoSolicitud = str_replace('-', '_', mb_strtolower(trim((string) ($solicitud->estado ?? 'pendiente'))));
    $isPendingApproval = $estadoSolicitud === 'pendiente';
    $isApprovalMode = request()->boolean('approval') || $isPendingApproval;
    $returnTo = old('return_to', request('return_to', ''));
    $closeHref = $returnTo !== '' ? $returnTo : route('admin.nutricionales.solicitudes.index');
    $formTitle = $isApprovalMode
        ? 'Aprobación de mezcla #'.$solicitud->id
        : 'SOLICITUD DE NUTRICIÓN PARENTERAL';
    $calculationPreview = session('nutrition_calculation_preview', []);
    $displayOverfill = $calculationPreview['sobrellenado_ml']
        ?? old('sobrellenado_ml', $solicitud->solicitud_detail->sobrellenado_ml);
    $displayTotalVolume = $calculationPreview['volumen_total']
        ?? old('volumen_total', $solicitud->solicitud_detail->volumen_total);
    $displayCalculatedVolume = $calculationPreview['suma_volumen']
        ?? $solicitud->solicitud_detail->suma_volumen;
    $displayFinalVolume = $calculationPreview['volumen_total_final']
        ?? $solicitud->solicitud_detail->volumen_total_final;
@endphp

<x-admin-layout>
    @include('admin.solicitudes.quotations.request-reference')
    <div class="flex flex-col items-center">
        <div class="mt-2 mb-4 flex w-full flex-wrap items-center gap-4">
            <h1 data-workflow-heading class="mixture-workflow-heading">
                {{ $isApprovalMode ? 'Aprobación' : 'Nutrición parenteral' }} | {{ \App\Support\MixtureWorkflowContext::label($solicitud->id, $solicitud->hospital) }}
            </h1>
            <div data-workflow-approval-actions class="ml-auto flex flex-wrap items-center justify-end gap-3">
                @if ($isApprovalMode && $isPendingApproval)
                    <x-button form="solicitudForm" type="submit" class="bg-blue-600 hover:bg-blue-700"
                        onclick="document.getElementById('accion_input').value = 'actualizar'">
                        GUARDAR CAMBIOS
                    </x-button>
                    <x-button form="solicitudForm" type="button" class="bg-green-600 hover:bg-green-700"
                        onclick="updateAccion('aprobar')">
                        APROBAR MEZCLA
                    </x-button>
                    <x-button type="button" class="bg-orange-400 hover:bg-orange-500"
                        data-adjustment-proposal-open>AJUSTAR MEZCLA</x-button>
                    <x-button form="solicitudForm" type="button" formnovalidate class="bg-red-600 hover:bg-red-700 focus:bg-red-700 active:bg-red-800 focus:ring-red-500"
                        onclick="updateAccion('rechazar')">
                        RECHAZAR MEZCLA
                    </x-button>
                @endif
                <a href="{{ $closeHref }}"
                    data-workflow-popup-close
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md border-2 border-red-600 text-2xl font-semibold leading-none text-red-600 transition hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-red-500"
                    title="Cerrar formato de solicitud"
                    aria-label="Cerrar formato de solicitud">
                    <span aria-hidden="true">&times;</span>
                </a>
            </div>
        </div>

        @if ($errors->any())
            <div class="mb-4 rounded bg-red-100 p-4 text-red-700 w-full">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li class="whitespace-pre-line">{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="w-full mb-6 text-sm text-gray-700 bg-gray-50 border rounded p-4">
            @if ($displayOverfill !== null && $displayOverfill !== '')
                <p>Sobrellenado ingresado: <strong>{{ $displayOverfill }} mL</strong></p>
            @else
                <p>El usuario no ingresó sobrellenado.</p>
            @endif

            @if ($displayTotalVolume !== null && $displayTotalVolume !== '')
                <p>Volumen total ingresado: <strong>{{ $displayTotalVolume }} mL</strong></p>
                <p>Suma de elementos en mL:
                    <strong>{{ number_format((float) $displayCalculatedVolume, 3, '.', '') }}</strong>
                </p>

                @if ((float) $displayTotalVolume < (float) $displayCalculatedVolume)
                    <h2 class="text-red-500 font-bold">
                        El volumen total es menor a la suma calculada. Verifica los valores.
                    </h2>
                @endif

                @if (
                    (float) $displayTotalVolume > 0 &&
                        60 < ($aguaCalculada / (float) $displayTotalVolume) * 100)
                    <h2 class="text-red-500 font-bold">
                        El agua calculada supera el 60% del volumen total. Reajusta el volumen total.
                    </h2>
                @endif
            @else
                <p>El usuario no ingresó volumen total.</p>
            @endif

            <p>Volumen total final:
                <strong>{{ number_format((float) $displayFinalVolume, 2, '.', '') }} mL</strong>
            </p>
        </div>

        <form id="solicitudForm" action="{{ route('admin.nutricionales.solicitudes.update', $solicitud) }}" method="POST"
            autocomplete="off" data-nutrition-request-form
            data-rule-validation-url="{{ route('admin.solicitudes.rules.validate', ['kind' => 'nutricionales']) }}"
            class="bg-white rounded-lg p-6 shadow-lg w-full">

            @csrf
            @method('PUT')
            <input type="hidden" name="return_to" value="{{ $returnTo }}">
            @if (old('approval_popup', request('approval_popup')))
                <input type="hidden" name="approval_popup" value="1">
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-label class="mb-2 font-bold">Paciente Nombre(s):</x-label>
                    <x-input-solicitud
                        value="{{ old('nombre_paciente', $solicitud->solicitud_patient->nombre_paciente) }}"
                        name="nombre_paciente" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Paciente Apellidos:</x-label>
                    <x-input-solicitud
                        value="{{ old('apellidos_paciente', $solicitud->solicitud_patient->apellidos_paciente) }}"
                        name="apellidos_paciente" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Servicio:</x-label>
                    <x-input-solicitud value="{{ old('servicio', $solicitud->solicitud_patient->servicio) }}"
                        name="servicio" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Registro:</x-label>
                    <x-input-solicitud value="{{ old('registro', $solicitud->solicitud_patient->registro) }}"
                        name="registro" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Cama:</x-label>
                    <x-input-solicitud value="{{ old('cama', $solicitud->solicitud_patient->cama) }}" name="cama"
                        class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Piso:</x-label>
                    <x-input-solicitud value="{{ old('piso', $solicitud->solicitud_patient->piso) }}" name="piso"
                        class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Diagnóstico:</x-label>
                    <x-input-solicitud value="{{ old('diagnostico', $solicitud->solicitud_patient->diagnostico) }}"
                        name="diagnostico" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Peso:</x-label>
                    <div class="flex">
                        <x-input-solicitud type="number"
                            value="{{ old('peso', $solicitud->solicitud_patient->peso) }}" step="0.001"
                            name="peso" class="w-full" />
                        <span class="ml-2">Kg</span>
                    </div>
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Sexo:</x-label>
                    <x-select class="w-full" name="sexo">
                        <option value="" disabled>Seleccionar Sexo</option>
                        <option value="Femenino" @selected(old('sexo', $solicitud->solicitud_patient->sexo) == 'Femenino')>Femenino</option>
                        <option value="Masculino" @selected(old('sexo', $solicitud->solicitud_patient->sexo) == 'Masculino')>Masculino</option>
                    </x-select>
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Fecha de nacimiento:</x-label>
                    <x-input-solicitud type="date"
                        value="{{ old('fecha_nacimiento', $solicitud->solicitud_patient->fecha_nacimiento) }}"
                        max="{{ date('Y-m-d') }}" name="fecha_nacimiento" class="w-full"
                        onchange="calcularEdad(this.value)" />
                </div>
            </div>

            <hr class="my-6">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <x-label class="mb-2 font-bold">Vía de administración:</x-label>
                    <x-select class="w-full" name="via_administracion">
                        <option value="Central" @selected(old('via_administracion', $solicitud->solicitud_detail->via_administracion) == 'Central')>Central</option>
                        <option value="Periférica" @selected(old('via_administracion', $solicitud->solicitud_detail->via_administracion) == 'Periférica')>Periférica</option>
                    </x-select>
                </div>

                @php
                    $inputValueVelocidad = old('velocidad_infusion', $solicitud->solicitud_detail->velocidad_infusion);
                    $hasVelocidad = $inputValueVelocidad ? true : false;
                @endphp

                <div>
                    <x-label class="mb-2 font-bold">Tiempo de infusión (h):</x-label>
                    <x-input-solicitud type="number"
                        value="{{ $hasVelocidad ? '' : old('tiempo_infusion_min', $solicitud->solicitud_detail->tiempo_infusion_min) }}"
                        step="0.001" min="0.001" max="1000" name="tiempo_infusion_min" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Velocidad de infusión ml/hr:</x-label>
                    <x-input-solicitud type="number"
                        value="{{ old('velocidad_infusion', $solicitud->solicitud_detail->velocidad_infusion) }}"
                        step="0.001" min="0.001" max="100000" name="velocidad_infusion" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Sobrellenado (mL):</x-label>
                    <x-input-solicitud type="number"
                        value="{{ old('sobrellenado_ml', $solicitud->solicitud_detail->sobrellenado_ml) }}"
                        step="0.0001" name="sobrellenado_ml" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Volumen total (mL):</x-label>
                    <x-input-solicitud type="number"
                        value="{{ old('volumen_total', $solicitud->solicitud_detail->volumen_total) }}"
                        name="volumen_total" step="0.0001" class="w-full" />
                </div>

                <div>
                    @include('admin.nutricionales.solicitudes._npt-selection', ['selectedNpt' => old('npt', $solicitud->solicitud_detail->npt) ?? ''])
                </div>
            </div>

            <hr class="my-6">

            @foreach ($secciones as $titulo => $categorias)
                <h2 class="mb-4 mt-6 font-bold text-lg">{{ $titulo }}</h2>
                <hr class="mb-4">

                @foreach ($inputs as $input)
                    @if (in_array($input->category_id, $categorias))
                        @php
                            $row = $renderInputRow($input);

                            $unidadClass = '';
                            $unidadData = '';

                            if (in_array($input->category_id, [1, 2, 3])) {
                                $unidadClass = 'unidad-span';
                                $unidadData = $input->unidad;
                            } elseif ($input->category_id == 4) {
                                $unidadClass = 'unidad-span-electrolitos';
                                $unidadData = $input->unidad;
                            }
                        @endphp

                        <div data-npt-field data-tipo-input="{{ $input->tipo_input ?: 'ambos' }}"
                            class="mb-4 flex flex-wrap items-end gap-3 w-full {{ $row['hasData'] ? 'bg-yellow-200' : '' }} p-2 rounded">
                            <div class="flex flex-col" style="min-width: 320px; flex: 2 1 320px;">
                                <x-label class="mb-2 whitespace-normal break-words font-bold leading-tight"
                                    style="min-height: 2.5rem; max-width: 100%;">
                                    {{ $input->description }}:
                                </x-label>

                                <div class="flex w-full min-w-0 items-center gap-1">
                                    <x-input-solicitud type="number" class="min-w-0 w-full"
                                        value="{{ $row['inputValue'] }}" name="i_{{ $input->input_id }}"
                                        id="i_{{ $input->input_id }}" step="{{ $row['originalCapture']?->captured_unit === 'mL' ? 'any' : '0.0001' }}" />

                                    <span class="{{ $unidadClass }} inline-flex shrink-0 items-center whitespace-nowrap"
                                        @if ($unidadData !== '') data-original-unidad="{{ $unidadData }}" @endif>
                                        {{ $input->unidad }}
                                    </span>
                                </div>
                                @if ($row['originalCapture']?->captured_unit)
                                    <p class="text-xs text-gray-600">
                                        Captura original del hospital: {{ $row['originalCapture']->captured_quantity }} {{ $row['originalCapture']->captured_unit }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-col" style="min-width: 105px; flex: 0 1 105px;">
                                <x-label class="mb-2 whitespace-nowrap font-bold">ML:</x-label>
                                <p class="flex min-h-6 w-full items-center border-b-2 border-dotted px-2 border-[#6b7280]">
                                    {{ fmt3(renderInputMLSection($input->input_id, $inputs_solicitud)) }}
                                </p>
                            </div>

                            <div class="flex flex-col" style="min-width: 135px; flex: 0 1 135px;">
                                <x-label class="mb-2 whitespace-nowrap font-bold">Sobrellenado:</x-label>
                                <p class="flex min-h-6 w-full items-center border-b-2 border-dotted px-2 border-[#6b7280]">
                                    {{ fmt3(renderInputMLSobrellenadoSection($input->input_id, $inputs_solicitud)) }}
                                </p>
                            </div>

                            @include('admin.nutricionales.solicitudes.partials.presentacion-lote-select')
                        </div>
                    @endif
                @endforeach
            @endforeach

            @foreach ($inputs as $input)
                @if ($input->category_id == 10)
                    @php
                        $row = $renderInputRow($input);
                    @endphp

                    <h2 class="mb-4 mt-6 font-bold text-lg">MATERIAL</h2>

                    <div data-npt-field data-tipo-input="{{ $input->tipo_input ?: 'ambos' }}"
                        class="mb-4 flex flex-wrap items-baseline gap-2 w-full p-2 rounded">
                        <div class="flex w-[25%]">
                            <x-label class="mb-2 whitespace-nowrap font-bold">
                                {{ $input->description }}:
                            </x-label>

                            <x-select class="w-full" name="i_{{ $input->input_id }}" id="i_{{ $input->input_id }}">
                                <option value="0" @selected(old('i_' . $input->input_id, renderInputSection($input->input_id, $inputs_solicitud)) == '0')>No</option>
                                <option value="1" @selected(old('i_' . $input->input_id, renderInputSection($input->input_id, $inputs_solicitud)) == '1')>Sí</option>
                            </x-select>
                        </div>

                        @include('admin.nutricionales.solicitudes.partials.presentacion-lote-select')
                    </div>
                @endif
            @endforeach

            @include('admin.nutricionales.solicitudes.partials.nutrition-diluents')

            @php
                $bolsaInputSeleccionada = $inputs->firstWhere('input_id', $bolsaSeleccionadaId);
                $rowBolsa = $bolsaInputSeleccionada ? $renderInputRow($bolsaInputSeleccionada) : null;
            @endphp

            <h2 class="mb-4 mt-6 font-bold text-lg">BOLSA EVA</h2>

            <div class="flex flex-wrap gap-2 items-center">
                <div class="flex items-center w-4/12">
                    <x-label class="mb-2 whitespace-nowrap">Bolsa Eva:</x-label>

                    <x-select class="w-full" name="bolsa_eva" id="bolsa_eva">
                        <option value="" disabled>Seleccionar Bolsa Eva</option>

                        @foreach ($inputs as $inputBolsa)
                            @if ($inputBolsa->category_id == 6)
                                <option value="{{ $inputBolsa->input_id }}" @selected(old('bolsa_eva', $bolsaSeleccionadaId) == $inputBolsa->input_id)>
                                    {{ $inputBolsa->description }}
                                </option>
                            @endif
                        @endforeach
                    </x-select>
                </div>

                @if ($bolsaInputSeleccionada && $rowBolsa)
                    @php
                        $input = $bolsaInputSeleccionada;
                        $row = $rowBolsa;
                    @endphp

                    @include('admin.nutricionales.solicitudes.partials.presentacion-lote-select')
                @endif
            </div>

            <div class="mb-4 mt-6">
                <x-label class="mb-2 font-bold">OBSERVACIONES</x-label>
                <textarea class="border-2 border-solid w-full resize-x overflow-auto h-20" name="observaciones">{{ old('observaciones', $solicitud->solicitud_detail->observaciones) }}</textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <x-label class="mb-2 font-bold">Fecha y hora de entrega:</x-label>
                    <x-input-solicitud type="datetime-local"
                        value="{{ old('fecha_hora_entrega', $solicitud->solicitud_detail->fecha_hora_entrega) }}"
                        min="{{ \Carbon\Carbon::now()->format('Y-m-d\TH:i') }}" name="fecha_hora_entrega"
                        class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Nombre del médico:</x-label>
                    <x-input-solicitud value="{{ old('nombre_medico', $solicitud->solicitud_detail->nombre_medico) }}"
                        name="nombre_medico" class="w-full" />
                </div>

                <div>
                    <x-label class="mb-2 font-bold">Cédula profesional:</x-label>
                    <x-input-solicitud value="{{ old('cedula', $solicitud->solicitud_detail->cedula) }}"
                        name="cedula" class="w-full" />
                </div>
            </div>

            <input type="hidden" name="accion" id="accion_input" value="actualizar">

            @if ($isApprovalMode && $isPendingApproval)
                <section id="rule-validation-result" class="mt-6 rounded border border-slate-200 bg-slate-50 p-4" hidden>
                    <h3 class="font-bold text-slate-800">Validación por reglas clínicas y de composición</h3>
                    <p class="mt-1 text-sm text-slate-600">Esta revisión utiliza únicamente las reglas activas aprobadas; no consulta inteligencia artificial.</p>
                    <div class="mt-3" data-rule-validation-content></div>
                </section>
            @endif

            @if (! $isApprovalMode)
                <div class="flex justify-end gap-5 mt-6 mb-3">
                    <x-button>ACTUALIZAR</x-button>
                </div>
            @endif
        </form>

        @include('admin.nutricionales.solicitudes.partials.prevent-component-autofill')
    </div>

    @if ($isApprovalMode && $isPendingApproval)
        @include('admin.solicitudes._adjustment-proposal', [
            'proposalId' => $solicitud->id,
            'proposalHospital' => $solicitud->hospital?->name,
            'proposalPatient' => trim($solicitud->solicitud_patient->nombre_paciente.' '.$solicitud->solicitud_patient->apellidos_paciente),
            'proposalService' => $solicitud->solicitud_patient->servicio,
            'proposalDoctor' => $solicitud->solicitud_detail->nombre_medico,
        ])
        @php
            $proposalFields = [];
            foreach ($inputs as $input) {
                if (in_array((int) $input->category_id, [1, 2, 3, 4, 5, 8], true)) {
                    $proposalFields[] = ['name' => 'i_'.$input->input_id,
                        'label' => $input->description.' ('.$input->unidad.')',
                        'value' => renderInputSection($input->input_id, $inputs_solicitud)];
                }
            }
            foreach (['via_administracion' => 'Vía de administración', 'tiempo_infusion_min' => 'Tiempo de infusión (h)',
                'velocidad_infusion' => 'Velocidad de infusión (ml/h)', 'sobrellenado_ml' => 'Sobrellenado (ml)',
                'volumen_total' => 'Volumen total (ml)'] as $name => $label) {
                $proposalFields[] = ['name' => $name, 'label' => $label, 'value' => $solicitud->solicitud_detail->$name];
            }
        @endphp
        <script>
            window.mixtureProposalConfig = {
                kind: 'nutricionales', formId: 'solicitudForm', fields: @json($proposalFields),
                reopen: @json(old('accion') === 'ajustar'), errors: @json($errors->all()),
            };
        </script>
    @endif

    <script>
        window.inventarioPorInput = @json($inventarioPorInput);
    </script>

    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const inventarioPorInput = window.inventarioPorInput || {};

                function cargarLotes(inputId) {
                    const presentationSelect = document.getElementById(`p_${inputId}`);
                    const loteSelect = document.getElementById(`l_${inputId}`);
                    const caducidadInput = document.getElementById(`c_${inputId}`);

                    if (!presentationSelect || !loteSelect || !caducidadInput) return;

                    const presentationId = parseInt(presentationSelect.value || 0);
                    const selectedLote = loteSelect.dataset.selectedLote || '';

                    loteSelect.innerHTML = '<option value="">Seleccione lote</option>';
                    caducidadInput.value = '';

                    const inputData = inventarioPorInput[inputId];

                    if (!inputData || !inputData.presentations) return;

                    const presentation = inputData.presentations.find(p => parseInt(p.id) === presentationId);

                    if (!presentation || !presentation.stocks || presentation.stocks.length === 0) return;

                    presentation.stocks.forEach((stock, index) => {
                        const option = document.createElement('option');

                        option.value = stock.lote;
                        option.dataset.caducidad = stock.caducidad;
                        option.textContent = stock.is_remainder
                            ? `${stock.lote} - REMANENTE: ${stock.stock_ml_actual} mL - Usar antes de: ${stock.usable_until}`
                            : `${stock.lote} - Cad: ${stock.caducidad} - Stock cerrado: ${stock.stock_ml_actual} mL`;

                        if (selectedLote) {
                            option.selected = stock.lote === selectedLote;
                        } else if (index === 0) {
                            option.selected = true;
                        }

                        loteSelect.appendChild(option);
                    });

                    actualizarCaducidad(inputId);
                }

                function actualizarCaducidad(inputId) {
                    const loteSelect = document.getElementById(`l_${inputId}`);
                    const caducidadInput = document.getElementById(`c_${inputId}`);

                    if (!loteSelect || !caducidadInput) return;

                    const selectedOption = loteSelect.options[loteSelect.selectedIndex];
                    caducidadInput.value = selectedOption?.dataset?.caducidad || '';
                }

                document.querySelectorAll('.presentation-select').forEach(select => {
                    cargarLotes(select.dataset.inputId);

                    select.addEventListener('change', function() {
                        const inputId = this.dataset.inputId;
                        const loteSelect = document.getElementById(`l_${inputId}`);

                        if (loteSelect) {
                            loteSelect.dataset.selectedLote = '';
                        }

                        cargarLotes(inputId);
                    });
                });

                document.querySelectorAll('.lote-select').forEach(select => {
                    select.addEventListener('change', function() {
                        actualizarCaducidad(this.dataset.inputId);
                    });
                });
            });

            function calcularEdad(fechaNacimiento) {
                const fechaNacimientoDate = new Date(fechaNacimiento);
                const fechaActual = new Date();

                let edadAnios = fechaActual.getFullYear() - fechaNacimientoDate.getFullYear();
                let edadMeses = fechaActual.getMonth() - fechaNacimientoDate.getMonth();
                let edadDias = fechaActual.getDate() - fechaNacimientoDate.getDate();

                if (edadDias < 0) {
                    edadMeses--;
                    const ultimoDiaMesAnterior = new Date(fechaActual.getFullYear(), fechaActual.getMonth(), 0).getDate();
                    edadDias = ultimoDiaMesAnterior + edadDias;
                }

                if (edadMeses < 0) {
                    edadAnios--;
                    edadMeses = 12 + edadMeses;
                }
            }

            async function runDeterministicValidation() {
                const form = document.getElementById('solicitudForm');
                const panel = document.getElementById('rule-validation-result');
                const content = panel?.querySelector('[data-rule-validation-content]');
                if (!form?.dataset.ruleValidationUrl || !panel || !content) return { status: 'passed', blocking_count: 0, findings: [] };

                const validationData = new FormData(form);
                validationData.delete('_method');
                const response = await fetch(form.dataset.ruleValidationUrl, {
                    method: 'POST',
                    body: validationData,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await response.json();
                if (!response.ok) throw new Error(data.message || 'No fue posible ejecutar la validación por reglas.');

                panel.hidden = false;
                content.replaceChildren();
                const findings = data.findings || [];
                if (findings.length === 0) {
                    const message = document.createElement('p');
                    message.className = 'font-semibold text-green-700';
                    message.textContent = 'La fórmula cumple las reglas activas configuradas.';
                    content.append(message);
                } else {
                    const list = document.createElement('ul');
                    list.className = 'space-y-3';
                    findings.forEach((finding) => {
                        const item = document.createElement('li');
                        item.className = finding.severity === 'blocking'
                            ? 'rounded border-l-4 border-red-500 bg-red-50 p-3 text-red-800'
                            : 'rounded border-l-4 border-amber-500 bg-amber-50 p-3 text-amber-800';
                        const title = document.createElement('strong');
                        title.textContent = finding.severity === 'blocking' ? 'Rechazo: ' : 'Advertencia: ';
                        item.append(title, document.createTextNode(finding.message || 'Regla incumplida.'));
                        if (finding.rule_code) {
                            const ruleCode = document.createElement('p');
                            ruleCode.className = 'mt-1 text-xs font-semibold text-slate-600';
                            ruleCode.textContent = `Regla que falló: ${finding.rule_code}`;
                            item.append(ruleCode);
                        }
                        if (finding.composition_code) {
                            const compositionCode = document.createElement('p');
                            compositionCode.className = 'mt-1 text-xs font-semibold text-blue-700';
                            compositionCode.textContent = `Combinación detectada: ${finding.composition_code}`;
                            item.append(compositionCode);
                        }
                        if (finding.calculation) {
                            const calculation = document.createElement('p');
                            calculation.className = 'mt-1 text-sm';
                            calculation.textContent = finding.calculation;
                            item.append(calculation);
                        }
                        list.append(item);
                    });
                    content.append(list);
                }
                panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return data;
            }

            async function updateAccion(value) {
                const form = document.getElementById('solicitudForm');
                const accionInput = document.getElementById('accion_input');
                const isRejectAction = value === 'rechazar';
                if (value === 'ajustar') {
                    document.querySelector('[data-adjustment-proposal-open]')?.click();
                    return;
                }

                if (value === 'aprobar') {
                    try {
                        const validation = await runDeterministicValidation();
                        if ((validation.blocking_count || 0) > 0) {
                            await Swal.fire({
                                title: 'La mezcla no puede aprobarse',
                                text: 'Corrige los rechazos mostrados por las reglas activas antes de aprobar.',
                                icon: 'error',
                                confirmButtonText: 'Revisar fórmula',
                            });
                            return;
                        }
                    } catch (error) {
                        await Swal.fire('No se pudo validar', error.message, 'error');
                        return;
                    }
                }

                Swal.fire({
                    title: value === 'ajustar' ? '¿Solicitar ajuste al hospital?' : `¿Seguro que deseas ${value === 'aprobar' ? 'aprobar' : 'rechazar'} esta mezcla?`,
                    text: isRejectAction ? 'La mezcla quedará fuera del proceso de preparación.' : '',
                    icon: isRejectAction ? 'warning' : 'question',
                    showCancelButton: true,
                    confirmButtonText: value === 'ajustar' ? 'Solicitar ajuste' : (value === 'aprobar' ? 'Sí, aprobar' : 'Sí, rechazar'),
                    cancelButtonText: "Cancelar",
                }).then((result) => {
                    if (result.isConfirmed) {
                        accionInput.value = value;

                        if (isRejectAction || form.checkValidity()) {
                            form.submit();
                        } else {
                            const primerCampoInvalido = form.querySelector(':invalid');

                            if (primerCampoInvalido) {
                                primerCampoInvalido.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'center'
                                });

                                setTimeout(() => {
                                    primerCampoInvalido.focus();
                                    primerCampoInvalido.reportValidity();
                                }, 300);
                            }
                        }
                    }
                });
            }

            document.addEventListener('DOMContentLoaded', function() {
                const form = document.getElementById('solicitudForm');
                const action = document.getElementById('accion_input');
                if (!form?.dataset.ruleValidationUrl) return;

                form.addEventListener('submit', async function(event) {
                    if (action?.value !== 'actualizar' || form.dataset.ruleValidationComplete === '1') return;
                    event.preventDefault();
                    if (!form.checkValidity()) {
                        form.reportValidity();
                        return;
                    }

                    try {
                        const validation = await runDeterministicValidation();
                        const findings = validation.findings || [];
                        if (findings.length > 0) {
                            const result = await Swal.fire({
                                title: (validation.blocking_count || 0) > 0
                                    ? 'Se encontraron rechazos en el borrador'
                                    : 'Se encontraron advertencias',
                                text: 'Puedes guardar los cambios para continuar corrigiendo la fórmula. La mezcla no podrá aprobarse mientras existan rechazos.',
                                icon: (validation.blocking_count || 0) > 0 ? 'warning' : 'info',
                                showCancelButton: true,
                                confirmButtonText: 'Guardar borrador',
                                cancelButtonText: 'Seguir revisando',
                            });
                            if (!result.isConfirmed) return;
                        }

                        form.dataset.ruleValidationComplete = '1';
                        form.submit();
                    } catch (error) {
                        await Swal.fire('No se pudo validar', error.message, 'error');
                    }
                });

                form.addEventListener('input', () => delete form.dataset.ruleValidationComplete);
                form.addEventListener('change', () => delete form.dataset.ruleValidationComplete);
            });

            document.addEventListener("DOMContentLoaded", function() {
                const inputTiempo = document.querySelector('input[name="tiempo_infusion_min"]');
                const inputVelocidad = document.querySelector('input[name="velocidad_infusion"]');

                function toggleInputState() {
                    if (inputTiempo?.value) {
                        inputVelocidad.disabled = true;
                    } else if (inputVelocidad?.value) {
                        inputTiempo.disabled = true;
                    } else {
                        inputVelocidad.disabled = false;
                        inputTiempo.disabled = false;
                    }
                }

                toggleInputState();

                inputTiempo?.addEventListener('input', toggleInputState);
                inputVelocidad?.addEventListener('input', toggleInputState);
            });

            document.addEventListener('DOMContentLoaded', function() {
                const selectNPT = document.getElementById('npt-select');

                function actualizarUnidades() {
                    document.querySelectorAll('.unidad-span').forEach((unidad) => {
                        unidad.textContent = selectNPT.value === 'ADULT' ?
                            'g/día' :
                            unidad.getAttribute('data-original-unidad');
                    });

                    document.querySelectorAll('.unidad-span-electrolitos').forEach((unidad) => {
                        unidad.textContent = selectNPT.value === 'ADULT' ?
                            'mEq/día' :
                            unidad.getAttribute('data-original-unidad');
                    });
                }

                actualizarUnidades();
                selectNPT?.addEventListener('change', actualizarUnidades);
            });

            document.addEventListener('DOMContentLoaded', function() {
                const selectNPT = document.getElementById('npt-select');
                const fields = Array.from(document.querySelectorAll('[data-npt-field]'));

                const normalize = (value) => String(value || '')
                    .trim()
                    .toLocaleLowerCase('es-MX')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '');

                function actualizarCamposPorNpt() {
                    const npt = selectNPT?.value || '';

                    fields.forEach((field) => {
                        const type = normalize(field.dataset.tipoInput || 'ambos');
                        const allowed = npt === ''
                            || type === 'ambos'
                            || (npt === 'ADULT' && type === 'adulto')
                            || (npt === 'INF' && ['nino', 'pediatrico'].includes(type));

                        field.classList.toggle('hidden', !allowed);
                        field.querySelectorAll('input, select, textarea').forEach((control) => {
                            control.disabled = !allowed;
                        });
                    });
                }

                actualizarCamposPorNpt();
                selectNPT?.addEventListener('change', actualizarCamposPorNpt);
            });
        </script>
    @endpush
    @include('admin.nutricionales.solicitudes.partials.duplicate-confirmation')
</x-admin-layout>
