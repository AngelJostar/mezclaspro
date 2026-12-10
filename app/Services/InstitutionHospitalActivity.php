<?php

namespace App\Services;

use App\Models\Hospital;
use App\Models\HospitalConciliationSubmission;
use App\Models\Nutricionales\Solicitud;
use App\Models\Oncologicos\SolicitudOnco;
use Illuminate\Support\Collection;

class InstitutionHospitalActivity
{
    /** One row per visible hospital, including hospitals without operations. */
    public function summary(array $hospitalIds): Collection
    {
        $hospitals = Hospital::whereIn('id', $hospitalIds)->orderBy('name')->get(['id', 'name']);
        if ($hospitals->isEmpty()) return collect();

        $nutrition = Solicitud::query()->forHospitalIds($hospitalIds)
            ->leftJoin('users as author', 'author.id', '=', 'solicituds.user_id')
            ->selectRaw('COALESCE(solicituds.hospital_id, author.hospital_id) AS owner_id, COUNT(*) AS total')
            ->groupByRaw('COALESCE(solicituds.hospital_id, author.hospital_id)')->pluck('total', 'owner_id');
        $oncology = SolicitudOnco::whereIn('hospital_id', $hospitalIds)->whereIn('tipo_solicitud', ['oncologicos', 'antibioticos'])
            ->selectRaw('hospital_id, tipo_solicitud, COUNT(*) AS total')->groupBy('hospital_id', 'tipo_solicitud')->get()->groupBy('hospital_id');
        $exchanges = HospitalConciliationSubmission::whereIn('hospital_id', $hospitalIds)
            ->selectRaw('hospital_id, direction, COUNT(*) AS total')->groupBy('hospital_id', 'direction')->get()->groupBy('hospital_id');

        return $hospitals->map(function ($hospital) use ($nutrition, $oncology, $exchanges) {
            $types = $oncology->get($hospital->id, collect())->pluck('total', 'tipo_solicitud');
            $directions = $exchanges->get($hospital->id, collect())->pluck('total', 'direction');
            return ['hospital' => $hospital, 'nutricionales' => (int) $nutrition->get($hospital->id, 0),
                'oncologicos' => (int) $types->get('oncologicos', 0), 'antibioticos' => (int) $types->get('antibioticos', 0),
                'sent' => (int) $directions->get('sent', 0), 'received' => (int) $directions->get('received', 0)];
        });
    }
}
