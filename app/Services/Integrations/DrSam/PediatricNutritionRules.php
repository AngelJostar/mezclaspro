<?php

namespace App\Services\Integrations\DrSam;

use App\Models\Nutricionales\NutritionMedicinePresentation;
use App\Services\Clinical\ClinicalPayload;
use App\Services\NutritionComponentQuantity;
use App\Services\ValidationRules\ClinicalRuleEvaluator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Adapts the external NPT capture to the same deterministic engine as the web form. */
final class PediatricNutritionRules
{
    public function __construct(private ClinicalPayload $payload, private ClinicalRuleEvaluator $rules) {}

    public function evaluate(array $format, array $items, ?array &$normalized = null): array
    {
        abort_unless(Schema::hasTable('validation_rules'), 503, 'El motor de reglas nutricionales no está disponible.');
        $mode = $format['npt_mode'] ?? 'INF';
        $fields = [
            'peso' => 'weight', 'fecha_nacimiento' => 'birth_date', 'volumen_total' => 'total_volume',
            'sobrellenado_ml' => 'overfill', 'via_administracion' => 'route',
            'tiempo_infusion_min' => 'infusion_hours', 'velocidad_infusion' => 'infusion_rate', 'npt' => 'npt_mode',
        ];
        $data = [
            'npt' => $mode, 'peso' => $format['weight'] ?? null,
            'fecha_nacimiento' => $format['birth_date'] ?? null, 'sexo' => $format['sex'] ?? null,
            'volumen_total' => $format['total_volume'] ?? null, 'sobrellenado_ml' => $format['overfill'] ?? null,
            'via_administracion' => match ($format['route'] ?? '') {
                'Central' => 'Central', 'Periferica' => 'Periférica', default => null,
            },
            // Despite its historical name, ClinicalPayload expects this field in hours.
            'tiempo_infusion_min' => $format['infusion_hours'] ?? null,
            'velocidad_infusion' => $format['infusion_rate'] ?? null,
        ];
        $findings = [];
        $presentations = NutritionMedicinePresentation::query()->with('catalog.input')
            ->whereIn('external_code', array_column($items, 'presentation_code'))->get()->keyBy('external_code');
        foreach ($items as $index => $item) {
            $input = $presentations->get($item['presentation_code'])?->catalog?->input;
            if (! $input || blank($input->unidad)) {
                $findings[] = ['severity' => 'blocking', 'field' => "items.{$index}", 'message' => 'El componente no tiene un insumo evaluable.'];
                continue;
            }
            $name = "i_{$input->id}_{$input->unidad}";
            if (isset($data[$name])) {
                $findings[] = ['severity' => 'blocking', 'field' => "items.{$index}", 'message' => 'Ya se seleccionó otra presentación del mismo componente.'];
                continue;
            }
            if (isset($format['npt_mode'])) {
                try {
                    $resolved = NptCapture::resolve($input, $item, $mode, (float) ($format['weight'] ?? 0));
                    $data[$name] = $resolved['capture_quantity'];
                    $data['nutrition_capture_unit'][$input->id] = $resolved['capture_mode'];
                } catch (\DomainException $exception) {
                    $findings[] = ['severity' => 'blocking', 'field' => "items.{$index}.unit", 'message' => $exception->getMessage()];
                }
            } elseif ($item['unit'] !== 'ml') {
                $findings[] = ['severity' => 'blocking', 'field' => "items.{$index}.unit", 'message' => 'Indica el tipo de NPT para capturar en una unidad distinta de mL.'];
            } elseif (strtolower(trim($input->unidad)) === 'ml') {
                // A native mL input uses catalog mode: the web form does not offer
                // the alternate mL selector for a field already denominated in mL.
                try {
                    $basis = NutritionComponentQuantity::convert($input, 1.0, 'catalog', $mode, (float) ($format['weight'] ?? 0));
                    $data[$name] = (float) $item['quantity'] / $basis['ml_per_unit'];
                    $data['nutrition_capture_unit'][$input->id] = 'catalog';
                } catch (\DomainException $exception) {
                    $findings[] = ['severity' => 'blocking', 'field' => "items.{$index}", 'message' => $exception->getMessage()];
                }
            } else {
                $data[$name] = $item['quantity'];
                $data['nutrition_capture_unit'][$input->id] = 'ml';
            }
            $fields[$name] = "items.{$index}";
        }

        if ($findings === []) {
            try {
                $case = $this->payload->normalize('nutricionales', $data);
                $normalized = $case;
                foreach ($case['local_blockers'] as $finding) {
                    $findings[] = ['severity' => 'blocking'] + $finding;
                }
                array_push($findings, ...$this->rules->evaluate($case)['findings']);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $findings[] = ['severity' => 'blocking', 'field' => $field, 'message' => $message];
                    }
                }
            }
            $findings = array_map(fn ($finding) => [
                'field' => $fields[$finding['field'] ?? ''] ?? 'products',
                'severity' => $finding['severity'],
                'message' => $finding['message'],
                'rule_code' => $finding['rule_code'] ?? null,
                'suggestion' => $finding['suggestion'] ?? '',
            ], $findings);
        }

        return $findings;
    }
}
