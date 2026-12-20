<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HospitalQuotationRequest;
use App\Models\RequestQuotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Models\KliniNptLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class HospitalQuotationRequestController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['folio' => ['nullable', 'regex:/^SC-\d{1,12}$/D']]);
        $folio = $data['folio'] ?? null;
        $requests = $this->visible($request->user())->when($folio, fn ($q) => $q->whereKey((int) substr($folio, 3)))
            ->with(['hospital', 'seller', 'quotation'])->latest('id')->paginate(20)->withQueryString();
        return view('admin.solicitudes.quotations.hospital-requests', compact('requests'));
    }

    public function liveKlini(Request $request)
    {
        abort_unless(RequestQuotation::canCreate($request->user(), 'nutricionales'), 403);
        $query = $this->visible($request->user())->whereNotNull('klini_npt_link_id')
            ->where('category', 'nutricionales')->whereNull('klini_total_cents');
        return response()->json([
            'total' => (clone $query)->count(),
            'items' => $query->with('hospital:id,name')->latest('id')->limit(5)->get()->map(fn ($record) => [
                'folio' => $record->folio, 'klini_folio' => $record->klini_quote_folio,
                'hospital' => $record->hospital?->name,
                'url' => route('admin.solicitudes.cotizacion.hospital-requests.index', ['folio' => $record->folio]).'#hospital-quote-'.$record->id,
            ])->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function visible(User $user): Builder
    {
        abort_unless($user->is_active && ! $user->hasAnyRole(['Cliente', 'Institucion']), 403);
        $types = array_filter(['oncologicos', 'nutricionales', 'antibioticos'], fn ($type) => RequestQuotation::canCreate($user, $type));
        abort_unless(count($types), 403);

        return HospitalQuotationRequest::whereIn('category', $types)
            ->when($user->hasSalesOnlyAccess(), fn ($q) => $q->forSeller($user))
            ->when($this->pricingLaboratory($user), fn ($q, $lab) => $q->whereHas('hospital', fn ($hospital) => $hospital->where('laboratory_id', $lab)));
    }

    public function attachment(Request $request, HospitalQuotationRequest $hospitalRequest)
    {
        abort_unless($hospitalRequest->canQuote($request->user()), 403);
        abort_unless($hospitalRequest->attachment_path && Storage::disk('local')->exists($hospitalRequest->attachment_path), 404);
        return Storage::disk('local')->response($hospitalRequest->attachment_path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function priceKlini(Request $request, HospitalQuotationRequest $hospitalRequest)
    {
        abort_unless($hospitalRequest->canQuote($request->user()) && ! $request->user()->isBlockedByOrganization(), 403);
        $lab = $this->pricingLaboratory($request->user());
        abort_if($lab && (int) $hospitalRequest->hospital?->laboratory_id !== (int) $lab, 403);
        $data = $request->validate(['amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'numeric', 'min:0.01']]);
        [$pesos, $fraction] = array_pad(explode('.', $data['amount']), 2, '');
        $cents = (int) $pesos * 100 + (int) str_pad($fraction, 2, '0');

        DB::transaction(function () use ($request, $hospitalRequest, $cents) {
            $record = HospitalQuotationRequest::whereKey($hospitalRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->klini_npt_link_id && ! $record->quotation_id && $record->klini_total_cents === null
                && KliniNptLink::whereKey($record->klini_npt_link_id)->where('hospital_id', $record->hospital_id)->where('status', 'accepted')->exists(),
                409, 'La cotización ya tiene importe o su vínculo no está activo.');
            $record->update(['klini_total_cents' => $cents, 'klini_priced_by' => $request->user()->id, 'klini_priced_at' => now()]);
        });

        return back()->with('status', 'Importe registrado. Klini lo recibirá al sincronizar la cotización.');
    }

    private function pricingLaboratory(\App\Models\User $user): ?int
    {
        return $user->hasAnyRole(['Admin', 'Super Admin']) || $user->isSalesperson()
            ? null : $user->personnelProfile?->laboratory_id;
    }
}
