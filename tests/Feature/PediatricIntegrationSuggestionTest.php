<?php

namespace Tests\Feature;

use App\Models\Nutricionales\NutritionMedicineCatalog;
use App\Models\Nutricionales\NutritionMedicinePresentation;
use App\Models\ValidationRule;
use App\Services\Integrations\DrSam\PediatricNutritionRules;
use App\Services\ValidationRules\ClinicalRuleEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PediatricIntegrationSuggestionTest extends TestCase
{
    public function test_pediatric_bridge_keeps_the_native_suggestion_for_a_blocking_component(): void
    {
        config(['database.default' => 'pediatric_suggestion_test', 'database.connections.pediatric_suggestion_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Schema::create('users', fn (Blueprint $table) => $table->id());
        (require database_path('migrations/2024_01_14_063113_create_categories_table.php'))->up();
        (require database_path('migrations/2024_02_21_051425_create_inputs_table.php'))->up();
        (require database_path('migrations/2026_03_17_224700_create_nutrition_medicines_catalog_table.php'))->up();
        (require database_path('migrations/2026_03_17_224710_create_nutrition_medicine_presentations_table.php'))->up();
        (require database_path('migrations/2026_10_09_000001_create_validation_rules_table.php'))->up();
        Schema::table('inputs', function (Blueprint $table): void {
            $table->foreignId('category_id');
            $table->string('unidad');
            $table->decimal('mult');
            $table->decimal('div');
        });
        foreach (['nutrition_medicines_catalog', 'nutrition_medicine_presentations'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('external_code'));
        }
        DB::table('categories')->insert(['id' => 2, 'name' => 'Carbohidratos']);
        $input = DB::table('inputs')->insertGetId([
            'description' => 'GLUCOSA DE PRUEBA', 'tipo_input' => 'ambos', 'orden_enum' => 1,
            'category_id' => 2, 'unidad' => 'g/Kg', 'mult' => 2, 'div' => 1,
        ]);
        $catalog = NutritionMedicineCatalog::create([
            'external_code' => 'QA-NPT', 'denominacion_generica' => 'Glucosa QA',
            'category_id' => 2, 'input_id' => $input, 'is_active' => true,
        ]);
        NutritionMedicinePresentation::create([
            'external_code' => 'QA-NPT-P', 'nutrition_medicine_catalog_id' => $catalog->id,
            'denominacion_comercial' => 'Glucosa QA', 'presentacion_ml' => 100, 'is_available' => true,
        ]);
        ValidationRule::create([
            'code' => 'TEST.BRIDGE.SUGGESTION', 'name' => 'Regla sintética de prueba',
            'engine' => 'mathematical', 'population' => 'pediatric', 'severity' => 'blocking',
            'status' => 'active', 'version' => 1, 'is_enforced' => true,
            'configuration' => [
                'source_variable' => 'groups.dextrose.dose_g_kg_day',
                'formula_template' => 'dose_times_weight_percentage_of_volume',
                'operator' => '>=', 'threshold_value' => 10, 'unit' => '%',
            ],
        ]);
        $normalized = null;
        $format = [
            'weight' => 2, 'birth_date' => today()->subMonths(3)->toDateString(),
            'route' => 'Central', 'total_volume' => 100, 'infusion_hours' => 4,
        ];
        $product = ['product_code' => 'QA-NPT', 'presentation_code' => 'QA-NPT-P'];
        $findings = app(PediatricNutritionRules::class)->evaluate([
            'weight' => 2, 'birth_date' => today()->subMonths(3)->toDateString(),
            'route' => 'Central', 'total_volume' => 100, 'infusion_hours' => 4,
        ], [['product_code' => 'QA-NPT', 'presentation_code' => 'QA-NPT-P', 'quantity' => 10, 'unit' => 'ml']], $normalized);
        $native = collect(app(ClinicalRuleEvaluator::class)->evaluate($normalized)['findings'])->firstWhere('rule_code', 'TEST.BRIDGE.SUGGESTION');
        $finding = collect($findings)->firstWhere('rule_code', 'TEST.BRIDGE.SUGGESTION');

        $this->assertNotEmpty($native['suggestion']);
        $this->assertSame($native['suggestion'], $finding['suggestion']);
        $this->assertSame('blocking', $finding['severity']);
        $this->assertSame('items.0', $finding['field']);

        $inputRecord = \App\Models\Nutricionales\Input::findOrFail($input);
        $adapter = app(PediatricNutritionRules::class);
        $capture = \App\Services\Integrations\DrSam\NptCapture::class;
        $this->assertSame(['g/Kg', 'ml'], $capture::options($inputRecord, 'INF'));
        $this->assertSame(['g/día', 'ml'], $capture::options($inputRecord, 'ADULT'));
        $this->assertSame(4.0, $capture::resolve($inputRecord, ['unit' => 'g/Kg', 'quantity' => 1], 'INF', 2)['volume_ml']);
        $this->assertSame(2.0, $capture::resolve($inputRecord, ['unit' => 'g/día', 'quantity' => 1], 'ADULT', 2)['volume_ml']);
        $adult = null;
        $adultFormat = ['npt_mode' => 'ADULT', 'weight' => 60, 'birth_date' => today()->subYears(35)->toDateString()] + $format;
        $adultFindings = $adapter->evaluate($adultFormat, [$product + ['quantity' => 5, 'unit' => 'g/día']], $adult);
        $this->assertSame('ADULT', $adult['mixtures'][0]['mode']);
        $this->assertSame(10.0, $adult['mixtures'][0]['components'][0]['volume_ml']);
        $this->assertSame([], $adultFindings);
        $invalid = $adapter->evaluate($adultFormat, [$product + ['quantity' => 5, 'unit' => 'g/Kg']]);
        $this->assertSame('items.0.unit', $invalid[0]['field']);
        $this->assertSame('blocking', $invalid[0]['severity']);
    }
}
