<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\KliniNptLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class KliniNptLinkController extends Controller
{
    private function principal(Request $request, string $ability = 'npt-links:manage'): int
    {
        $user = $request->user();
        abort_unless($user?->is_active && $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan($ability) && ! $user->tokenCan('*'), 403);

        return (int) $user->getKey();
    }

    public function hospitals(Request $request): JsonResponse
    {
        $this->principal($request, 'npt-links:activate');
        $data = $request->validate([
            'q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000',
            // Coincidencia exacta por CLUES para vincular hospitales por lote.
            'clues' => 'nullable|array|max:50', 'clues.*' => 'string|max:40',
        ]);
        $term = trim($data['q'] ?? '');
        $clues = collect($data['clues'] ?? [])->map(fn ($value) => strtoupper(trim($value)))->filter()->unique()->values();
        $rows = Hospital::query()->where('is_active', true)->where('access_is_active', true)
            ->when($term !== '', fn ($q) => $q->where(fn ($query) => $query
                ->where('name', 'like', '%'.$term.'%')->orWhere('municipality', 'like', '%'.$term.'%')
                ->orWhereHas('instituciones', fn ($org) => $org->where('nombre', 'like', '%'.$term.'%'))))
            ->when($clues->isNotEmpty(), fn ($q) => $q->whereIn(DB::raw('UPPER(TRIM(clues))'), $clues->all()))
            ->with('instituciones:id,nombre')->withExists(['nutriMedicineList as npt_available' => fn ($list) => $list->where('is_active', true)])
            ->orderBy('name')->orderBy('id')->simplePaginate($clues->isNotEmpty() ? 100 : 25);

        return response()->json(['data' => [
            'items' => $rows->getCollection()->map($this->hospitalSummary(...)),
            'more' => $rows->hasMorePages(),
        ]]);
    }

    public function hospital(Request $request, Hospital $hospital): JsonResponse
    {
        $this->principal($request, 'npt-links:activate');

        $hospital->load('instituciones:id,nombre');
        $hospital->npt_available = $hospital->nutriMedicineList()->where('is_active', true)->exists();

        return response()->json(['data' => $this->hospitalSummary($hospital)]);
    }

    private function hospitalSummary(Hospital $hospital): array
    {
        return [
            'id' => $hospital->id, 'name' => $hospital->name, 'municipality' => $hospital->municipality,
            'institutions' => $hospital->instituciones->pluck('nombre')->all(),
            'external_code' => $hospital->external_code, 'clues' => $hospital->clues,
            'npt_available' => (bool) $hospital->npt_available,
        ];
    }

    public function activate(Request $request): JsonResponse
    {
        $principal = $this->principal($request, 'npt-links:activate');
        $data = $request->validate([
            'id' => 'required|uuid', 'hospital_id' => 'required|integer|min:1',
            'klini_unit_reference' => 'required|string|max:80', 'klini_unit_name' => 'required|string|max:255',
            'klini_actor_reference' => 'required|string|max:80',
            'enable_npt' => 'required|boolean', 'expected_external_code' => 'nullable|required_if:enable_npt,true|string|max:100',
        ]);

        $result = DB::transaction(function () use ($principal, $data): array {
            $enableNpt = (bool) $data['enable_npt'];
            User::whereKey($principal)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $hospital = Hospital::whereKey($data['hospital_id'])->lockForUpdate()->firstOrFail();
            abort_if(Schema::hasTable('klini_hospital_link_revocations')
                && DB::table('klini_hospital_link_revocations')->where('id', $data['id'])->exists(), 409, 'El vínculo ya fue revocado.');
            $existing = DB::table('klini_hospital_links')->where('id', $data['id'])->first();
            if ($existing) {
                $npt = KliniNptLink::find($data['id']);
                abort_unless((int) $existing->integration_user_id === $principal && (int) $existing->hospital_id === (int) $hospital->id
                    && $existing->klini_unit_reference === $data['klini_unit_reference']
                    && $existing->klini_actor_reference === $data['klini_actor_reference']
                    && $enableNpt === ($npt !== null)
                    && (! $enableNpt || $hospital->external_code === ($data['expected_external_code'] ?? null)), 409);

                return $this->activationResult($existing, $npt, $hospital);
            }
            abort_unless($hospital->is_active && $hospital->access_is_active, 422, 'El hospital no tiene acceso activo.');
            abort_if($enableNpt && ! $hospital->nutriMedicineList()->where('is_active', true)->exists(), 422, 'El hospital no está habilitado para NPT.');
            $this->assertUnlinked($hospital, $principal, $data['klini_unit_reference']);
            abort_if(DB::table('klini_hospital_links')->where('hospital_id', $hospital->id)
                ->orWhere(fn ($q) => $q->where('integration_user_id', $principal)->where('klini_unit_reference', $data['klini_unit_reference']))
                ->exists(), 409, 'Ya existe un vínculo hospitalario.');
            $code = filled($hospital->external_code) ? $hospital->external_code : 'KL-NPT-'.strtoupper($data['id']);
            abort_if($enableNpt && $code !== ($data['expected_external_code'] ?? null), 409, 'El código del hospital cambió; vuelve a seleccionarlo.');
            if ($enableNpt && blank($hospital->external_code)) {
                abort_if(Hospital::withTrashed()->where('external_code', $code)->exists(), 409, 'El código de integración ya está ocupado.');
                $hospital->update(['external_code' => $code]);
            }

            $record = [
                'id' => $data['id'], 'hospital_id' => $hospital->id, 'integration_user_id' => $principal,
                'klini_unit_reference' => $data['klini_unit_reference'], 'klini_unit_name' => $data['klini_unit_name'],
                'klini_actor_reference' => $data['klini_actor_reference'], 'created_at' => now(), 'updated_at' => now(),
            ];
            DB::table('klini_hospital_links')->insert($record);

            $npt = $enableNpt ? KliniNptLink::create([
                'id' => $data['id'], 'hospital_id' => $hospital->id, 'integration_user_id' => $principal,
                'clues' => '', 'klini_unit_reference' => $data['klini_unit_reference'], 'klini_unit_name' => $data['klini_unit_name'],
                'klini_actor_reference' => $data['klini_actor_reference'], 'expires_at' => now(),
                'status' => 'accepted', 'decided_at' => now(),
            ]) : null;

            return $this->activationResult((object) $record, $npt, $hospital);
        });

        return response()->json(['data' => $result]);
    }

    public function revoke(Request $request, string $id): JsonResponse
    {
        $principal = $this->principal($request, 'npt-links:activate');
        abort_unless(Schema::hasTable('klini_hospital_link_revocations'), 503, 'Falta habilitar la revocación de vínculos hospitalarios.');
        $data = $request->validate([
            'hospital_id' => 'required|integer|min:1',
            'klini_unit_reference' => 'required|string|max:80',
            'klini_actor_reference' => 'required|string|max:80',
        ]);

        $result = DB::transaction(function () use ($id, $principal, $data): array {
            User::whereKey($principal)->where('is_active', true)->lockForUpdate()->firstOrFail();
            Hospital::withTrashed()->whereKey($data['hospital_id'])->lockForUpdate()->firstOrFail();
            $active = DB::table('klini_hospital_links')->where('id', $id)->lockForUpdate()->first();
            $archived = $active ? null : DB::table('klini_hospital_link_revocations')->where('id', $id)->first();
            $snapshot = $active ? (array) $active : ($archived ? json_decode($archived->link_snapshot, true, flags: JSON_THROW_ON_ERROR) : null);
            abort_unless($snapshot && (int) $snapshot['integration_user_id'] === $principal
                && (int) $snapshot['hospital_id'] === (int) $data['hospital_id']
                && $snapshot['klini_unit_reference'] === $data['klini_unit_reference'], 404);

            if ($active) {
                $npt = KliniNptLink::whereKey($id)->lockForUpdate()->first();
                if ($npt) {
                    abort_unless((int) $npt->hospital_id === (int) $data['hospital_id']
                        && (int) $npt->integration_user_id === $principal && $npt->klini_actor_reference !== null
                        && $npt->status === 'accepted', 409);
                    $npt->update(['status' => 'revoked']);
                }
                DB::table('klini_hospital_link_revocations')->insert([
                    'id' => $id, 'link_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                    'klini_actor_reference' => $data['klini_actor_reference'], 'revoked_at' => now(),
                ]);
                DB::table('klini_hospital_links')->where('id', $id)->delete();
            }

            return ['id' => $id, 'hospital_id' => (int) $snapshot['hospital_id'], 'status' => 'revoked', 'scope' => 'hospital'];
        });

        return response()->json(['data' => $result]);
    }

    private function activationResult(object $record, ?KliniNptLink $npt, Hospital $hospital): array
    {
        return [
            'id' => $record->id, 'hospital_link_id' => $record->id, 'hospital_id' => (int) $hospital->id,
            'scope' => 'hospital', 'status' => 'accepted', 'npt_enabled' => $npt !== null,
            'external_code' => $npt ? $hospital->external_code : null, 'decided_at' => $record->created_at,
        ];
    }

    private function assertUnlinked(Hospital $hospital, int $principal, string $localReference): void
    {
        abort_if(KliniNptLink::where(fn ($query) => $query->where('hospital_id', $hospital->id)
            ->orWhere(fn ($sameUnit) => $sameUnit->where('integration_user_id', $principal)
                ->where('klini_unit_reference', $localReference)))
            ->where(fn ($query) => $query->where('status', 'accepted')
                ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('expires_at', '>', now())))->exists(),
            409, 'Uno de los hospitales ya tiene una invitación vigente o un vínculo NPT aceptado.');
    }

    public function matches(Request $request): JsonResponse
    {
        $this->principal($request);
        $data = $request->validate(['clues' => 'required|string|max:40']);
        $hospitals = Hospital::query()->where('is_active', true)->whereHas('nutriMedicineList', fn ($q) => $q->where('is_active', true))
            ->whereRaw('UPPER(TRIM(clues)) = ?', [strtoupper(trim($data['clues']))])
            ->whereNotNull('external_code')->where('external_code', '<>', '')
            ->with('instituciones:id,nombre')->orderBy('id')->limit(20)->get();

        return response()->json(['data' => $hospitals->map(fn (Hospital $hospital) => [
            'external_code' => $hospital->external_code, 'name' => $hospital->name,
            'institutions' => $hospital->instituciones->pluck('nombre')->all(),
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $data = $request->validate([
            'id' => 'required|uuid', 'external_code' => 'required|string|max:100', 'clues' => 'required|string|max:40',
            'klini_unit_reference' => 'required|string|max:80', 'klini_unit_name' => 'required|string|max:255',
        ]);
        $data['clues'] = strtoupper(trim($data['clues']));
        $link = DB::transaction(function () use ($data, $principal): KliniNptLink {
            User::whereKey($principal)->lockForUpdate()->firstOrFail();
            $hospital = Hospital::where('external_code', $data['external_code'])->lockForUpdate()->firstOrFail();
            $existing = KliniNptLink::find($data['id']);
            if ($existing) {
                abort_unless((int) $existing->integration_user_id === $principal && (int) $existing->hospital_id === (int) $hospital->id
                    && $existing->klini_unit_reference === $data['klini_unit_reference']
                    && $existing->klini_unit_name === $data['klini_unit_name'] && $existing->clues === $data['clues'], 409);
                return $existing;
            }
            if (! $hospital->is_active || ! $hospital->nutriMedicineList()->where('is_active', true)->exists()
                || blank($data['clues']) || strtoupper(trim((string) $hospital->clues)) !== $data['clues']) {
                throw ValidationException::withMessages(['external_code' => 'El hospital no tiene un catálogo NPT activo o no coincide el CLUES.']);
            }
            $this->assertUnlinked($hospital, $principal, $data['klini_unit_reference']);

            return KliniNptLink::create([
                'id' => $data['id'], 'hospital_id' => $hospital->id, 'integration_user_id' => $principal,
                'clues' => $data['clues'], 'klini_unit_reference' => $data['klini_unit_reference'],
                'klini_unit_name' => $data['klini_unit_name'], 'expires_at' => now()->addDays(3), 'status' => 'pending',
            ]);
        });

        return $this->result($link);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->result(KliniNptLink::where('integration_user_id', $this->principal($request))->findOrFail($id));
    }

    private function result(KliniNptLink $link): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $link->id, 'status' => $link->effectiveStatus(),
            'external_code' => $link->hospital?->external_code, 'decided_at' => $link->decided_at?->toIso8601String(),
            'expires_at' => $link->klini_actor_reference !== null ? null : $link->expires_at->toIso8601String(), 'scope' => 'npt',
            'hospital_id' => (int) $link->hospital_id,
            'hospital_link_id' => $link->klini_actor_reference !== null ? $link->id : null,
        ]]);
    }
}
