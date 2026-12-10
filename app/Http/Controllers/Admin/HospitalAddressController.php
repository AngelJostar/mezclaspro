<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Support\HospitalAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HospitalAddressController extends Controller
{
    public function edit(Institucion $institucion, Hospital $hospital)
    {
        abort_unless($institucion->hospitals()->whereKey($hospital->id)->exists(), 404);
        return response()->json([
            'hospital' => $hospital->name, 'address' => HospitalAddress::values($hospital),
            'previous_address' => $hospital->full_address, 'version' => HospitalAddress::version($hospital),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Institucion $institucion, Hospital $hospital)
    {
        abort_unless($institucion->hospitals()->whereKey($hospital->id)->exists(), 404);
        $request->validate(['version' => ['required', 'string', 'size:64']]);
        $address = HospitalAddress::validated($request);
        DB::transaction(function () use ($request, $institucion, $hospital, $address) {
            $locked = Hospital::whereKey($hospital->id)->lockForUpdate()->firstOrFail();
            abort_unless($institucion->hospitals()->whereKey($locked->id)->exists(), 404);
            abort_unless(hash_equals(HospitalAddress::version($locked), $request->input('version')), 409,
                'La dirección cambió mientras la editabas. Cierra y vuelve a abrir la ventana.');
            $locked->update($address);
        });
        return response()->json(['message' => 'Dirección guardada correctamente.']);
    }
}
