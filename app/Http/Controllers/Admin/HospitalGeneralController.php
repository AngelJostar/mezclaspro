<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Models\Oncologicos\Laboratory;
use App\Models\User;
use App\Support\HospitalAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HospitalGeneralController extends Controller
{
    public function edit(Request $request, Institucion $institucion, Hospital $hospital)
    {
        $this->checkHospital($institucion, $hospital);
        $laboratories = Laboratory::where('activo', true)->orWhere('id', $hospital->laboratory_id)->orderBy('nombre')->get();
        $accessUser = $request->user()->can('usuarios') ? $this->accounts($hospital)->orderByDesc('is_active')->orderBy('id')->first() : null;
        $prefill = $hospital->attributesToArray();
        $prefill['name_hp'] = $hospital->name;
        $prefill['coordinates'] = $hospital->latitude !== null && $hospital->longitude !== null
            ? $hospital->latitude.', '.$hospital->longitude : '';
        $prefill['access_username'] = $accessUser?->username;
        foreach (['oncology', 'antibiotics', 'nutrition'] as $service) $prefill['service_'.$service] = $hospital->offersService($service);

        return response()->view('admin.hospitals.create', [
            'institucion' => $institucion, 'hospital' => $hospital, 'laboratories' => $laboratories,
            'prefill' => $prefill, 'accessUser' => $accessUser, 'hospitalVersion' => $this->version($hospital),
            'formAction' => route('admin.instituciones.hospitals.general.update', [$institucion, $hospital]),
            'cancelRoute' => route('admin.instituciones.hospitals', $institucion),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Institucion $institucion, Hospital $hospital)
    {
        $this->checkHospital($institucion, $hospital);
        $canEditAccess = $request->user()->can('usuarios');
        abort_if(!$canEditAccess && ($request->filled('access_username') || $request->filled('access_password') || $request->filled('access_user_id')), 403);
        $account = $request->filled('access_user_id') ? $this->accounts($hospital)->findOrFail($request->input('access_user_id')) : null;
        if ($request->boolean('use_institution_fiscal_data')) {
            $request->merge([
                'fiscal_name' => $request->input('fiscal_name') ?: ($institucion->razon_social ?: $institucion->nombre),
                'rfc' => $request->input('rfc') ?: $institucion->rfc,
                'billing_phone' => $request->input('billing_phone') ?: $institucion->telefono,
            ]);
        }
        $data = $request->validate([
            'hospital_version' => ['required', 'string', 'size:64'],
            'name_hp' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:100'],
            'internal_key' => ['nullable', 'string', 'max:50', Rule::unique('hospitals', 'internal_key')->ignore($hospital->id)],
            'unit_type' => ['required', 'string', 'max:100'], 'care_level' => ['nullable', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
            'fiscal_name' => ['nullable', 'string', 'max:255'], 'rfc' => ['nullable', 'string', 'max:20'],
            'fiscal_regime' => ['nullable', 'string', 'max:255'], 'cfdi_use' => ['nullable', 'string', 'max:255'],
            'billing_email' => ['nullable', 'email', 'max:150'], 'billing_phone' => ['nullable', 'string', 'max:30'],
            'clues' => ['nullable', 'string', 'max:30'], 'free_text' => ['nullable', 'string', 'max:10000'],
            'google_maps_url' => ['nullable', 'url:http,https', 'max:2048'], 'coordinates' => ['nullable', 'string', 'max:80'],
            'address_changed' => ['nullable', 'boolean'],
            'contact_name' => ['nullable', 'string', 'max:150'], 'contact_position' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:150'],
            'reception_hours' => ['nullable', 'string', 'max:100'], 'operation_days' => ['nullable', 'array'],
            'operation_days.*' => ['string', 'distinct', Rule::in(['Lunes', 'Martes', 'Miercoles', 'Jueves', 'Viernes', 'Sabado', 'Domingo'])],
            'service_oncology' => ['required', 'boolean'], 'service_antibiotics' => ['required', 'boolean'], 'service_nutrition' => ['required', 'boolean'],
            'laboratory_id' => ['nullable', 'integer', Rule::exists('laboratories', 'id')->where(fn ($q) => $q->where('activo', true)->orWhere('id', $hospital->laboratory_id))],
            'access_username' => [$account ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($account?->id), Rule::unique('users', 'training_username')],
            'access_password' => ['nullable', 'string', 'min:8', 'max:20'],
        ]);
        $address = $request->boolean('address_changed') ? HospitalAddress::validated($request) : [];
        $coordinates = trim((string) ($data['coordinates'] ?? ''));
        $lat = $lng = null;
        if ($coordinates !== '') {
            $parts = explode(',', $coordinates);
            $lat = count($parts) === 2 ? filter_var(trim($parts[0]), FILTER_VALIDATE_FLOAT) : false;
            $lng = count($parts) === 2 ? filter_var(trim($parts[1]), FILTER_VALIDATE_FLOAT) : false;
            if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) {
                throw ValidationException::withMessages(['coordinates' => 'Captura las coordenadas con formato latitud, longitud y valores válidos.']);
            }
        }
        if (!$account && ($request->filled('access_username') || $request->filled('access_password'))) {
            $request->validate(['access_username' => ['required'], 'access_password' => ['required']]);
        }
        DB::transaction(function () use ($request, $institucion, $hospital, $data, $address, $lat, $lng, $account) {
            $hospital = Hospital::whereKey($hospital->id)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($this->version($hospital), $data['hospital_version']), 409,
                'La información del hospital cambió. Cierra y vuelve a abrir el formato para cargar los datos actuales.');
            $fields = collect($data)->except(['hospital_version', 'name_hp', 'coordinates', 'address_changed', 'access_username', 'access_password'])->all();
            $hospital->update(array_merge($fields, $address, ['name' => $data['name_hp'],
                'operation_days' => $data['operation_days'] ?? [], 'service_lines_configured' => true,
                'latitude' => $lat, 'longitude' => $lng]));
            if ($account) {
                $account->username = $data['access_username'];
                if ($request->filled('access_password')) {
                    $account->password = Hash::make($data['access_password']);
                    $account->credential_password = $data['access_password'];
                }
                $account->save();
            } elseif ($request->filled('access_username')) {
                $account = User::create(['name' => $hospital->short_name ?: $hospital->name,
                    'username' => $data['access_username'], 'password' => Hash::make($data['access_password']),
                    'credential_password' => $data['access_password'], 'hospital_id' => $hospital->id,
                    'training_username' => User::suggestTrainingUsername($data['access_username']),
                    'training_password' => Hash::make($data['access_password']), 'training_credential_password' => $data['access_password'],
                    'is_active' => $hospital->is_active]);
                $account->assignRole('Institucion');
            }
        });
        return response()->json(['message' => 'Información del hospital guardada.',
            'redirect' => route('admin.instituciones.hospitals', $institucion)]);
    }

    private function accounts(Hospital $hospital)
    {
        return $hospital->users()->whereHas('roles', fn ($q) => $q->whereIn('name', ['Cliente', 'Institucion'])->where('guard_name', 'web'));
    }

    private function checkHospital(Institucion $institution, Hospital $hospital): void
    {
        abort_unless($institution->hospitals()->whereKey($hospital->id)->exists(), 404);
    }

    private function version(Hospital $hospital): string
    {
        return hash('sha256', json_encode($hospital->getAttributes(), JSON_THROW_ON_ERROR));
    }
}
