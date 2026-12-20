<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Internal\PrevalidateMixtureRequest;
use App\Models\Hospital;
use App\Services\Integrations\DrSam\MixturePrevalidationService;
use Illuminate\Http\JsonResponse;

class MixturePrevalidationController extends Controller
{
    public function __invoke(PrevalidateMixtureRequest $request, MixturePrevalidationService $service): JsonResponse
    {
        $payload = $request->validated();
        if ($payload['catalog_type'] === 'npt') {
            app(\App\Services\Integrations\DrSam\KliniNptLinkAccess::class)->check($request, $payload['medical_unit_code']);
        } else {
            app(\App\Services\Integrations\DrSam\KliniNptLinkAccess::class)->denyNptCredential($request);
        }
        $hospital = Hospital::query()
            ->with(['nutriMedicineList', 'oncoMedicineList'])
            ->where('external_code', $payload['medical_unit_code'])
            ->where('is_active', true)
            ->firstOrFail();

        $result = $service->validate($hospital, $payload);

        $indication = trim($payload['review_context']['clinical_indication'] ?? '');
        if (($request->boolean('review_context.requested') || $indication !== '') && $result['valid']) {
            abort_unless(isset($payload['pediatric_format']), 422, 'Falta la captura pediátrica.');
            $limitKey = 'integration-preview:'.$request->user()->id;
            abort_if(\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limitKey, 5), 429);
            \Illuminate\Support\Facades\RateLimiter::hit($limitKey, 60);
            $case = null;
            app(\App\Services\Integrations\DrSam\PediatricNutritionRules::class)
                ->evaluate($payload['pediatric_format'], $payload['items'], $case);
            $reviewService = app(\App\Services\Clinical\ClinicalReviewService::class);
            abort_unless($case && $reviewService->installed(), 503, 'La revisión asistida no está disponible.');
            if ($indication !== '') {
                $case['clinical_context']['clinical_indication'] = $indication;
                $label = \App\Services\Clinical\ClinicalPayload::CONTEXT_FIELDS['clinical_indication'];
                $case['missing_context'] = array_values(array_diff($case['missing_context'], [$label]));
                $case['missing_fields'] = array_values(array_diff($case['missing_fields'], ['clinical_context[clinical_indication]']));
            }
            // Integration reviews never issue a native submission authorization.
            $review = $reviewService->evaluate($request, 'nutricionales', $case, 'integration_preview', requireAgent: true);
            $display = $reviewService->resultForDisplay($review);
            $result['assisted_review'] = [
                'status' => $display['status'],
                'agent_completed' => filled($display['model'] ?? null) && empty($display['technical_issues']),
                'findings' => array_map(fn ($finding) => \Illuminate\Support\Arr::only($finding, ['field', 'severity', 'category', 'rule_code', 'message', 'suggestion']), $display['findings'] ?? []),
            ];
        }

        return response()->json([
            'data' => $result,
            'meta' => ['mutated_inventory' => false, 'created_request' => false],
        ]);
    }
}
