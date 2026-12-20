<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\KliniNptLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KliniNptLinkInboxController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->is_active && $request->user()->hasRole('Super Admin'), 403);

        return view('admin.klini-npt-links.index', [
            'links' => KliniNptLink::with('hospital')->latest()->orderBy('id')->paginate(25),
        ]);
    }

    public function decide(Request $request, KliniNptLink $link)
    {
        abort_unless($request->user()?->is_active && $request->user()->hasRole('Super Admin'), 403);
        $action = $request->validate(['decision' => 'required|in:accepted,rejected'])['decision'];
        DB::transaction(function () use ($request, $link, $action): void {
            $hospital = Hospital::whereKey($link->hospital_id)->lockForUpdate()->firstOrFail();
            $current = KliniNptLink::whereKey($link->id)->lockForUpdate()->firstOrFail();
            if ($current->status === $action) {
                return;
            }
            abort_unless($current->effectiveStatus() === 'pending', 409, 'Esta invitación ya no está pendiente.');
            if ($action === 'accepted') {
                abort_unless($hospital->is_active && $hospital->nutriMedicineList()->where('is_active', true)->exists() && filled($hospital->external_code)
                    && strtoupper(trim((string) $hospital->clues)) === $current->clues
                    && $hospital->users()->where('is_active', true)->exists(),
                    422, 'El hospital necesita el mismo CLUES, catálogo NPT y una cuenta hospitalaria activa.');
            }
            $current->update(['status' => $action, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        });

        return back()->with('status', $action === 'accepted' ? 'Vínculo NPT aceptado.' : 'Invitación rechazada.');
    }
}
