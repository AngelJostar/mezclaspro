<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Services\NutritionTheoreticalWeightService;
use Illuminate\Support\Fluent;
use Tests\TestCase;

class NutritionRemissionTemplateTest extends TestCase
{
    public function test_theoretical_weight_sums_each_component_volume_times_its_density(): void
    {
        $items = collect([
            (object) [
                'valor_ml' => 100,
                'valor_sobrellenado' => null,
                'input' => (object) ['description' => 'Componente A', 'nutritionMedicineCatalog' => (object) ['densidad' => 1.1]],
                'presentation' => null,
            ],
            (object) [
                'valor_ml' => 40,
                'valor_sobrellenado' => 50,
                'input' => (object) ['description' => 'Componente B', 'nutritionMedicineCatalog' => (object) ['densidad' => 0.8]],
                'presentation' => null,
            ],
        ]);
        $result = app(NutritionTheoreticalWeightService::class)->calculate($items);

        $this->assertSame(150.0, $result['value']);
        $this->assertSame([], $result['missing']);
    }

    public function test_it_renders_the_nutrition_bottle_template_with_the_presentation(): void
    {
        $html = $this->renderRemission('frasco');

        $this->assertStringContainsString('COBRO POR PRESENTACIÓN', $html);
        $this->assertStringNotContainsString('PROPUESTA DE FORMATO', $html);
        $this->assertStringContainsString('Frasco 500 mL', $html);
        $this->assertStringContainsString('<td>100 mL</td>', $html);
        $this->assertStringContainsString('$120.00', $html);
        $this->assertStringContainsString('Servicio de mezclado', $html);
        $this->assertStringContainsString('$440.00', $html);
        $this->assertStringContainsString('Peso teórico:', $html);
        $this->assertStringContainsString('262.5 g', $html);
        $this->assertStringNotContainsString('VOLUMEN TOTAL DE LA MEZCLA', $html);
    }

    public function test_it_renders_the_nutrition_milliliter_template_without_the_presentation(): void
    {
        $html = $this->renderRemission('mL');

        $this->assertStringContainsString('COBRO POR MILILITRO', $html);
        $this->assertStringContainsString('Hospital de prueba', $html);
        $this->assertStringContainsString('Av. Central 25, Colonia Centro', $html);
        $this->assertStringContainsString('250', $html);
        $this->assertStringNotContainsString('<th style="width:10%">Diluyente</th>', $html);
        $this->assertStringContainsString('Volumen del componente', $html);
        $this->assertStringContainsString('<td>100 mL</td>', $html);
        $this->assertStringContainsString('<strong>Volumen total de la mezcla:</strong> 250 mL', $html);
        $this->assertSame(1, substr_count($html, '250 mL'));
        $this->assertStringNotContainsString('Frasco 500 mL', $html);
        $this->assertStringNotContainsString('Agua inyectable', $html);
        $this->assertStringContainsString('<td>250</td><td>$0.48</td><td>$120.00</td>', $html);
    }

    public function test_it_displays_each_prepared_component_volume_with_overfill(): void
    {
        $html = $this->renderRemission('mL', overfill: true);

        $this->assertStringContainsString('<td>110 mL</td>', $html);
        $this->assertStringContainsString('<td>165 mL</td>', $html);
        $this->assertStringContainsString('IVA incluido</span></td><td>NA</td><td>—</td>', $html);
        $this->assertStringContainsString('<strong>Volumen total de la mezcla:</strong> 275 mL', $html);
        $this->assertSame(1, substr_count($html, '275 mL'));
    }

    public function test_delivery_lists_only_used_components_and_counts_the_visible_lot_rows(): void
    {
        $unusedWater = $this->renderRemission('mL', delivery: true);
        $usedWater = $this->renderRemission('mL', overfill: true, delivery: true);

        $this->assertStringNotContainsString('Agua inyectable', $unusedWater);
        $this->assertStringContainsString('rowspan="1">LOTE-N-1', $unusedWater);
        $this->assertStringContainsString('Agua inyectable', $usedWater);
        $this->assertStringContainsString('rowspan="2">LOTE-N-1', $usedWater);
    }

    public function test_nutrition_documents_format_dates_with_spanish_month_abbreviations(): void
    {
        $remission = $this->renderRemission('mL');
        $delivery = $this->renderRemission('mL', delivery: true);

        foreach (['11-dic-26 10:43', '10-sep-26 13:04', '25-abr-87'] as $date) {
            $this->assertStringContainsString($date, $remission);
        }
        $this->assertStringContainsString('Fecha y hora de preparación: <strong>10-dic-26 09:15</strong>', $remission);
        $this->assertStringContainsString('Fecha y hora límite de uso: <strong>12-dic-26 09:15</strong>', $remission);
        $this->assertStringContainsString(
            'Conservación de la mezcla: MANTENER EN REFRIGERACIÓN DE 2 A 8 GRADOS HASTA UNA HORA ANTES DE SU ADMINISTRACIÓN',
            preg_replace('/\s+/u', ' ', strip_tags($remission))
        );
        foreach (['<span>11-dic-26</span>', '25-abr-87', '10-dic-26 09:15', '12-dic-26 09:15'] as $date) {
            $this->assertStringContainsString($date, $delivery);
        }
    }

    public function test_nutrition_remission_shows_dashes_when_preparation_dates_are_missing(): void
    {
        $html = $this->renderRemission('frasco', prepared: false);

        $this->assertStringContainsString('Fecha y hora de preparación: <strong>—</strong>', $html);
        $this->assertStringContainsString('Fecha y hora límite de uso: <strong>—</strong>', $html);
    }

