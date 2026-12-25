<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Models\KliniNptLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;

/**
 * Alta desde Klini: crea la institución y el hospital (si no existen) y deja el vínculo aceptado.
 * El código interno (KLINI-H-/KLINI-I-) hace la operación repetible sin duplicar registros.
 * NPT se habilita en una llamada posterior, cuando el hospital ya tiene lista de Nutrición.
 */
class KliniHospitalProvisionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->is_active && $user->currentAccessToken() instanceof PersonalAccessToken
            && $user->tokenCan('npt-links:activate') && ! $user->tokenCan('*'), 403);
        $principal = (int) $user->getKey();

        $data = $request->validate([
            'id' => 'required|uuid',
            'klini_unit_reference' => 'required|string|max:30|regex:/^[A-Za-z0-9-]+$/',
            'klini_unit_name' => 'required|string|max:255',
            'klini_actor_reference' => 'required|string|max:80',
            'unit' => 'present|array',
            'unit.clues' => 'nullable|string|max:30',
            'unit.unit_type' => 'nullable|string|max:100',
            'unit.care_level' => 'nullable|string|max:100',
            'unit.state' => 'nullable|string|max:100',
            'unit.municipality' => 'nullable|string|max:150',
            'unit.address' => 'nullable|string|max:1000',
            'unit.latitude' => 'nullable|numeric|between:-90,90',
            'unit.longitude' => 'nullable|numeric|between:-180,180',
            'institution' => 'nullable|array',
            'institution.reference' => 'required_with:institution|string|max:30|regex:/^[A-Za-z0-9-]+$/',
            'institution.name' => 'required_with:institution|string|max:255',
            'institution.legal_name' => 'nullable|string|max:255',
        ]);

        $result = DB::transaction(function () use ($principal, $data): array {
            // El bloqueo del usuario técnico serializa altas simultáneas.
            User::whereKey($principal)->where('is_active', true)->lockForUpdate()->firstOrFail();

            $link = DB::table('klini_hospital_links')->where('integration_user_id', $principal)
                ->where('klini_unit_reference', $data['klini_unit_reference'])->first();

            if ($link) {
                $hospital = Hospital::whereKey($link->hospital_id)->lockForUpdate()->firstOrFail();
            } else {
                abort_if(Schema::hasTable('klini_hospital_link_revocations')
                    && DB::table('klini_hospital_link_revocations')->where('id', $data['id'])->exists(), 409, 'El vínculo ya fue revocado.');
                abort_if(DB::table('klini_hospital_links')->where('id', $data['id'])->exists(), 409, 'El identificador ya está en uso.');
                $hospital = $this->hospital($data);
                abort_if(DB::table('klini_hospital_links')->where('hospital_id', $hospital->id)->exists(), 409, 'El hospital ya está vinculado.');
                $record = [
                    'id' => $data['id'], 'hospital_id' => $hospital->id, 'integration_user_id' => $principal,
                    'klini_unit_reference' => $data['klini_unit_reference'], 'klini_unit_name' => $data['klini_unit_name'],
                    'klini_actor_reference' => $data['klini_actor_reference'], 'created_at' => now(), 'updated_at' => now(),
                ];
                DB::table('klini_hospital_links')->insert($record);
                $link = (object) $record;
            }

            $npt = KliniNptLink::find($link->id) ?? $this->enableNpt($link, $hospital);
            $npt = $npt?->status === 'accepted' ? $npt : null;

            return [
                'id' => $link->id, 'hospital_link_id' => $link->id, 'hospital_id' => (int) $hospital->id,
                'internal_key' => $hospital->internal_key, 'scope' => 'hospital', 'status' => 'accepted',
                'npt_enabled' => $npt !== null, 'external_code' => $npt ? $hospital->external_code : null,
                'decided_at' => $link->created_at,
            ];
        });

        return response()->json(['data' => $result]);
    }

    private function hospital(array $data): Hospital
    {
        $key = 'KLINI-H-'.$data['klini_unit_reference'];
        $hospital = Hospital::withTrashed()->where('internal_key', $key)->lockForUpdate()->first();

        if ($hospital) {
            abort_if($hospital->trashed(), 409, 'El hospital fue eliminado en MezclasPro.');
        } else {
            $role = Role::query()->where('guard_name', 'web')->whereIn('name', ['Institucion', 'Cliente'])
                ->orderByRaw("CASE WHEN name = 'Institucion' THEN 0 ELSE 1 END")->first();
            abort_unless($role, 422, 'No existe el rol Institucion requerido para crear el acceso.');

            $unit = $data['unit'];
            $clues = strtoupper(trim((string) ($unit['clues'] ?? '')));
            $this->assertNotDuplicated($data, $clues);
            $hospital = Hospital::create([
                'name' => $data['klini_unit_name'], 'internal_key' => $key, 'clues' => $clues ?: null,
                'unit_type' => $unit['unit_type'] ?? null, 'care_level' => $unit['care_level'] ?? null,
                'state' => $unit['state'] ?? null, 'municipality' => $unit['municipality'] ?? null,
                'country' => 'México', 'adress' => (string) ($unit['address'] ?? ''),
                'latitude' => $unit['latitude'] ?? null, 'longitude' => $unit['longitude'] ?? null,
                'service_nutrition' => true, 'service_lines_configured' => true,
                'is_active' => true, 'access_is_active' => true,
            ]);
            $this->createAccess($hospital, $data['klini_unit_reference'], $role);
        }

        if (! empty($data['institution'])) {
            $this->institution($data['institution'])->hospitals()->syncWithoutDetaching([$hospital->id]);
        }

        return $hospital;
    }

    /**
     * Si ya hay un hospital sin vincular con la misma CLUES, o con el mismo nombre en la misma
     * institución, no se crea otro: hay que vincular el existente.
     */
    private function assertNotDuplicated(array $data, string $clues): void
    {
        $unlinked = fn ($query) => $query
            ->whereNotIn('hospitals.id', DB::table('klini_hospital_links')->select('hospital_id'))
            ->whereNotIn('hospitals.id', KliniNptLink::where('status', 'accepted')->select('hospital_id'));

        $match = $clues === '' ? null
            : Hospital::query()->tap($unlinked)->whereRaw('UPPER(TRIM(clues)) = ?', [$clues])->first();

        if (! $match) {
            // Sin institución en Klini se compara contra todos los hospitales.
            $candidates = empty($data['institution'])
                ? Hospital::query()
                : $this->findInstitution($data['institution'])?->hospitals();
            $name = $this->normalize($data['klini_unit_name']);
            $match = $candidates?->tap($unlinked)->get()
                ->first(fn (Hospital $hospital) => $this->normalize($hospital->name) === $name);
        }

        abort_if($match, 409, $match ? "Ya existe el hospital \"{$match->name}\" (#{$match->id}) en MezclasPro. Vincúlalo desde Vínculos hospitalarios." : '');
    }

    private function normalize(string $name): string
    {
        return Str::of($name)->ascii()->lower()->squish()->toString();
    }

    private function findInstitution(array $data): ?Institucion
    {
        return Institucion::where('internal_key', 'KLINI-I-'.$data['reference'])->lockForUpdate()->first()
            ?? Institucion::whereNull('internal_key')
                ->whereRaw('UPPER(TRIM(nombre)) = ?', [mb_strtoupper(trim($data['name']))])->orderBy('id')->first();
    }

    /** Se reconoce por código interno; la primera vez adopta una institución con el mismo nombre. */
    private function institution(array $data): Institucion
    {
        $key = 'KLINI-I-'.$data['reference'];
        $institution = $this->findInstitution($data);

        if (! $institution) {
            $institution = new Institucion([
                'nombre' => $data['name'], 'razon_social' => $data['legal_name'] ?? $data['name'], 'is_active' => true,
            ]);
        }
        if (blank($institution->internal_key)) {
            $institution->internal_key = $key;
        }
        $institution->save();

        return $institution;
    }

    /** Cuenta hospitalaria igual a la del alta manual; la contraseña se consulta o cambia en MezclasPro. */
    private function createAccess(Hospital $hospital, string $reference, Role $role): void
    {
        $username = 'klini.h'.$reference;
        while (User::where('username', $username)->orWhere('training_username', $username)->exists()) {
            $username = 'klini.h'.$reference.'.'.Str::lower(Str::random(4));
        }
        $password = Str::password(14, symbols: false);

        User::create([
            'name' => $hospital->name, 'lastname' => '', 'username' => $username,
            'password' => Hash::make($password), 'credential_password' => $password,
            'training_username' => User::suggestTrainingUsername($username),
            'training_password' => Hash::make($password), 'training_credential_password' => $password,
            'hospital_id' => $hospital->id, 'is_active' => true,
        ])->assignRole($role);
    }

    private function enableNpt(object $link, Hospital $hospital): ?KliniNptLink
    {
        if (! $hospital->is_active || ! $hospital->access_is_active
            || ! $hospital->nutriMedicineList()->where('is_active', true)->exists()
            || KliniNptLink::where('hospital_id', $hospital->id)->where('status', 'accepted')->exists()) {
            return null;
        }

        if (blank($hospital->external_code)) {
            $code = 'KL-NPT-'.strtoupper($link->id);
            abort_if(Hospital::withTrashed()->where('external_code', $code)->exists(), 409, 'El código de integración ya está ocupado.');
            $hospital->update(['external_code' => $code]);
        }

        return KliniNptLink::create([
            'id' => $link->id, 'hospital_id' => $hospital->id, 'integration_user_id' => $link->integration_user_id,
            'clues' => '', 'klini_unit_reference' => $link->klini_unit_reference, 'klini_unit_name' => $link->klini_unit_name,
            'klini_actor_reference' => $link->klini_actor_reference, 'expires_at' => now(),
            'status' => 'accepted', 'decided_at' => now(),
        ]);
    }
}
