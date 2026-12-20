<?php

namespace App\Http\Controllers;

use App\Services\Integrations\PurchaseOrders\FarmasomaBuyerLinkRequests;
use App\Services\Integrations\PurchaseOrders\PurchaseOrderSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FarmasomaBuyerLinkRequestController extends Controller
{
    public function index(Request $request, FarmasomaBuyerLinkRequests $requests, PurchaseOrderSyncService $orders): View
    {
        $user = $request->user();
        abort_if($user->isInstitutionAccount(), 403);

        return view('profile.farmasoma-links', [
            'requests' => $requests->inbox($user),
            'canAccept' => $orders->isEligible($user),
        ]);
    }

    public function decide(Request $request, string $linkRequest, FarmasomaBuyerLinkRequests $requests, PurchaseOrderSyncService $orders): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isInstitutionAccount(), 403);
        $data = $request->validate(['decision' => ['required', 'in:accepted,rejected']]);
        $target = redirect()->route('profile.farmasoma-links.index');

        if ($data['decision'] === 'accepted' && ! $orders->isEligible($user)) {
            return $target->withErrors(['decision' => 'Para aceptar debes tener rol Admin y el puesto actual Responsable sanitario.']);
        }

        $status = $requests->decide($user, $linkRequest, $data['decision']);
        if ($status === 'accepted') {
            return $target->with('farmasoma_link_status', 'Vínculo confirmado en Farmasoma.');
        }

        if ($status === 'rejected') {
            return $target->with('farmasoma_link_status', 'La solicitud quedó rechazada en Farmasoma.');
        }

        $message = match ($status) {
            'cancelled' => 'La solicitud fue cancelada desde Farmasoma.',
            'expired' => 'La solicitud venció. El administrador de Farmasoma puede enviar otra.',
            'ineligible' => 'Farmasoma no pudo confirmar el vínculo. Revisa con el administrador que la cuenta compradora siga autorizada.',
            default => 'No se pudo confirmar la decisión en Farmasoma. Actualiza la bandeja y vuelve a intentarlo si la solicitud sigue pendiente.',
        };

        return $target->withErrors(['decision' => $message]);
    }
}
