<?php

namespace App\Services;

use App\Models\Hospital;
use App\Models\HospitalQuotationRequest;
use App\Models\RequestQuotation;
use App\Models\User;
use Illuminate\Support\Str;

/** Avisa a Ventas y al personal del laboratorio cuando un hospital solicita una cotización. */
class HospitalQuotationRequestNotifier
{
    public function notify(Hospital $hospital, HospitalQuotationRequest $record): void
    {
        $recipients = $hospital->salespeople()->activeSalespeople()->get();
        if ($hospital->laboratory_id) {
            $central = User::where('is_active', true)
                ->whereHas('personnelProfile', fn ($q) => $q->where('laboratory_id', $hospital->laboratory_id)->where('employment_status', 'hired'))
                ->get()->filter(fn ($u) => ! $u->isSalesperson() && ! $u->hasAnyRole(['Cliente', 'Institucion']) && RequestQuotation::canCreate($u, $record->category));
            $recipients = $recipients->concat($central);
        }
        foreach ($recipients->unique('id') as $recipient) {
            if ($recipient->isBlockedByOrganization()) continue;
            $recipient->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'hospital_quotation_request',
                'data' => ['kind' => 'quotation_request_received', 'quotation_request_id' => $record->id,
                    'title' => 'Nueva solicitud de cotización', 'message' => $record->folio.' · '.$hospital->name,
                    'url' => route('admin.solicitudes.cotizacion.hospital-requests.index')]]);
        }
    }
}