    public function test_it_keeps_distributor_information_in_the_same_document(): void
    {
        $html = $this->renderRemission('mL', (object) [
            'nombre' => 'Distribuidor de prueba',
            'direccion' => 'Dirección de prueba',
            'informacion_adicional' => null,
            'logo_path' => null,
        ]);

        $this->assertSame(1, substr_count($html, 'class="document"'));
        $this->assertStringContainsString('Distribuidor de prueba', $html);
        $this->assertStringContainsString('Dirección de prueba', $html);
    }

    public function test_it_adds_the_accepted_medical_warning_to_remission_observations(): void
    {
        $warning = 'Límite clínico de Cloro en adulto: Exceso de Cloro; requiere valoración médica. Resultado: 240 mEq/día; criterio: menor o igual que 150 mEq/día.';

        $html = $this->renderRemission('mL', null, $warning);

        $this->assertStringContainsString('Observaciones:', $html);
        $this->assertStringContainsString($warning, $html);
        $this->assertStringNotContainsString('Médico autorizante:', $html);
        $this->assertStringNotContainsString('Cédula profesional:', $html);
    }

    private function renderRemission(
        string $unit,
        ?object $distributor = null,
        ?string $medicalAuthorizationObservation = null,
        bool $overfill = false,
        bool $delivery = false,
        bool $prepared = true
    ): string
    {
        $catalog = (object) ['denominacion_generica' => 'Aminoácidos', 'presentations' => collect()];
        $presentation = (object) [
            'presentacion' => 'Frasco 500 mL', 'denominacion_comercial' => 'Marca prueba',
            'catalog' => $catalog, 'listItems' => collect(),
        ];
        $item = (object) [
            'id' => 10, 'valor' => 25, 'input' => (object) ['unidad' => 'g', 'description' => 'Aminoácidos', 'nutritionMedicineCatalog' => $catalog],
            'presentation' => $presentation,
            'valor_ml' => 100, 'valor_sobrellenado' => $overfill ? 110 : null,
        ];
        $water = (object) [
            'id' => 11, 'valor' => 0, 'valor_ml' => $overfill ? 150 : 0, 'valor_sobrellenado' => $overfill ? 165 : null,
            'input' => (object) ['unidad' => 'mL', 'description' => 'Agua inyectable', 'nutritionMedicineCatalog' => null],
            'presentation' => null,
        ];
        $inputs = collect([$water, $item]);
        $detail = (object) [
            'npt' => 'ADULT', 'fecha_hora_entrega' => '2026-12-11 10:43:00', 'nombre_medico' => 'Médico',
            'volumen_total_final' => $overfill ? 275 : 250, 'sobrellenado_ml' => $overfill ? 25 : null,
            'observaciones' => null,
        ];
        $patient = (object) [
            'nombre_paciente' => 'Paciente', 'apellidos_paciente' => 'Nutricional', 'fecha_nacimiento' => '1987-04-25',
            'edad' => 39, 'sexo' => 'F', 'diagnostico' => 'Diagnóstico', 'servicio' => 'Nutrición', 'registro' => 'EXP-1',
        ];
        $request = (object) [
            'id' => 1, 'remision' => 'REM-N-1', 'lote' => 'LOTE-N-1', 'created_at' => '2026-09-10 13:04:00',
            'fecha_hora_preparacion' => $prepared ? '2026-12-10 09:15:00' : null,
            'fecha_hora_limite_uso' => $prepared ? '2026-12-12 09:15:00' : null,
            'solicitud_detail' => $detail, 'solicitud_patient' => $patient,
            'hospital' => new Hospital(['name' => 'Hospital de prueba', 'adress' => 'Av. Central 25, Colonia Centro']),
        ];

        if ($delivery) {
            $request->solicitud_detail = new Fluent((array) $detail);
            $request->solicitud_patient = new Fluent((array) $patient);
            $request->user = (object) ['hospital' => $request->hospital];

            return view('pdfs.nutricionales.envio', [
                'solicitud_detalles' => $request,
                'inputs_solicitud' => $inputs->map(fn ($input) => new Fluent((array) $input)),
                'imprimirMarcas' => false,
            ])->render();
        }

        $pricingLines = collect([
            ['unit_label' => $overfill ? 'mL' : 'frasco', 'quantity' => $overfill ? 165 : 0, 'unit_price' => 0, 'subtotal' => 0],
            ['unit_label' => $unit, 'quantity' => $unit === 'frasco' ? 1 : 250, 'unit_price' => $unit === 'frasco' ? 120 : .48, 'subtotal' => 120],
        ]);

        return view('pdfs.nutricionales.remision', [
            'solicitud_detalles' => $request, 'inputs_solicitud' => $inputs, 'bolsa_eva' => null,
            'set_infusion' => null, 'imprimirMarcas' => false, 'distributor' => $distributor, 'priceList' => null,
            'pricingSummary' => ['lines' => $pricingLines, 'supply_lines' => collect(), 'additional_charge_lines' => collect(), 'service_total' => 440, 'total_iva_included' => 560],
            'almacenesPorSolicitudInput' => collect([10 => 'Almacén principal']),
            'theoreticalWeight' => ['value' => 262.5, 'missing' => []],
            'medicalAuthorizationObservation' => $medicalAuthorizationObservation,
        ])->render();
    }
}
