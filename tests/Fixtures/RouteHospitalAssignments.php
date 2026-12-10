<?php

namespace Tests\Fixtures;

use App\Models\DistributionRoute;
use App\Models\Institucion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

class RouteHospitalAssignments
{
    public static function seed(): array
    {
        $fixture = InstitutionHospitalFields::seed();
        Schema::table('distribution_routes', fn (Blueprint $table) => $table->string('route_type')->default('vehicular'));
        $fixture['route']->refresh(); $fixture['nextRoute']->refresh();
        $free = HospitalCredentialList::hospital('Hospital disponible');
        $free->update(['latitude' => 19.4, 'longitude' => -99.1]);
        $inactive = HospitalCredentialList::hospital('Hospital inactivo sin ruta');
        $inactive->update(['is_active' => false]);
        $orphan = HospitalCredentialList::hospital('Hospital sin institución');
        $fixture['institution']->hospitals()->attach([$free->id, $inactive->id, $fixture['otherHospital']->id]);
        $secondInstitution = Institucion::create(['nombre' => 'Institución adicional']);
        $secondInstitution->hospitals()->attach($free);
        $emptyInstitution = Institucion::create(['nombre' => 'Institución vacía']);
        return $fixture + compact('free', 'inactive', 'orphan', 'secondInstitution', 'emptyInstitution');
    }

    public static function renderIndex(): string
    {
        $routes = DistributionRoute::with(['hospitals', 'messengers'])->withCount('hospitals')->get();
        return view('admin.distribution.routes.index', [
            'sort' => 'id', 'direction' => 'asc', 'laboratories' => collect(), 'selectedLaboratory' => null,
            'distributionRoutes' => new LengthAwarePaginator($routes, $routes->count(), 10),
            'editingRoute' => null, 'mobileMessengers' => collect(), 'routeHospitals' => collect(),
        ])->render();
    }
}
