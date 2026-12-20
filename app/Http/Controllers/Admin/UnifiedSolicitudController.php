<?php

namespace App\Http\Controllers\Admin;

use App\Exports\UnifiedSolicitudesExport;
use App\Http\Controllers\Controller;
use App\Models\DistributionDeliverySchedule;
use App\Models\MixtureAdjustment;
use App\Models\Nutricionales\Solicitud as NutritionSolicitud;
use App\Models\Oncologicos\Mezcla;
use App\Models\Oncologicos\SolicitudOnco;
use App\Support\SolicitudStatusFilter;
use App\Support\SolicitudMessageFilter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class UnifiedSolicitudController extends Controller
{
    public function index(Request $request)
    {
        $data = $this->listData($request);

        if ($request->header('X-Preparation-Refresh') === '1') {
            $html = view('admin.solicitudes._table-rows', $data)->render();
            $response = response($html)->header('X-Preparation-Snapshot', '1');
            $response->setPrivate()->setVary('X-Preparation-Refresh')->setEtag(hash('sha256', $html));
            $response->isNotModified($request);

            return $response;
        }

        return view('admin.solicitudes.index', $data);
    }

    public function exportarExcel(Request $request)
    {
        $data = $this->listData($request);

        return Excel::download(new UnifiedSolicitudesExport($data['requests']), 'solicitudes_todas.xlsx');
    }

    private function listData(Request $request): array
    {
        $user = $request->user();
        $canViewNutrition = $user->can('nutricionales_solicitudes_index');
        $canViewOncology = $user->can('oncologicos_solicitudes_index');

        abort_unless($canViewNutrition || $canViewOncology, 403);

        $isHospitalUser = $user->hasAnyRole(['Cliente', 'Institucion']);
        $selectedType = $user->isInstitutionAccount() && in_array($request->query('tipo'), ['nutricionales', 'oncologicos', 'antibioticos'], true)
            ? $request->query('tipo') : 'todas';
        $requests = collect();
        $statusFilter = SolicitudStatusFilter::normalize($request->query('estado'));

        if ($canViewNutrition) {
            $nutritionQuery = NutritionSolicitud::query()
                ->with(['hospital.instituciones', 'hospital.nutriMedicineList.distributor', 'user.hospital.instituciones', 'user.hospital.nutriMedicineList.distributor', 'solicitud_detail', 'solicitud_patient', 'adjustment', 'quotation']);

            if ($isHospitalUser) {
                $nutritionQuery->forRequestUser($user);
            }

            $requests = $requests->concat(
                $nutritionQuery->get()->map(function (NutritionSolicitud $solicitud) {
                    if (!$solicitud->hospital) $solicitud->setRelation('hospital', $solicitud->user?->hospital);
                    $patient = trim(implode(' ', array_filter([
                        $solicitud->solicitud_patient?->nombre_paciente,
                        $solicitud->solicitud_patient?->apellidos_paciente,
                    ])));

                    return [
                        'type' => 'nutricionales',
                        'type_label' => 'Nutricional',
                        'model' => $solicitud,
                        'mixture' => null,
                        'id' => $solicitud->id,
                        'request_id' => $solicitud->id,
                        'hospital_id' => $solicitud->hospital_id,
                        'hospital' => $solicitud->hospital?->name ?? 'Sin hospital',
                        'patient' => $patient ?: 'Sin paciente',
                        'requested_at' => $solicitud->created_at,
                        'delivery_at' => $this->parseDate($solicitud->solicitud_detail?->fecha_hora_entrega),
                        'status' => $solicitud->estado ?: 'Pendiente',
                        'remission' => $solicitud->remision,
                        'lot' => $solicitud->lote,
                        'has_subdistributor_remission' => (bool) $solicitud->hospital?->nutriMedicineList?->distributor,
                        'url' => route('admin.nutricionales.solicitudes.edit', $solicitud),
                    ];
                })
            );
        }

        if ($canViewOncology) {
            $oncologyQuery = SolicitudOnco::query()
                ->with([
                    'hospital.instituciones',
                    'hospital.oncoMedicineList.distributor',
                    'hospital.antibioticMedicineList.distributor',
                    'user',
                    'quotation',
                    'mezclas' => fn ($query) => $query
                        ->select('id', 'solicitud_id', 'lote', 'estado', 'remision', 'fecha_entrega', 'production_attempt', 'adjustment_id')
                        ->with('adjustment')
                        ->orderBy('id'),
                ])
                ->whereIn('tipo_solicitud', ['oncologicos', 'antibioticos']);

            if ($isHospitalUser) {
                $oncologyQuery->whereIn('hospital_id', $user->portalHospitalIds());
            }

            $requests = $requests->concat(
                $oncologyQuery->get()->flatMap(function (SolicitudOnco $solicitud) {
                    $type = $solicitud->tipo_solicitud === 'antibioticos'
                        ? 'antibioticos'
                        : 'oncologicos';

                    $mixtures = $solicitud->mezclas->isNotEmpty()
                        ? $solicitud->mezclas
                        : collect([null]);

                    $solicitud->mezclas->each(
                        fn (Mezcla $mezcla) => $mezcla->setRelation('solicitud', $solicitud)
                    );

                    $priceList = $type === 'antibioticos'
                        ? $solicitud->hospital?->antibioticMedicineList
                        : $solicitud->hospital?->oncoMedicineList;

                    return $mixtures->map(fn (?Mezcla $mezcla) => [
                        'type' => $type,
                        'type_label' => $type === 'antibioticos' ? 'Antibiotico' : 'Oncologica',
                        'model' => $solicitud,
                        'mixture' => $mezcla,
                        'id' => $mezcla?->id,
                        'request_id' => $solicitud->id,
                        'hospital_id' => $solicitud->hospital_id,
                        'hospital' => $solicitud->hospital?->name ?? 'Sin hospital',
                        'patient' => $solicitud->nombre_paciente ?: 'Sin paciente',
                        'requested_at' => $solicitud->created_at,
                        'delivery_at' => $mezcla?->fecha_entrega ?? $solicitud->fecha_entrega,
                        'status' => $mezcla?->operational_status ?? ($solicitud->estado ?: 'pendiente'),
                        'remission' => $mezcla?->remision,
                        'lot' => $mezcla?->lote,
                        'has_subdistributor_remission' => (bool) $priceList?->distributor,
                        'url' => $mezcla
                            ? route('admin.oncologicos.mezclas.show', $mezcla)
                            : route('admin.oncologicos.solicitudes.edit', $solicitud),
                    ]);
                })
            );
        }

        if ($selectedType !== 'todas') $requests = $requests->where('type', $selectedType)->values();

        $pendingApprovalCount = $requests
            ->filter(fn (array $row) => SolicitudStatusFilter::matches(
                SolicitudStatusFilter::PENDING,
                $row['status']
            ))
            ->count();

        $adjustmentPendingCount = $requests->filter(function (array $row) {
            $target = $row['mixture'] ?? ($row['type'] === 'nutricionales' ? $row['model'] : null);

            return SolicitudStatusFilter::matches(
                SolicitudStatusFilter::ADJUSTMENT,
                $row['status'],
                false,
                in_array($target?->currentAdjustment()?->status, MixtureAdjustment::AWAITING_APPROVAL_STATUSES, true)
            );
        })->count();

        $routeScheduleKeys = $this->routeScheduleKeys($requests);
        $routePendingCount = $requests
            ->filter(function (array $row) use ($routeScheduleKeys) {
                $routeKey = $this->routeKey($row['hospital_id'], $row['delivery_at']);

                return SolicitudStatusFilter::matches(
                    SolicitudStatusFilter::PREPARATION,
                    $row['status'],
                    $routeKey !== null && $routeScheduleKeys->has($routeKey)
                );
            })
            ->count();
        $deliveryPendingCount = $requests
            ->filter(function (array $row) use ($routeScheduleKeys) {
                $routeKey = $this->routeKey($row['hospital_id'], $row['delivery_at']);

                return SolicitudStatusFilter::matches(
                    SolicitudStatusFilter::IN_ROUTE,
                    $row['status'],
                    $routeKey !== null && $routeScheduleKeys->has($routeKey)
                );
            })
            ->count();

        $messageKeys = collect();
        if ($statusFilter === SolicitudStatusFilter::MESSAGING) {
            foreach ($requests->groupBy('type') as $kind => $rows) {
                $query = $kind === 'nutricionales' ? NutritionSolicitud::query() : Mezcla::query();
                $query->whereKey($rows->pluck('id')->filter()->unique()->all());
                SolicitudMessageFilter::apply($query, $kind);
                foreach ($query->pluck('id') as $id) $messageKeys->put($kind.':'.$id, true);
            }
        }

        if ($statusFilter !== SolicitudStatusFilter::ALL) {
            $requests = $requests->filter(function (array $row) use ($routeScheduleKeys, $statusFilter, $messageKeys) {
                $routeKey = $this->routeKey($row['hospital_id'], $row['delivery_at']);
                $target = $row['mixture'] ?? ($row['type'] === 'nutricionales' ? $row['model'] : null);

                return SolicitudStatusFilter::matches(
                    $statusFilter,
                    $row['status'],
                    $routeKey !== null && $routeScheduleKeys->has($routeKey),
                    (bool) $target?->currentAdjustment()?->isPending(),
                    $messageKeys->has($row['type'].':'.$row['id'])
                );
            });
        }

        $requests = $requests
            ->sortByDesc(fn (array $row) => $row['requested_at']?->getTimestamp() ?? 0)
            ->values();

        return compact(
            'selectedType',
            'requests',
            'statusFilter',
            'pendingApprovalCount',
            'adjustmentPendingCount',
            'routePendingCount',
            'deliveryPendingCount',
            'canViewNutrition',
            'canViewOncology'
        );
    }

    private function parseDate(mixed $value): ?Carbon
    {
        return filled($value) ? Carbon::parse($value) : null;
    }

    private function routeScheduleKeys($requests)
    {
        $hospitalIds = $requests->pluck('hospital_id')->filter()->unique()->values();
        $deliveryDates = $requests
            ->pluck('delivery_at')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->values();

        if ($hospitalIds->isEmpty() || $deliveryDates->isEmpty()) {
            return collect();
        }

        return DistributionDeliverySchedule::query()
            ->where('status', 'sent')
            ->whereIn('hospital_id', $hospitalIds)
            ->whereIn('scheduled_date', $deliveryDates)
            ->get(['hospital_id', 'scheduled_date'])
            ->mapWithKeys(fn (DistributionDeliverySchedule $schedule) => [
                $this->routeKey($schedule->hospital_id, $schedule->scheduled_date) => true,
            ]);
    }

    private function routeKey(mixed $hospitalId, mixed $deliveryAt): ?string
    {
        if (! $hospitalId || ! $deliveryAt) {
            return null;
        }

        return (int) $hospitalId.'|'.Carbon::parse($deliveryAt)->toDateString();
    }
}
