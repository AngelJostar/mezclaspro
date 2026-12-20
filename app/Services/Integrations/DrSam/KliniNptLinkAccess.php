<?php

namespace App\Services\Integrations\DrSam;

use App\Models\ExternalMixtureRequest;
use App\Models\KliniNptLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class KliniNptLinkAccess
{
    private function requiresLink(Request $request): bool
    {
        return $request->user()->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken
            && $request->user()->tokenCan('npt-links:manage') && ! $request->user()->tokenCan('*');
    }

    public function denyNptCredential(Request $request): void
    {
        abort_if($this->requiresLink($request), 403);
    }

    public function checkOrderRead(Request $request, ExternalMixtureRequest $record): void
    {
        if (! $this->requiresLink($request)) return;
        $id = $request->header('X-Klini-Npt-Link');
        abort_unless(is_string($id) && Str::isUuid($id) && $request->user()->is_active
            && $record->catalog_type === 'npt' && $record->hospital?->external_code
            && $id === data_get($record->payload, 'klini_npt_link_id'), 403);
        if (Schema::hasColumn('klini_npt_links', 'klini_actor_reference')
            && KliniNptLink::whereKey($id)->where('status', 'revoked')->whereNotNull('klini_actor_reference')
                ->where('hospital_id', $record->hospital_id)->where('integration_user_id', $request->user()->getKey())->exists()) {
            return; // Read only the orders that were already sent under this exact link.
        }
        $this->check($request, $record->hospital->external_code);
    }

    public function check(Request $request, string $hospitalCode): void
    {
        $linkId = $request->header('X-Klini-Npt-Link');
        if ($linkId !== null) {
            abort_unless(Str::isUuid($linkId), 403);
        }
        $requiresLink = $this->requiresLink($request);
        if ($linkId === null && ! $requiresLink) {
            return;
        }
        abort_unless($linkId !== null && $requiresLink && Schema::hasTable('klini_npt_links'), 403, 'Se requiere el vínculo NPT aprobado.');
        abort_unless($request->user()->is_active, 403);

        $approved = KliniNptLink::query()
            ->where('integration_user_id', $request->user()->getKey())
            ->where('status', 'accepted')
            ->whereHas('hospital', fn ($query) => $query->where('external_code', $hospitalCode)->where('is_active', true)
                ->whereHas('nutriMedicineList', fn ($list) => $list->where('is_active', true)));
        if (Schema::hasColumn('klini_npt_links', 'klini_actor_reference')) {
            $approved->where(fn ($criteria) => $criteria
                ->where(fn ($old) => $old->whereNull('klini_npt_links.klini_actor_reference')
                    ->whereHas('hospital', fn ($hospital) => $hospital->whereRaw('UPPER(TRIM(hospitals.clues)) = klini_npt_links.clues')))
                ->orWhere(fn ($direct) => $direct->whereNotNull('klini_npt_links.klini_actor_reference')
                    ->whereHas('hospital', fn ($hospital) => $hospital->where('access_is_active', true))));
        } else {
            $approved->whereHas('hospital', fn ($hospital) => $hospital->whereRaw('UPPER(TRIM(hospitals.clues)) = klini_npt_links.clues'));
        }
        abort_unless($approved->whereKey($linkId)->exists(), 403, 'El vínculo NPT no está activo para este hospital.');
    }
}
