<?php

namespace App\Http\Requests\Api\Internal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrevalidateMixtureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tokenCan('requests:prevalidate') === true;
    }

    public function rules(): array
    {
        return [
            'medical_unit_code' => ['required', 'string', 'max:100'],
            'catalog_type' => ['required', Rule::in(['npt', 'oncology'])],
            'catalog_version' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_code' => ['required', 'string', 'max:100'],
            'items.*.presentation_code' => ['required', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['required', ...($this->input('catalog_type') === 'npt' ? ['string', 'max:32'] : [Rule::in(['mg', 'unit'])])],
            'pediatric_format' => ['sometimes', 'prohibited_unless:catalog_type,npt', 'array:npt_mode,weight,birth_date,sex,total_volume,overfill,route,infusion_hours,infusion_rate,infusion_set'],
            'review_context' => ['sometimes', 'array:requested,clinical_indication', 'prohibited_unless:catalog_type,npt'],
            'review_context.requested' => ['sometimes', 'boolean'],
            'review_context.clinical_indication' => ['nullable', 'string', 'max:1500'],
        ] + self::nptFormatRules('pediatric_format');
    }

    public static function nptFormatRules(string $prefix): array
    {
        return [
            "$prefix.npt_mode" => ['sometimes', 'required', Rule::in(\App\Services\Integrations\DrSam\NptCapture::MODES)],
            "$prefix.weight" => ["required_with:$prefix", 'numeric', 'gt:0'],
            "$prefix.birth_date" => ["required_with:$prefix", 'date_format:Y-m-d'],
            "$prefix.sex" => ['nullable', 'string', 'max:20'],
            "$prefix.total_volume" => ["required_with:$prefix", 'numeric', 'gt:0'],
            "$prefix.overfill" => ['nullable', 'numeric', 'min:0'],
            "$prefix.route" => ["required_with:$prefix", 'in:Central,Periferica'],
            "$prefix.infusion_hours" => ['nullable', 'numeric', 'gt:0'],
            "$prefix.infusion_rate" => ['nullable', 'numeric', 'gt:0'],
            "$prefix.infusion_set" => ["required_with:$prefix", 'in:Si,No'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'El token no tiene permiso para prevalidar solicitudes.');
    }
}
