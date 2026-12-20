<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\HospitalQuotationRequest;
use App\Models\KliniNptLink;
use App\Models\Nutricionales\NutriMedicineListItem;
use App\Services\Integrations\DrSam\KliniNptLinkAccess;
use App\Models\RequestQuotation;
use App\Services\HospitalQuotationRequestNotifier;
use App\Services\RequestQuotationCaptureService;
use Illuminate\Support\Arr;
use App\Support\QuotationDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class KliniNptQuoteController extends Controller
{
    public function commercialCatalog(Request $request, KliniNptLinkAccess $access, RequestQuotationCaptureService $capture)
    {
        $hospital = $this->link($request)->hospital()->firstOrFail();
        $access->check($request, (string) $hospital->external_code);
        $catalog = $capture->linkedNutritionCatalog($hospital);

        return $this->commercialResponse([
            'hospital_code' => $hospital->external_code,
            'billing_mode' => $catalog['billing_mode'],
            'products' => array_values(array_filter($catalog['products'], static fn ($product) => self::quotable($product))),
        ]);
    }

    public function commercialPreview(Request $request, KliniNptLinkAccess $access, RequestQuotationCaptureService $capture)
    {
        $link = $this->link($request);
        $data = $this->commercialData($request, false);
        $hospital = $link->hospital()->firstOrFail();
        $access->check($request, $data['hospital_code']);
        $result = $this->calculate($request, $hospital, $capture, $data, true);

        return $this->commercialResponse([
            'pricing' => $this->pricingSummary($result['pricing_snapshot']) + ['pricing_token' => $result['pricing_token']],
            'document' => QuotationDocument::metadata($result['pricing_snapshot']),
        ]);
    }

    public function commercialStore(Request $request, KliniNptLinkAccess $access, RequestQuotationCaptureService $capture)
    {
        $link = $this->link($request);
        $data = $this->commercialData($request, true);
        $record = DB::transaction(function () use ($request, $access, $capture, $link, $data) {
            $hospital = $link->hospital()->lockForUpdate()->firstOrFail();
            $access->check($request, $data['hospital_code']);
            $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $existing = HospitalQuotationRequest::where('submission_key', $data['id'])->first();
            if ($existing) {
                abort_unless($existing->klini_npt_link_id === $link->id && (int) $existing->hospital_id === (int) $hospital->id
                    && (int) $existing->created_by === (int) $request->user()->id
                    && data_get($existing->capture_data, 'klini_commercial_fingerprint') === $fingerprint, 409);

                return $existing;
            }
            $result = $this->calculate($request, $hospital, $capture, $data, false);
            $items = collect($result['clinical_data']['items'])->map(fn ($item) => [
                'presentation_id' => $item['presentation_id'], 'name' => $item['product_name'], 'presentation' => $item['presentation_name'],
                'quantity' => $item['bottle_count'] ?? $item['concentration'], 'unit' => $item['unit'], 'mixture_number' => $item['mixture_number'],
                'product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code'],
            ])->all();

            $created = HospitalQuotationRequest::create([
                'hospital_id' => $hospital->id, 'created_by' => $request->user()->id, 'category' => 'nutricionales',
                'seller_id' => $hospital->salespeople()->activeSalespeople()->orderBy('users.id')->first()?->id,
                'submission_key' => $data['id'], 'klini_npt_link_id' => $link->id, 'klini_quote_folio' => $data['folio'], 'items' => $items,
                'patient_name' => $result['patient_name'] ?: null, 'observations' => $data['observations'] ?? null,
                'capture_data' => ['clinical_data' => $result['clinical_data'], 'pricing_snapshot' => $this->pricingSummary($result['pricing_snapshot']),
                    'klini_commercial_fingerprint' => $fingerprint],
            ]);
            // Igual que "Generar cotización" en MezclasPro: la cotización queda enviada y lista en Cotizaciones, sin esperar un importe.
            // Al guardarse, QuotationWorkflowService avisa a vendedor, hospital y laboratorio, igual que en una captura local.
            $sellers = $hospital->salespeople()->activeSalespeople()->get();
            $quotation = RequestQuotation::forceCreate(Arr::only($result, ['hospital_id', 'institution_id', 'category', 'patient_name', 'price_list_id',
                'price_list_name', 'total', 'pricing_snapshot']) + [
                'clinical_data' => $result['clinical_data'] + ['hospital_request_id' => $created->id, 'klini_folio' => $data['folio']],
                'seller_id' => $sellers->count() === 1 ? $sellers->first()->id : null,
                'created_by' => $request->user()->id, 'submission_key' => $data['id'], 'status' => 'enviada', 'sent_at' => now(),
            ]);
            // El importe definitivo es el de la cotización generada, así que Klini lo recibe de inmediato.
            $created->forceFill(['quotation_id' => $quotation->id, 'klini_total_cents' => (int) round($result['total'] * 100),
                'klini_priced_by' => $request->user()->id, 'klini_priced_at' => now()])->save();

            return $created->setRelation('quotation', $quotation);
        });

        return $this->commercialResponse($this->quoteData($record) + [
            'quotation_folio' => $record->quotation?->folio,
            'pricing' => $record->capture_data['pricing_snapshot'], 'items' => $record->items,
        ]);
    }

    private function commercialData(Request $request, bool $store): array
    {
        return $request->validate([
            'hospital_code' => 'required|string|max:100',
            // Igual que en MezclasPro: la receta (medicamento y volumen) es independiente de las presentaciones elegidas.
            'mixtures' => 'required|array|min:1|max:20', 'mixtures.*' => 'required|array:recipe,items',
            'mixtures.*.recipe' => 'required|array|min:1|max:100', 'mixtures.*.recipe.*' => 'required|array:medicine,volume_ml',
            'mixtures.*.recipe.*.medicine' => 'required|string|max:255',
            'mixtures.*.recipe.*.volume_ml' => 'required|numeric|decimal:0,4|gt:0|max:1000000',
            'mixtures.*.items' => 'required|array|min:1|max:100',
            'mixtures.*.items.*' => 'required|array:product_id,presentation_id,quantity',
            'mixtures.*.items.*.product_id' => 'required|integer|min:1', 'mixtures.*.items.*.presentation_id' => 'required|integer|min:1',
            'mixtures.*.items.*.quantity' => 'required|numeric|decimal:0,4|gt:0|max:1000000',
            'id' => $store ? 'required|uuid' : 'prohibited', 'folio' => $store ? 'required|string|max:80' : 'prohibited',
            'pricing_token' => $store ? 'required|regex:/^[a-f0-9]{64}$/D' : 'prohibited',
            // Igual que una captura local: paciente y observaciones solo viajan al guardar, no en la vista previa.
            'patient_name' => $store ? 'nullable|string|max:120' : 'prohibited',
            'patient_paternal_surname' => $store ? 'nullable|string|max:120' : 'prohibited',
            'patient_maternal_surname' => $store ? 'nullable|string|max:120' : 'prohibited',
            'patient_platform_id' => $store ? 'nullable|string|max:100' : 'prohibited',
            'observations' => $store ? 'nullable|string|max:2000' : 'prohibited',
        ]);
    }

    private static function quotable(array $product): bool
    {
        return $product['unit_price'] !== null && $product['unit_price'] >= 0 && in_array($product['unit'], ['ml', 'frasco'], true);
    }

    private function calculate(Request $request, Hospital $hospital, RequestQuotationCaptureService $capture, array $data, bool $preview): array
    {
        $catalog = $capture->linkedNutritionCatalog($hospital);
        $products = array_column($catalog['products'], null, 'id');
        $medicines = array_flip(array_map(fn ($product) => mb_strtolower(Str::ascii($product['name'])), $catalog['products']));
        $items = $requirements = [];
        foreach (array_values($data['mixtures']) as $index => $group) {
            $mixture = $index + 1;
            $recipe = [];
            foreach ($group['recipe'] as $row) {
                $medicine = trim($row['medicine']);
                if (! isset($medicines[mb_strtolower(Str::ascii($medicine))])) {
                    throw ValidationException::withMessages(['mixtures' => "Mezcla {$mixture}: «{$medicine}» no está en el catálogo del hospital."]);
                }
                $requirements[] = ['mixture_number' => $mixture, 'medicine' => $medicine, 'concentration' => $row['volume_ml']];
                $recipe[mb_strtolower(Str::ascii($medicine))] = true;
            }
            foreach ($group['items'] as $row) {
                $product = $products[$row['presentation_id']] ?? null;
                if (! $product || ! self::quotable($product) || (int) $product['product_id'] !== (int) $row['product_id']) {
                    throw ValidationException::withMessages(['mixtures' => "Mezcla {$mixture}: la presentación no corresponde al medicamento o no tiene un precio vigente."]);
                }
                if (! isset($recipe[mb_strtolower(Str::ascii($product['name']))])) {
                    throw ValidationException::withMessages(['mixtures' => "Mezcla {$mixture}: «{$product['name']}» no es un medicamento de la receta de esta mezcla."]);
                }
                $quantity = $row['quantity'];
                if ($product['unit'] === 'frasco' && (float) $quantity !== (float) (int) $quantity) {
                    throw ValidationException::withMessages(['mixtures' => "Mezcla {$mixture}: captura una cantidad entera de frascos."]);
                }
                $items[] = ['mixture_number' => $mixture, 'presentation_id' => (int) $product['id'],
                    'product_code' => $product['product_code'], 'presentation_code' => $product['presentation_code'],
                    ($product['unit'] === 'frasco' ? 'bottle_count' : 'concentration') => $quantity];
            }
        }
        if (count($items) > 100) {
            throw ValidationException::withMessages(['mixtures' => 'La cotización admite hasta 100 medicamentos en total.']);
        }

        return $capture->captureLinkedNutrition($request->user(), [
            'flow' => 'commercial', 'category' => 'nutricionales', 'hospital_id' => $hospital->id,
            'institution_id' => $catalog['institutions'][0]['id'], 'items' => $items, 'requirements' => $requirements,
            'mixture_count' => count($data['mixtures']), 'pricing_token' => $data['pricing_token'] ?? null,
        ] + array_intersect_key($data, array_flip(['patient_name', 'patient_paternal_surname', 'patient_maternal_surname', 'patient_platform_id', 'observations'])),
            $catalog, $preview);
    }

    private function commercialResponse(array $data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    private function pricingSummary(array $snapshot): array
    {
        $lines = collect($snapshot['lines']);

        return $snapshot + ['subtotal' => round($lines->sum('subtotal'), 2), 'vat' => round($lines->sum('vat'), 2),
            'mixture_totals' => $lines->groupBy('mixture_number')->map(fn ($rows) => round($rows->sum('total'), 2))->all()];
    }

    public function store(Request $request, KliniNptLinkAccess $access)
    {
        $link = $this->link($request);
        $data = $request->validate([
            'id' => 'required|uuid', 'folio' => 'required|string|max:80', 'hospital_code' => 'required|string|max:100',
            'items' => 'required|array|min:1|max:100', 'items.*' => 'array:name,quantity,unit,mixture_number,product_code,presentation_code',
            'items.*.name' => 'required|string|max:500', 'items.*.quantity' => 'required|numeric|gt:0|max:1000000',
            'items.*.unit' => 'required|string|max:32', 'npt_mode' => 'required_without:mixture_count|prohibits:mixture_count|in:INF,ADULT',
            'mixture_count' => 'nullable|integer|min:1|max:20', 'items.*.mixture_number' => 'required_with:mixture_count|integer|min:1|max:20',
            'items.*.product_code' => 'required_with:mixture_count|string|max:100', 'items.*.presentation_code' => 'required_with:mixture_count|string|max:100',
        ]);
        $record = DB::transaction(function () use ($request, $access, $link, $data) {
            $hospital = Hospital::whereKey($link->hospital_id)->lockForUpdate()->firstOrFail();
            $access->check($request, $data['hospital_code']);
            $items = array_map(fn ($item) => ['name' => $item['name'], 'quantity' => (float) $item['quantity'],
                'unit' => $item['unit'], 'presentation' => ''] + (isset($data['mixture_count']) ? [
                    'mixture_number' => (int) $item['mixture_number'], 'product_code' => $item['product_code'], 'presentation_code' => $item['presentation_code'],
                ] : []), array_values($data['items']));
            $capture = isset($data['mixture_count']) ? ['mixture_count' => (int) $data['mixture_count']] : ['npt_mode' => $data['npt_mode']];
            $existing = HospitalQuotationRequest::where('submission_key', $data['id'])->first();
            if ($existing) {
                abort_unless($existing->klini_npt_link_id === $link->id && (int) $existing->hospital_id === (int) $hospital->id
                    && (int) $existing->created_by === (int) $request->user()->id && $existing->klini_quote_folio === $data['folio']
                    && $existing->items == $items && $existing->capture_data == $capture, 409);

                return $existing;
            }
            if (isset($capture['mixture_count'])) {
                $groups = collect($items)->groupBy('mixture_number');
                abort_unless($groups->keys()->sort()->values()->all() === range(1, $capture['mixture_count']), 422);
                foreach ($groups as $group) {
                    abort_unless($group->unique('presentation_code')->count() === $group->count(), 422);
                }
                $available = NutriMedicineListItem::where('nutri_medicine_list_id', $hospital->nutri_medicine_list_id)->where('is_active', true)
                    ->whereHas('presentation', fn ($q) => $q->where('is_available', true)->whereHas('catalog', fn ($c) => $c->where('is_active', true)))
                    ->with('presentation.catalog')->get()->keyBy(fn ($row) => $row->presentation->external_code);
                foreach ($items as $item) {
                    $presentation = $available->get($item['presentation_code'])?->presentation;
                    abort_unless($item['unit'] === 'ml' && $presentation?->catalog?->external_code === $item['product_code'], 422,
                        'La presentación no pertenece al catálogo vigente.');
                }
            }

            $created = HospitalQuotationRequest::create([
                'hospital_id' => $hospital->id, 'created_by' => $request->user()->id, 'category' => 'nutricionales',
                'submission_key' => $data['id'], 'klini_npt_link_id' => $link->id, 'klini_quote_folio' => $data['folio'],
                'items' => $items, 'capture_data' => $capture,
            ]);
            app(HospitalQuotationRequestNotifier::class)->notify($hospital, $created);

            return $created;
        });

        return $this->result($record);
    }

    public function show(Request $request, string $id, KliniNptLinkAccess $access)
    {
        $link = $this->link($request);
        $record = HospitalQuotationRequest::where('submission_key', $id)->where('klini_npt_link_id', $link->id)
            ->where('hospital_id', $link->hospital_id)->where('created_by', $request->user()->id)->firstOrFail();
        $access->check($request, (string) $record->hospital?->external_code);

        return $this->result($record);
    }

    private function link(Request $request): KliniNptLink
    {
        $user = $request->user();
        abort_unless($user?->is_active && $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan('npt-links:manage') && ! $user->tokenCan('*'), 403);
        $id = $request->header('X-Klini-Npt-Link');
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return KliniNptLink::whereKey($id)->where('status', 'accepted')
            ->where('integration_user_id', $user->id)->firstOrFail();
    }

    private function result(HospitalQuotationRequest $record)
    {
        return $this->commercialResponse($this->quoteData($record));
    }

    private function quoteData(HospitalQuotationRequest $record): array
    {
        return [
            'id' => $record->submission_key, 'folio' => $record->folio, 'klini_folio' => $record->klini_quote_folio,
            'link_id' => $record->klini_npt_link_id, 'total_cents' => $record->klini_total_cents === null ? null : (int) $record->klini_total_cents,
            'currency' => 'MXN', 'quotation_folio' => $record->quotation?->folio, 'authorization' => $this->authorization($record),
        ];
    }

    /** Autorización de la cotización: solo Prodifem la da, desde su listado de cotizaciones en MezclasPro. */
    private function authorization(HospitalQuotationRequest $record): array
    {
        $quotation = $record->quotation;
        if ($quotation && in_array($quotation->status, ['autorizada', 'preparacion'], true)) {
            return ['status' => 'authorized', 'at' => $quotation->authorized_at?->toIso8601String()];
        }

        return ['status' => 'pending', 'at' => null];
    }
}
