<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DistributionRoute;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Support\HospitalMapCoordinates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DistributionRouteHospitalController extends Controller
{
    public static function canManage(): bool
    {
        $user = auth()->user();
        return $user && ! $user->hasAnyRole(['Cliente', 'Institucion'])
            && ($user->hasRole('Super Admin') || $user->checkPermissionTo('menu.distribucion'));
    }

    public function edit(DistributionRoute $distributionRoute)
    {
        abort_unless(self::canManage(), 403);
        $this->ensureOpen($distributionRoute);
        $hospitals = Hospital::with(['instituciones:id,nombre', 'distributionRoutes:id,name,code'])->orderBy('name')->get();
        $institutions = Institucion::orderBy('nombre')->get(['id', 'nombre'])->map(fn ($institution) => [
            'id' => $institution->id, 'name' => $institution->nombre,
            'hospital_ids' => $hospitals->filter(fn ($hospital) => $hospital->instituciones->contains('id', $institution->id))->pluck('id')->values(),
        ]);
        $unlinked = $hospitals->filter(fn ($hospital) => $hospital->instituciones->isEmpty())->pluck('id')->values();
        if ($unlinked->isNotEmpty()) $institutions->push(['id' => 'unlinked', 'name' => 'Hospitales sin institución', 'hospital_ids' => $unlinked]);
        $snapshot = $hospitals->map(fn ($hospital) => $hospital->distributionRoutes->firstWhere('id', $distributionRoute->id)?->pivot)->filter();

        return response()->json([
            'route' => ['id' => $distributionRoute->id, 'name' => $distributionRoute->name, 'category' => $distributionRoute->code],
            'version' => $this->version($distributionRoute, $snapshot),
            'institutions' => $institutions,
            'hospitals' => $hospitals->map(function ($hospital) use ($distributionRoute) {
                $assigned = $hospital->distributionRoutes->contains('id', $distributionRoute->id);
                $otherRoute = $hospital->distributionRoutes->contains(fn ($route) => $route->id !== $distributionRoute->id);
                $missingCoordinates = $distributionRoute->route_type === 'dron' && ! HospitalMapCoordinates::hasStoredCoordinates($hospital);
                return [
                    'id' => $hospital->id, 'name' => $hospital->name, 'assigned' => $assigned,
                    'route_names' => $hospital->distributionRoutes->map(fn ($route) => $route->name.' · '.$route->code)->join(', '),
                    // An existing stop can always be deselected, including legacy inconsistent records.
                    'selectable' => $assigned || (! $otherRoute && ! $missingCoordinates),
                    'disabled_reason' => ! $assigned && $otherRoute ? 'Asignado a otra ruta'
                        : (! $assigned && $missingCoordinates ? 'Faltan coordenadas para la ruta de dron' : null),
                ];
            }),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, DistributionRoute $distributionRoute)
    {
        abort_unless(self::canManage(), 403);
        $this->ensureOpen($distributionRoute);
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'],
            'hospital_ids' => ['required', 'array', 'min:1', 'max:10000'],
            'hospital_ids.*' => ['required', 'integer', 'distinct', 'exists:hospitals,id'],
        ], ['hospital_ids.required' => 'Selecciona al menos un hospital para la ruta.']);
        $selected = array_map('intval', $data['hospital_ids']);
        DB::transaction(function () use ($distributionRoute, $selected, $data) {
            $currentIds = $distributionRoute->hospitals()->pluck('hospitals.id')->all();
            // Hospital locks coordinate with the existing route and institution editors.
            $hospitals = Hospital::whereKey(array_unique([...$currentIds, ...$selected]))->orderBy('id')->lockForUpdate()->get();
            $route = DistributionRoute::whereKey($distributionRoute->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpen($route);
            $stops = DB::table('distribution_route_hospital')->where('distribution_route_id', $route->id)
                ->orderBy('hospital_id')->lockForUpdate()->get();
            abort_unless(hash_equals($this->version($route, $stops), $data['version']), 409,
                'La ruta cambió mientras la editabas. Vuelve a cargar los hospitales antes de guardar.');
            abort_unless($hospitals->whereIn('id', $selected)->count() === count($selected), 422, 'Uno de los hospitales ya no está disponible.');
            $assignedElsewhere = DB::table('distribution_route_hospital')
                ->whereIn('hospital_id', $selected)->where('distribution_route_id', '!=', $route->id)->lockForUpdate()->pluck('hospital_id');
            if ($assignedElsewhere->isNotEmpty()) {
                throw ValidationException::withMessages(['hospital_ids' => 'Estos hospitales ya pertenecen a otra ruta: '
                    .$hospitals->whereIn('id', $assignedElsewhere)->pluck('name')->join(', ').'.']);
            }
            if ($route->route_type === 'dron') {
                $missing = $hospitals->whereIn('id', $selected)->reject(fn ($hospital) => HospitalMapCoordinates::hasStoredCoordinates($hospital));
                if ($missing->isNotEmpty()) throw ValidationException::withMessages([
                    'hospital_ids' => 'La ruta de dron requiere coordenadas registradas en: '.$missing->pluck('name')->join(', ').'.',
                ]);
            }
            $stops = $stops->keyBy('hospital_id');
            $lastOrder = (int) $stops->max('stop_order');
            $assignments = [];
            foreach ($selected as $id) {
                $assignments[$id] = $stops->has($id) ? [] : ['stop_order' => ++$lastOrder];
            }
            // Keep order, completion times and route metadata; only add/remove membership.
            $route->hospitals()->sync($assignments);
        });
        return response()->json(['message' => 'Hospitales en ruta actualizados correctamente.']);
    }

    private function ensureOpen(DistributionRoute $route): void
    {
        abort_if($route->status === DistributionRoute::STATUS_COMPLETED, 409, 'Esta ruta está cerrada y no se puede editar.');
    }

    private function version(DistributionRoute $route, iterable $stops): string
    {
        $snapshot = collect($stops)->map(fn ($stop) => [
            'hospital_id' => (int) $stop->hospital_id, 'stop_order' => (int) $stop->stop_order,
            'completed_at' => $stop->completed_at === null ? null : (string) $stop->completed_at,
        ])->sortBy('hospital_id')->values();
        return hash('sha256', json_encode([$route->status, $route->route_type, $snapshot], JSON_THROW_ON_ERROR));
    }
}
