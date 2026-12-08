<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LabelReprintRequest;
use App\Models\Nutricionales\Solicitud;
use App\Models\Oncologicos\Mezcla;
use App\Services\LabelPrintingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LabelReprintController extends Controller
{
    public function __construct(private LabelPrintingService $labels) {}

    public function store(Request $request, string $type, int $document): RedirectResponse
    {
        $document = $this->document($request, $type, $document);
        $this->labels->requestReprint($document, $type, $request->user());

        return redirect($this->labels->labelPage($type, $document));
    }

    public function approve(Request $request, string $type, int $document, int $reprint): RedirectResponse
    {
        $document = $this->document($request, $type, $document);
        abort_unless($this->labels->canAuthorizeReprint($request->user()), 403);
        $pending = LabelReprintRequest::where('document_type', $type)->where('document_id', $document->getKey())
            ->findOrFail($reprint);
        $data = $request->validate(['password' => ['required', 'string', 'max:255']]);
        $this->labels->approveReprint($document, $pending, $request->user(), $data['password']);

        return redirect($this->labels->labelPage($type, $document))->with('label_status', 'Etiqueta adicional autorizada.');
    }

    private function document(Request $request, string $type, int $id): Model
    {
        abort_unless($this->labels->canRequestReprint($request->user())
            && $request->user()->can($this->labels->permissionFor($type)), 403);

        return match ($type) {
            LabelPrintingService::NUTRITION => Solicitud::findOrFail($id),
            LabelPrintingService::ONCOLOGY => Mezcla::findOrFail($id),
        };
    }
}
