<?php

namespace App\Http\Controllers\Admin\Nutricionales;

use App\Http\Controllers\Controller;
use App\Models\ClinicalReview;
use App\Models\Hospital;
use App\Models\MixtureAdjustment;
use App\Models\Warehouse;
use App\Models\Nutricionales\Input;
use App\Models\Nutricionales\Medicine;
use App\Models\Nutricionales\Solicitud;
use App\Models\Nutricionales\SolicitudDetail;
use App\Models\Nutricionales\SolicitudInput;
use App\Models\Nutricionales\SolicitudPatient;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use DateInterval;
use DateTime;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelIgnition\Recorders\DumpRecorder\Dump;
use Illuminate\Support\Facades\Session;
use Illuminate\Http\Response;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Notification;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\SolicitudesExport;
use App\Models\Nutricionales\NutriMedicineListItem;
use App\Models\Nutricionales\MedicineLaboratoryStock;
use App\Models\Nutricionales\MedicineStockMovement;
use App\Models\Nutricionales\InspeccionNutricional;
use App\Models\Nutricionales\NutritionMedicinePresentation;
use App\Services\InstitutionBillingPricingService;
use App\Services\LabelPrintingService;
use App\Services\NutritionComponentQuantity;
use App\Services\MedicineRemainderService;
use App\Services\NutritionTheoreticalWeightService;
use App\Services\NutritionDiluentService;
use App\Services\NutritionDuplicateRequestService;
use App\Support\SolicitudStatusFilter;
use App\Support\RequestCreationPopup;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\URL;

class SolicitudController extends Controller
{
    private function redirectAfterSolicitudAction(Solicitud $solicitud, Request $request)
    {
        $returnTo = trim((string) $request->input('return_to', ''));
        $safeReturnTo = '';

        if ($returnTo !== '') {
            if (
                str_starts_with($returnTo, '/')
                && ! str_starts_with($returnTo, '//')
                && (str_starts_with($returnTo, '/admin/') || str_contains($returnTo, '/admin/'))
            ) {
                $safeReturnTo = $returnTo;
            } else {
                $urlParts = parse_url($returnTo) ?: [];
                $path = (string) ($urlParts['path'] ?? '');
                $allowedHosts = array_filter([
                    $request->getHost(),
                    parse_url((string) config('app.url'), PHP_URL_HOST),
                ]);

                if (
                    isset($urlParts['host'])
                    && in_array($urlParts['host'], $allowedHosts, true)
                    && (str_starts_with($path, '/admin/') || str_contains($path, '/admin/'))
                ) {
                    $query = isset($urlParts['query']) ? '?' . $urlParts['query'] : '';
                    $safeReturnTo = $path . $query;
                }
            }
        }

        if ($request->boolean('approval_popup')) {
            $routeParams = [
                'solicitud' => $solicitud->id,
                'approval' => 1,
                'approval_popup' => 1,
            ];

            if ($safeReturnTo !== '') {
                $routeParams['return_to'] = $safeReturnTo;
            }

            return redirect()
                ->route('admin.nutricionales.solicitudes.edit', $routeParams)
                ->with('approval_popup_done', true)
                ->with('approval_popup_return_to', $safeReturnTo ?: route('admin.solicitudes.index'));
        }

        if ($safeReturnTo !== '') {
            return redirect()->to($safeReturnTo);
        }

        return redirect()->route('admin.nutricionales.solicitudes.index');
    }


    /**
     * Display a listing of the resource.
     */ public function index()
    {


        $user = Auth::user(); // Obtener el usuario actual
        $role = $user->roles[0]->name;
        if ($role === 'Admin' or $role === 'Super Admin') {
            // Si el usuario es un administrador, cargar todas las solicitudes
            $solicitudes = Solicitud::with('user', 'solicitud_detail', 'solicitud_patient', 'input', 'hospital')
                ->latest()
                ->paginate(30);
        } elseif (in_array($role, ['Cliente', 'Institucion'], true)) {
            // Si el usuario es un cliente, cargar solo sus propias solicitudes
            $solicitudes = Solicitud::forRequestUser($user)
                ->with('user', 'solicitud_detail', 'solicitud_patient', 'input', 'hospital')
                ->latest()
                ->paginate(10);
            //return $solicitudes;
        }

        $pendingApprovalCountQuery = Solicitud::query();

        if (in_array($role, ['Cliente', 'Institucion'], true)) {
            $pendingApprovalCountQuery->forRequestUser($user);
        }

        $adjustmentPendingCount = Solicitud::query()
            ->when($user->hasAnyRole(['Cliente', 'Institucion']), fn ($query) => $query->forRequestUser($user))
            ->where(fn ($query) => $query->whereNull('estado')->orWhereIn('estado', ['pendiente', '']))
            ->whereHas('adjustment', fn ($adjustment) => $adjustment
                ->whereIn('status', MixtureAdjustment::AWAITING_APPROVAL_STATUSES))
            ->count();

        $pendingApprovalCount = $pendingApprovalCountQuery
            ->where(function ($query) {
                $query->whereNull('estado')
                    ->orWhere('estado', 'pendiente');
            })
            ->count();

        $routePendingCountQuery = Solicitud::query()
            ->leftJoin('users as request_delivery_users', 'request_delivery_users.id', '=', 'solicituds.user_id')
            ->leftJoin(
                'solicitud_details as request_delivery_details',
                'request_delivery_details.id',
                '=',
                'solicituds.solicitud_detail_id'
            )
            ->leftJoin('distribution_delivery_schedules as request_delivery_schedules', function ($join) {
                $join->on('request_delivery_schedules.hospital_id', '=', DB::raw('COALESCE(solicituds.hospital_id, request_delivery_users.hospital_id)'))
                    ->where('request_delivery_schedules.status', 'sent')
                    ->whereRaw(
                        'DATE(request_delivery_schedules.scheduled_date) = DATE(request_delivery_details.fecha_hora_entrega)'
                    );
            })
            ->whereIn('solicituds.estado', SolicitudStatusFilter::PREPARATION_STATES)
            ->whereNull('request_delivery_schedules.id');

        if (in_array($role, ['Cliente', 'Institucion'], true)) {
            $routePendingCountQuery->forRequestUser($user);
        }

        $routePendingCount = $routePendingCountQuery->count();
        $deliveryPendingCountQuery = Solicitud::query()
            ->leftJoin('users as request_delivery_users', 'request_delivery_users.id', '=', 'solicituds.user_id')
            ->leftJoin(
                'solicitud_details as request_delivery_details',
                'request_delivery_details.id',
                '=',
                'solicituds.solicitud_detail_id'
            )
            ->leftJoin('distribution_delivery_schedules as request_delivery_schedules', function ($join) {
                $join->on('request_delivery_schedules.hospital_id', '=', DB::raw('COALESCE(solicituds.hospital_id, request_delivery_users.hospital_id)'))
                    ->where('request_delivery_schedules.status', 'sent')
                    ->whereRaw(
                        'DATE(request_delivery_schedules.scheduled_date) = DATE(request_delivery_details.fecha_hora_entrega)'
                    );
            })
            ->whereIn('solicituds.estado', SolicitudStatusFilter::PREPARATION_STATES)
            ->whereNotNull('request_delivery_schedules.id');

        if (in_array($role, ['Cliente', 'Institucion'], true)) {
            $deliveryPendingCountQuery->forRequestUser($user);
        }

        $deliveryPendingCount = $deliveryPendingCountQuery->distinct('solicituds.id')->count('solicituds.id');

        return view('admin.nutricionales.solicitudes.index', compact(
            'solicitudes',
            'pendingApprovalCount',
            'adjustmentPendingCount',
            'routePendingCount',
            'deliveryPendingCount'
        ));
    }



    function calcularEdad($fechaNacimiento)
    {
        $fechaNacimiento = new DateTime($fechaNacimiento);
        $fechaActual = new DateTime();

        $edadAnios = $fechaActual->diff($fechaNacimiento)->y;
        $edadMeses = $fechaActual->diff($fechaNacimiento)->m;
        $edadDias = $fechaActual->diff($fechaNacimiento)->d;

        if ($edadDias < 0) {
            $edadMeses--;
            $ultimoDiaMesAnterior = $fechaActual->sub(new DateInterval('P1M'))->format('t');
            $edadDias = $ultimoDiaMesAnterior + $edadDias;
        }

        if ($edadMeses < 0) {
            $edadAnios--;
            $edadMeses = 12 + $edadMeses;
        }

        $edad = '';

        if ($edadAnios > 0) {
            $edad .= $edadAnios . ' año(s) ';
        }

        if ($edadMeses > 0) {
            $edad .= $edadMeses . ' mes(es) ';
        }

        if ($edadDias > 0) {
            $edad .= $edadDias . ' día(s)';
        }

        return $edad;
    }

    private function nombreUsuarioActual(): string
    {
        return $this->nombreUsuario(auth()->user());
    }

    private function nombreUsuario(?User $user): string
    {
        $nombreCompleto = trim(($user?->name ?? '') . ' ' . ($user?->lastname ?? ''));

        return $user?->username
            ?: ($nombreCompleto !== '' ? $nombreCompleto : ($user?->email ?? 'Usuario'));
    }

    private function nombreUsuarioDesdeTexto(?string $nombre): ?string
    {
        $nombre = trim((string) $nombre);

        if ($nombre === '') {
            return null;
        }

        $usuario = User::query()
            ->select('username')
            ->where('username', $nombre)
            ->orWhere('name', $nombre)
            ->orWhereRaw("TRIM(CONCAT(COALESCE(name, ''), ' ', COALESCE(lastname, ''))) = ?", [$nombre])
            ->first();

        return $usuario?->username ?: $nombre;
    }

    private function obtenerOCrearInspeccionNutricional(Solicitud $solicitud): InspeccionNutricional
    {
        return InspeccionNutricional::firstOrCreate(
            ['solicitud_id' => $solicitud->id],
            [
                'fecha_inspeccion' => now()->toDateString(),
                'hora_inspeccion' => now()->format('H:i:s'),
                'aprobo_nombre' => null,
                'preparo_nombre' => null,
                'reviso_nombre' => null,
                'libero_nombre' => null,
            ]
        );
    }

    private function generarLoteNutricional(Solicitud $solicitud): void
    {
        if (!empty($solicitud->lote)) {
            return;
        }

        $conteoHoy = Solicitud::whereDate('created_at', today())
            ->whereNotNull('lote')
            ->lockForUpdate()
            ->count();

        $numeroFormateado = str_pad($conteoHoy + 1, 3, '0', STR_PAD_LEFT);

        $solicitud->lote = 'L' . now()->format('dmy') . $numeroFormateado;
    }

    private function generarRemisionNutricional(Solicitud $solicitud): void
    {
        if (!empty($solicitud->remision)) {
            return;
        }

        $maxRemision = Solicitud::whereNotNull('remision')
            ->lockForUpdate()
            ->max(DB::raw('CAST(remision AS UNSIGNED)'));

        $solicitud->remision = (string) (((int) $maxRemision) + 1);
    }

    private function almacenesPorSolicitudInput(Solicitud $solicitud, $items)
    {
        $items = collect($items)
            ->filter(fn($item) => $item && $item->id)
            ->values();

        if ($items->isEmpty()) {
            return collect();
        }

        $presentationIds = $items
            ->pluck('nutrition_medicine_presentation_id')
            ->filter()
            ->unique()
            ->values();

        $hospital = $solicitud->hospital;
        $laboratoryId = $hospital?->laboratory_id;
        $defaultWarehouseName = $laboratoryId
            ? Warehouse::where('laboratory_id', $laboratoryId)
                ->where('is_active', true)
                ->orderBy('id')
                ->value('name')
            : null;

        if ($presentationIds->isEmpty()) {
            return $items->mapWithKeys(fn($item) => [
                $item->id => $defaultWarehouseName ?: '—',
            ]);
        }

        $warehouseKey = function ($presentationId, $lote): string {
            return (int) $presentationId . '|' . mb_strtolower(trim((string) $lote));
        };

        $movements = MedicineStockMovement::with('stock.warehouse')
            ->where('reference_type', 'Solicitud')
            ->where('reference_id', $solicitud->id)
            ->where('tipo', 'salida')
            ->whereHas('stock', function ($query) use ($presentationIds) {
                $query->whereIn('nutrition_medicine_presentation_id', $presentationIds);
            })
            ->orderByDesc('id')
            ->get();

        $movementsByPresentationAndLot = $movements
            ->filter(fn($movement) => $movement->stock)
            ->groupBy(fn($movement) => $warehouseKey(
                $movement->stock->nutrition_medicine_presentation_id,
                $movement->stock->lote
            ))
            ->map(fn($group) => $group->first());

        $movementsByPresentation = $movements
            ->filter(fn($movement) => $movement->stock)
            ->groupBy(fn($movement) => (int) $movement->stock->nutrition_medicine_presentation_id)
            ->map(fn($group) => $group->first());

        $stocksQuery = MedicineLaboratoryStock::with('warehouse')
            ->whereIn('nutrition_medicine_presentation_id', $presentationIds);

        if ($laboratoryId) {
            $stocksQuery->where('laboratory_id', $laboratoryId);
        }

        $stocks = $stocksQuery
            ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
            ->orderBy('caducidad')
            ->orderBy('id')
            ->get();

        $stocksByPresentationAndLot = $stocks
            ->filter(fn($stock) => trim((string) $stock->lote) !== '')
            ->groupBy(fn($stock) => $warehouseKey($stock->nutrition_medicine_presentation_id, $stock->lote))
            ->map(fn($group) => $group->first());

        $stocksByPresentation = $stocks
            ->groupBy(fn($stock) => (int) $stock->nutrition_medicine_presentation_id)
            ->map(fn($group) => $group->first());

        return $items->mapWithKeys(function ($item) use (
            $warehouseKey,
            $movementsByPresentationAndLot,
            $movementsByPresentation,
            $stocksByPresentationAndLot,
            $stocksByPresentation,
            $defaultWarehouseName
        ) {
            $presentationId = (int) ($item->nutrition_medicine_presentation_id ?? 0);
            $lote = trim((string) ($item->lote ?? ''));

            $movement = null;
            $stock = null;

            if ($presentationId > 0 && $lote !== '') {
                $key = $warehouseKey($presentationId, $lote);
                $movement = $movementsByPresentationAndLot->get($key);
                $stock = $stocksByPresentationAndLot->get($key);
            }

            if (!$movement && $presentationId > 0) {
                $movement = $movementsByPresentation->get($presentationId);
            }

            if (!$stock && $presentationId > 0) {
                $stock = $stocksByPresentation->get($presentationId);
            }

            $warehouseName = $movement?->stock?->warehouse?->name
                ?? $stock?->warehouse?->name
                ?? $defaultWarehouseName
                ?? '—';

            return [$item->id => $warehouseName];
        });
    }

    private function devolverStockSolicitud(Solicitud $solicitud): void
    {
        // Revierte remanentes antes de regresar al inventario los envases abiertos.
        // El servicio bloquea la operacion si el sobrante ya se uso en otra mezcla.
        app(MedicineRemainderService::class)->rollbackReference(
            'Solicitud',
            $solicitud->id,
            auth()->id()
        );

        $movimientosSalida = MedicineStockMovement::where('reference_type', 'Solicitud')
            ->where('reference_id', $solicitud->id)
            ->where('tipo', 'salida')
            ->get();

        foreach ($movimientosSalida as $movimiento) {
            $stock = MedicineLaboratoryStock::where('id', $movimiento->medicine_laboratory_stock_id)
                ->lockForUpdate()
                ->first();

            if (!$stock) {
                continue;
            }

            $stockAntes = (float) $stock->stock_ml_actual;
            $frascosAntes = (float) $stock->frascos_actuales;

            $cantidadMl = (float) $movimiento->cantidad_ml;
            $cantidadFrascos = (float) ($movimiento->cantidad_frascos ?? 0);

            $stockDespues = $stockAntes + $cantidadMl;
            $frascosDespues = $frascosAntes + $cantidadFrascos;

            $stock->update([
                'stock_ml_actual' => $stockDespues,
                'frascos_actuales' => $frascosDespues,
                'is_active' => true,
            ]);

            MedicineStockMovement::create([
                'medicine_laboratory_stock_id' => $stock->id,
                'warehouse_id' => $stock->warehouse_id,
                'user_id' => auth()->id(),
                'tipo' => 'entrada',
                'cantidad_ml' => $cantidadMl,
                'cantidad_frascos' => $cantidadFrascos,
                'stock_antes' => $stockAntes,
                'stock_despues' => $stockDespues,
                'frascos_antes' => $frascosAntes,
                'frascos_despues' => $frascosDespues,
                'reference_type' => 'SolicitudCancelada',
                'reference_id' => $solicitud->id,
                'notes' => 'Devolución automática de inventario por cancelación de solicitud nutricional',
            ]);
        }
    }

    private function solicitudYaTieneDevolucionInventario(Solicitud $solicitud): bool
    {
        return MedicineStockMovement::where('reference_type', 'SolicitudCancelada')
            ->where('reference_id', $solicitud->id)
            ->exists();
    }

    public function cancelar(Solicitud $solicitud)
    {
        DB::beginTransaction();

        try {

            $solicitud->loadMissing('hospital');

            if (
                $solicitud->estado === 'aprobada' ||
                $solicitud->estado === 'preparada' ||
                $solicitud->estado === 'revisada'
            ) {

                if (!$this->solicitudYaTieneDevolucionInventario($solicitud)) {
                    $this->devolverStockSolicitud($solicitud);
                }
            }

            // CLIENTE
            if (auth()->user()->hasAnyRole(['Cliente', 'Institucion'])) {

                if ($solicitud->estado !== 'pendiente') {
                    throw new \Exception('Solo puedes cancelar solicitudes pendientes.');
                }

                $solicitud->estado = 'cancelada';
            }

            // ADMIN / SUPER ADMIN
            else {

                $solicitud->estado = 'no_aprobada';
            }

            $solicitud->save();

            DB::commit();

            session()->flash('swal', [
                'title' => 'Solicitud actualizada',
                'text' => 'La solicitud fue actualizada correctamente.',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.nutricionales.solicitudes.index');
        } catch (\Throwable $e) {

            DB::rollBack();

            return redirect()->back()->withErrors([
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function preparar(Solicitud $solicitud)
    {
        DB::beginTransaction();

        try {
            if ($solicitud->estado !== 'aprobada') {
                throw new \Exception('Solo una solicitud aprobada puede marcarse como preparada.');
            }

            $inspeccion = $this->obtenerOCrearInspeccionNutricional($solicitud);
            $inspeccion->preparo_nombre = $this->nombreUsuarioActual();
            $inspeccion->save();

            $fechaPreparada = now();

            $solicitud->estado = 'preparada';
            $solicitud->fecha_hora_preparacion = $fechaPreparada;
            $solicitud->fecha_hora_limite_uso = $fechaPreparada->copy()->addHours(48);
            $solicitud->save();

            DB::commit();

            session()->flash('swal', [
                'title' => 'Solicitud preparada',
                'text' => 'La solicitud fue marcada como preparada.',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.nutricionales.solicitudes.index');
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()->back()->withErrors([
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function revisar(Solicitud $solicitud)
    {
        DB::beginTransaction();

        try {
            if ($solicitud->estado !== 'preparada') {
                throw new \Exception('Solo una solicitud preparada puede marcarse como revisada.');
            }

            $inspeccion = $this->obtenerOCrearInspeccionNutricional($solicitud);
            $inspeccion->reviso_nombre = $this->nombreUsuarioActual();
            $inspeccion->save();

            $solicitud->estado = 'revisada';
            $solicitud->save();

            DB::commit();

            session()->flash('swal', [
                'title' => 'Solicitud revisada',
                'text' => 'La solicitud fue marcada como revisada.',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.nutricionales.solicitudes.index');
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()->back()->withErrors([
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function entregar(Solicitud $solicitud)
    {
        DB::beginTransaction();

        try {
            if ($solicitud->estado !== 'revisada') {
                throw new \Exception('Solo una solicitud revisada puede marcarse como entregada.');
            }

            $inspeccion = $this->obtenerOCrearInspeccionNutricional($solicitud);
            $inspeccion->libero_nombre = $this->nombreUsuarioActual();
            $inspeccion->save();

            $solicitud->estado = 'entregada';
            $solicitud->save();

            DB::commit();

            session()->flash('swal', [
                'title' => 'Solicitud entregada',
                'text' => 'La solicitud fue marcada como entregada.',
                'icon' => 'success',
            ]);

            return redirect()->route('admin.nutricionales.solicitudes.index');
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()->back()->withErrors([
                'error' => $e->getMessage(),
            ]);
        }
    }
    public function create(Request $request)
    {
        if (RequestCreationPopup::completed($request)) {
            return RequestCreationPopup::result();
        }
        if ($request->attributes->get('preparationQuotation')) {
            return view('admin.nutricionales.solicitudes.create', [
                'inputs' => collect(), 'presentationsByInput' => collect(), 'activeSelections' => collect(),
            ]);
        }
        $user = Auth::user();
        $user->loadMissing('hospital');

        $hospital = $user->hospital;

        if (!$hospital) {
            if ($request->boolean('request_popup')) return RequestCreationPopup::result('Tu usuario no tiene hospital asignado.');
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'Tu usuario no tiene hospital asignado.']);
        }

        if (!$hospital->nutri_medicine_list_id) {
            if ($request->boolean('request_popup')) return RequestCreationPopup::result('Tu hospital no tiene lista nutricional asignada.');
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'Tu hospital no tiene lista nutricional asignada.']);
        }

        if (!$hospital->laboratory_id) {
            if ($request->boolean('request_popup')) return RequestCreationPopup::result('Tu hospital no tiene centro de mezclas asignado.');
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'Tu hospital no tiene centro de mezclas asignado.']);
        }

        $inputs = Input::join('categories', 'inputs.category_id', '=', 'categories.id')
            ->where('inputs.is_active', 1)
            ->orderBy('orden_enum', 'asc')
            ->select(
                'inputs.*',
                'inputs.id AS input_id'
            )
            ->get();

        $listItems = \App\Models\Nutricionales\NutriMedicineListItem::with([
            'presentation.catalog',
            'presentation.remainders' => function ($query) use ($hospital) {
                $query->where('laboratory_id', $hospital->laboratory_id)
                    ->where('is_active', 1)
                    ->where('current_ml', '>', 0)
                    ->where(function ($query) {
                        $query->whereNull('usable_until')->orWhere('usable_until', '>', now());
                    })
                    ->orderByRaw('usable_until IS NULL ASC')
                    ->orderBy('usable_until')
                    ->orderBy('opened_at');
            },
            'presentation.remainders.nutritionStock',
            'presentation.stocks' => function ($query) use ($hospital) {
                $query->where('laboratory_id', $hospital->laboratory_id)
                    ->where('is_active', 1)
                    ->where('stock_ml_actual', '>', 0)
                    ->where(function ($query) {
                        $query->whereNull('caducidad')->orWhereDate('caducidad', '>=', today());
                    })
                    ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('caducidad')
                    ->orderBy('id');
            }
        ])
            ->where('nutri_medicine_list_id', $hospital->nutri_medicine_list_id)
            ->where('is_active', true)
            ->whereHas('presentation', fn ($query) => $query->where('is_available', true))
            ->get();

        $presentationsByInput = $listItems
            ->filter(function ($item) {
                return $item->presentation && $item->presentation->catalog;
            })
            ->groupBy(function ($item) {
                return $item->presentation->catalog->input_id;
            });

        $activeSelections = \App\Models\Nutricionales\NutritionLaboratoryActivePresentation::with('presentation.catalog')
            ->where('laboratory_id', $hospital->laboratory_id)
            ->whereDate('selected_date', now()->toDateString())
            ->get()
            ->keyBy('nutrition_medicine_catalog_id');

        $inputs = $inputs->map(function ($input) use ($presentationsByInput, $activeSelections) {
            $items = $presentationsByInput->get($input->input_id, collect());

            $input->presentations_disponibles = $items
                ->map(function ($item) {
                    $presentation = $item->presentation;
                    if (!$presentation) {
                        return null;
                    }

                    $presentation->remanente_disponible_ml = round(
                        (float) $presentation->remainders->sum('current_ml'),
                        4
                    );
                    $presentation->remanente_proximo = $presentation->remainders->first();

                    return $presentation;
                })
                ->filter()
                ->values();

            $input->presentation_activa_id = null;
            $input->presentation_precargada_id = null;

            $catalogId = optional(optional($items->first())->presentation)->nutrition_medicine_catalog_id;

            if ($catalogId && isset($activeSelections[$catalogId])) {
                $input->presentation_activa_id = $activeSelections[$catalogId]->nutrition_medicine_presentation_id;
                $input->presentation_precargada_id = $activeSelections[$catalogId]->nutrition_medicine_presentation_id;
            }

            return $input;
        });


        $canAssignNutritionDiluentLots = $user->hasAnyRole(['Admin', 'Super Admin']);
        $nutritionDiluents = app(NutritionDiluentService::class)
            ->optionsForHospital($hospital, null, $canAssignNutritionDiluentLots);

        return view('admin.nutricionales.solicitudes.create', compact(
            'inputs',
            'presentationsByInput',
            'activeSelections',
            'nutritionDiluents',
            'canAssignNutritionDiluentLots'
        ));
    }

    public function store(Request $request)
    {
        app(\App\Services\Clinical\ClinicalReviewService::class)->requireSubmission($request, 'nutricionales');
        $quotation = $request->attributes->get('preparationQuotation');
        $dynamicRules = [];
        $inputQuantities = [];

        foreach ($request->all() as $key => $value) {
            if (!preg_match('/^i_(\d+)_[^\s]+$/', (string) $key, $matches)) {
                continue;
            }

            $inputId = (int) $matches[1];

            if (array_key_exists($inputId, $inputQuantities)) {
                return redirect()->back()->withErrors([
                    $key => 'El componente nutricional está duplicado en la solicitud.',
                ])->withInput();
            }

            $dynamicRules[$key] = ['nullable', 'numeric', 'min:0', 'max:1000000'];
            $inputQuantities[$inputId] = $value;
        }

        $request->validate(array_merge([
            'nombre_paciente' => 'required|string|max:255',
            'apellidos_paciente' => 'required|string|max:255',
            'servicio' => 'required|string|max:100',
            'cama' => 'nullable|string|max:50',
            'piso' => 'nullable|string|max:50',
            'registro' => 'nullable|string|max:50',
            'diagnostico' => 'nullable|string|max:255',
            'peso' => 'required|numeric|gt:0|max:1000',
            'fecha_nacimiento' => 'required|date|before_or_equal:today',
            'edad' => 'nullable',
            'sexo' => 'nullable|in:Femenino,Masculino',
            'via_administracion' => 'required|in:Central,Periférica',
            'tiempo_infusion_min' => 'nullable|numeric|gt:0|max:1000',
            'sobrellenado_ml' => 'nullable|numeric|min:0|max:100000',
            'volumen_total' => 'nullable|numeric|min:0|max:100000',
            'npt' => 'required|in:INF,ADULT',
            'nutrition_capture_unit' => 'sometimes|array',
            'nutrition_capture_unit.*' => 'required|in:catalog,ml',
            'observaciones' => 'nullable|string|max:500',
            'fecha_hora_entrega' => 'required|date_format:Y-m-d\TH:i',
            'nombre_medico' => 'required|string|max:255',
            'cedula' => 'required|string|max:50',
            'velocidad_infusion' => 'nullable|numeric|gt:0|max:100000',
            'hospital_destino' => 'nullable|string|max:255'
        ], $dynamicRules));

        $fechaHoraEntrega = \Carbon\Carbon::createFromFormat('Y-m-d\TH:i', $request->input('fecha_hora_entrega'));
        $horaMinima = \Carbon\Carbon::now()->addMinutes(210);

        if ($fechaHoraEntrega->lt($horaMinima)) {
            return redirect()->back()->withErrors([
                'fecha_hora_entrega' => 'La fecha y hora de entrega debe ser al menos 3 horas y 30 minutos después de la hora actual.'
            ])->withInput();
        }

        $fecha_nacimiento = $request->input('fecha_nacimiento');
        $edad = $this->calcularEdad($fecha_nacimiento);

        $user = Auth::user();
        $user?->loadMissing('hospital');
        $hospital = $quotation?->hospital ?? $user?->hospital;

        if (!$hospital) {
            return redirect()->back()->withErrors([
                'store' => 'Tu usuario no tiene hospital asignado.',
            ])->withInput();
        }

        if (!$quotation && !$hospital->nutri_medicine_list_id) {
            return redirect()->back()->withErrors([
                'store' => 'Tu hospital no tiene lista nutricional asignada.',
            ])->withInput();
        }

        if (!$hospital->laboratory_id) {
            return redirect()->back()->withErrors([
                'store' => 'Tu hospital no tiene centro de mezclas asignado.',
            ])->withInput();
        }

        $duplicateService = app(NutritionDuplicateRequestService::class);
        $duplicate = $duplicateService->findForCreation(
            (int) $hospital->id,
            $request->only(['registro', 'nombre_paciente', 'apellidos_paciente', 'fecha_nacimiento']),
            (string) $request->input('fecha_hora_entrega'),
            $request->boolean('confirmar_duplicado')
        );

        if ($duplicate) {
            return redirect()->back()->withInput()->with('nutrition_duplicate_confirmation', [
                'title' => 'Posible solicitud duplicada',
                'message' => 'Ya existe una solicitud para este paciente y esta fecha de entrega. ¿Deseas capturar otra?',
                'confirm_text' => 'Sí, capturar otra',
                'confirmation_field' => 'confirmar_duplicado',
                'form_id' => 'nutrition-request-form',
                'request' => $duplicateService->confirmationData($duplicate),
            ]);
        }

        if (! $quotation) {
            $submissionFingerprint = hash('sha256', json_encode([
            'user_id' => $user->id,
            'payload' => $request->except(['_token']),
            ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));

            if (!Cache::add('nutrition-request-submission:'.$submissionFingerprint, true, now()->addSeconds(15))) {
                return redirect()->back()->withErrors([
                'store' => 'Esta solicitud ya está siendo procesada. Evita enviarla nuevamente.',
                ])->withInput();
            }
        }

        DB::beginTransaction();

        try {

            $solicitud_paciente = $request->only([
                'nombre_paciente',
                'apellidos_paciente',
                'servicio',
                'cama',
                'piso',
                'registro',
                'diagnostico',
                'peso',
                'fecha_nacimiento',
                'sexo'
            ]);

            $solicitud_detalles = $request->only([
                'via_administracion',
                'tiempo_infusion_min',
                'sobrellenado_ml',
                'volumen_total',
                'npt',
                'observaciones',
                'fecha_hora_entrega',
                'nombre_medico',
                'cedula',
                'velocidad_infusion',
                'hospital_destino'
            ]);

            $solicitud_paciente['edad'] = $edad;

            $solicitud_paciente_resp = SolicitudPatient::create($solicitud_paciente);
            $solicitud_detalles_resp = SolicitudDetail::create($solicitud_detalles);

            $peso_paciente = $solicitud_paciente_resp->peso;

            $solicitud = [];
            $solicitud['user_id'] = $user->id;
            $solicitud['hospital_id'] = $hospital->id;
            if ($quotation) $solicitud['estado'] = 'pendiente';
            $solicitud['solicitud_detail_id'] = $solicitud_detalles_resp->id;
            $solicitud['solicitud_patient_id'] = $solicitud_paciente_resp->id;

            $solicitud_nueva = Solicitud::create($solicitud);
            app(\App\Services\Clinical\ClinicalReviewService::class)->consume($request, 'solicituds', $solicitud_nueva->id);

            if ($quotation) {
                app(\App\Services\QuotationPreparationService::class)->attachNutrition($quotation, $solicitud_nueva, $request);
                DB::commit();
                return redirect()->route('admin.solicitudes.index');
            }
            $registro = SolicitudDetail::find($solicitud_detalles_resp->id);
            $explicitDiluentVolume = app(NutritionDiluentService::class)
                ->syncFromRequest(
                    $request,
                    $solicitud_nueva,
                    $hospital,
                    $request->user()->hasAnyRole(['Admin', 'Super Admin'])
                );
            $hasExplicitNutritionDiluents = $explicitDiluentVolume > 0;
            $suma_volumen_ml = $explicitDiluentVolume;

            foreach ($inputQuantities as $numero => $rawValue) {
                if ($rawValue === null || $rawValue === '') {
                    continue;
                }

                $value = (float) $rawValue;

                if ($numero === 40 && (int) $value !== 1) {
                    continue;
                }

                $resultado = Input::select('id', 'description', 'category_id', 'mult', 'div', 'is_active', 'tipo_input', 'unidad')
                    ->where('id', $numero)
                    ->first();

                if (!$resultado || !$resultado->is_active) {
                    throw new \DomainException('La solicitud contiene un componente nutricional inexistente o inactivo.');
                }

                if ($value > 0 && ! $this->inputIsAllowedForNpt($resultado->tipo_input, $registro->npt)) {
                    throw new \DomainException('El componente '.$resultado->description.' no está autorizado para la NPT seleccionada.');
                }

                $capture = [];
                if ($numero === 40) {
                    $valor_ml = 1.0;
                } else {
                    $mode = $request->input("nutrition_capture_unit.{$numero}", 'catalog');
                    $quantity = NutritionComponentQuantity::convert($resultado, $value, $mode, $registro->npt, (float) $peso_paciente);
                    $value = $quantity['quantity'];
                    $valor_ml = $quantity['volume_ml'];
                    if ($request->has("nutrition_capture_unit.{$numero}")) {
                        $capture = ['captured_quantity' => $quantity['captured_quantity'], 'captured_unit' => $quantity['captured_unit']];
                    }
                    $suma_volumen_ml += $valor_ml;
                }

                $presentation = $this->obtenerPresentacionActivaPorInput($hospital, $numero);
                $precioMlUnitario = $presentation
                    ? $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentation)
                    : 0;

                SolicitudInput::create([
                    'solicitud_id' => $solicitud_nueva->id,
                    'valor' => $value,
                    'valor_ml' => $valor_ml,
                    'input_id' => $numero,
                    'nutrition_medicine_presentation_id' => $presentation?->id,
                    'precio_ml' => $precioMlUnitario,
                    'lote' => null,
                    'caducidad' => null,
                ] + $capture);
            }

            if (
                $registro->volumen_total !== null
                && $suma_volumen_ml > (float) $registro->volumen_total + 0.0001
            ) {
                throw new \DomainException(
                    'El volumen total de '.number_format((float) $registro->volumen_total, 2).' mL '
                    .'es menor que la suma calculada de '.number_format($suma_volumen_ml, 2).' mL.'
                );
            }

            if ($registro->sobrellenado_ml != null) {
                if ($registro->volumen_total == null || $registro->volumen_total == 0) {
                    if ($suma_volumen_ml <= 0) {
                        throw new \DomainException(
                            'No es posible calcular el sobrellenado sin volumen total ni componentes con volumen.'
                        );
                    }

                    $porcentaje_sobrellenado = ($registro->sobrellenado_ml * 100) / $suma_volumen_ml;

                    $inputs_valores = SolicitudInput::select('id', 'valor_ml', 'valor_sobrellenado', 'input_id', 'nutrition_medicine_presentation_id')
                        ->where('solicitud_id', $solicitud_nueva->id)
                        ->get();

                    $suma_volumen_sobrellenado_ml = 0;

                    foreach ($inputs_valores as $input_val) {
                        $valor_en_ml = $input_val->valor_ml;
                        $valor_sobrellenado_ml = (($valor_en_ml * $porcentaje_sobrellenado) / 100) + $valor_en_ml;
                        $suma_volumen_sobrellenado_ml += $valor_sobrellenado_ml;

                        $registro_input = SolicitudInput::find($input_val->id);
                        $registro_input->valor_sobrellenado = $valor_sobrellenado_ml;

                        if ($input_val->nutrition_medicine_presentation_id) {
                            $presentation = \App\Models\Nutricionales\NutritionMedicinePresentation::find($input_val->nutrition_medicine_presentation_id);
                            if ($presentation) {
                                $precioMlUnitario = $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentation);
                                $registro_input->precio_ml = $precioMlUnitario;
                            }
                        }

                        $registro_input->save();
                    }

                    $registro->suma_volumen_sobrellenado = $suma_volumen_sobrellenado_ml;
                    $registro->volumen_total_final = $suma_volumen_sobrellenado_ml;
                } else {
                    $porcentaje_sobrellenado = ($registro->sobrellenado_ml * 100) / $registro->volumen_total;

                    $inputs_valores = SolicitudInput::select('id', 'valor_ml', 'valor_sobrellenado', 'input_id', 'nutrition_medicine_presentation_id')
                        ->where('solicitud_id', $solicitud_nueva->id)
                        ->get();

                    $suma_volumen_sobrellenado_ml = 0;

                    foreach ($inputs_valores as $input_val) {
                        $valor_en_ml = $input_val->valor_ml;
                        $valor_sobrellenado_ml = (($valor_en_ml * $porcentaje_sobrellenado) / 100) + $valor_en_ml;
                        $suma_volumen_sobrellenado_ml += $valor_sobrellenado_ml;

                        $registro_input = SolicitudInput::find($input_val->id);
                        $registro_input->valor_sobrellenado = $valor_sobrellenado_ml;

                        if ($input_val->nutrition_medicine_presentation_id) {
                            $presentation = \App\Models\Nutricionales\NutritionMedicinePresentation::find($input_val->nutrition_medicine_presentation_id);
                            if ($presentation) {
                                $precioMlUnitario = $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentation);
                                $registro_input->precio_ml = $precioMlUnitario;
                            }
                        }

                        $registro_input->save();
                    }

                    $registro->suma_volumen_sobrellenado = $suma_volumen_sobrellenado_ml;

                    $agua_inyectable_ml = $registro->volumen_total - $suma_volumen_ml;
                    $registro->volumen_total_final = $suma_volumen_ml + $agua_inyectable_ml + $registro->sobrellenado_ml;

                    $presentationAgua = $this->obtenerPresentacionActivaPorInput($hospital, 37);
                    $agua_valor_sobrellenado = (($agua_inyectable_ml * $porcentaje_sobrellenado) / 100) + $agua_inyectable_ml;

                    $solicitud_inputs = [];
                    $solicitud_inputs['solicitud_id'] = $solicitud_nueva->id;
                    $solicitud_inputs['valor'] = $agua_inyectable_ml;
                    $solicitud_inputs['valor_ml'] = $agua_inyectable_ml;
                    $solicitud_inputs['input_id'] = 37;
                    $solicitud_inputs['nutrition_medicine_presentation_id'] = $presentationAgua?->id;
                    $solicitud_inputs['valor_sobrellenado'] = $agua_valor_sobrellenado;
                    $solicitud_inputs['lote'] = null;
                    $solicitud_inputs['caducidad'] = null;

                    if ($presentationAgua) {
                        $precioMlAgua = $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentationAgua);
                        $solicitud_inputs['precio_ml'] = $precioMlAgua;
                    } else {
                        $solicitud_inputs['precio_ml'] = 0;
                    }

                    SolicitudInput::create($solicitud_inputs);
                }
            } else {
                if ($registro->volumen_total != null && $registro->volumen_total != 0) {
                    $agua_inyectable_ml = ($registro->volumen_total) - $suma_volumen_ml;

                    $presentationAgua = $this->obtenerPresentacionActivaPorInput($hospital, 37);

                    $solicitud_inputs = [];
                    $solicitud_inputs['solicitud_id'] = $solicitud_nueva->id;
                    $solicitud_inputs['valor'] = $agua_inyectable_ml;
                    $solicitud_inputs['valor_ml'] = $agua_inyectable_ml;
                    $solicitud_inputs['input_id'] = 37;
                    $solicitud_inputs['nutrition_medicine_presentation_id'] = $presentationAgua?->id;
                    $solicitud_inputs['lote'] = null;
                    $solicitud_inputs['caducidad'] = null;

                    if ($presentationAgua) {
                        $precioMlAgua = $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentationAgua);
                        $solicitud_inputs['precio_ml'] = $precioMlAgua;
                    } else {
                        $solicitud_inputs['precio_ml'] = 0;
                    }

                    $registro->volumen_total_final = $agua_inyectable_ml + $suma_volumen_ml;

                    SolicitudInput::create($solicitud_inputs);
                } else {
                    $registro->volumen_total_final = $suma_volumen_ml;
                }
            }

            if ($hasExplicitNutritionDiluents) {
                SolicitudInput::where('solicitud_id', $solicitud_nueva->id)->where('input_id', 37)->delete();
                $registro->volumen_total_final = $suma_volumen_ml + (float) ($registro->sobrellenado_ml ?? 0);
            }

            $registro->suma_volumen = $suma_volumen_ml;
            $registro->save();

            $solicitudes = Solicitud::where('user_id', $user->id)
                ->with('user', 'hospital')
                ->latest()
                ->first();

            $nombreHospital = $solicitudes?->hospital?->name ?? 'Sin hospital asignado';

            $message = Message::create([
                'sender_id' => auth()->id(),
                'subject' => 'Hay una nueva solicitud',
                'body' => $nombreHospital
            ]);

            $administradores = User::role('Admin')->get();
            $notification = new MessageSent($message);

            // Notification::send($administradores, $notification);

            DB::commit();

            session()->flash(
                'swal',
                [
                    'title' => "¡Bien hecho!",
                    'text' => "La solicitud se ha creado con éxito.",
                    'icon' => "success"
                ]
            );

            if ($request->boolean('request_popup')) {
                session()->forget('swal');
                return RequestCreationPopup::saved('nutricionales');
            }

            return redirect()->route('admin.nutricionales.solicitudes.index');
        } catch (\DomainException $e) {
            DB::rollBack();

            return redirect()->back()->withErrors([
                'store' => $e->getMessage()
            ])->withInput();
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return redirect()->back()->withErrors([
                'store' => 'No fue posible guardar la solicitud. Verifica los datos e inténtalo nuevamente.',
            ])->withInput();
        }
    }

    public function edit(Solicitud $solicitud)
    {
        $user = Auth::user();
        abort_if($user->hasAnyRole(['Cliente', 'Institucion']) && (int) $user->hospital_id !== (int) $solicitud->hospital_id, 403);
        $role = $user->roles[0]->name ?? null;

        if ($solicitud->estado !== 'pendiente' && !in_array($role, ['Admin', 'Super Admin'])) {
            abort(Response::HTTP_FORBIDDEN, 'No tienes permisos para editar esta solicitud.');
        }

        $solicitud = Solicitud::with([
            'hospital.instituciones',
            'solicitud_detail',
            'solicitud_patient',
            'input',
        ])->findOrFail($solicitud->id);

        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)->get();

        $hospital = $solicitud->preparationHospital();

        if (!$hospital) {
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'La solicitud no tiene hospital asociado.']);
        }

        if (!$hospital->nutri_medicine_list_id) {
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'El hospital no tiene lista nutricional asignada.']);
        }

        if (!$hospital->laboratory_id) {
            return redirect()->route('admin.nutricionales.solicitudes.index')
                ->withErrors(['error' => 'El hospital no tiene centro de mezclas asignado.']);
        }

        $inputs = Input::join('categories', 'inputs.category_id', '=', 'categories.id')
            ->where('inputs.is_active', 1)
            ->orderBy('orden_enum', 'asc')
            ->select(
                'inputs.*',
                'inputs.id AS input_id'
            )
            ->get();

        $listItems = \App\Models\Nutricionales\NutriMedicineListItem::with([
            'presentation.catalog',
            'presentation.remainders' => function ($query) use ($hospital) {
                $query->where('laboratory_id', $hospital->laboratory_id)
                    ->where('is_active', 1)
                    ->where('current_ml', '>', 0)
                    ->where(function ($query) {
                        $query->whereNull('usable_until')->orWhere('usable_until', '>', now());
                    })
                    ->orderByRaw('usable_until IS NULL ASC')
                    ->orderBy('usable_until')
                    ->orderBy('opened_at');
            },
            'presentation.remainders.nutritionStock',
            'presentation.stocks' => function ($query) use ($hospital) {
                $query->where('laboratory_id', $hospital->laboratory_id)
                    ->where('is_active', 1)
                    ->where('stock_ml_actual', '>', 0)
                    ->where(function ($query) {
                        $query->whereNull('caducidad')->orWhereDate('caducidad', '>=', today());
                    })
                    ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('caducidad')
                    ->orderBy('id');
            },
        ])
            ->where('nutri_medicine_list_id', $hospital->nutri_medicine_list_id)
            ->where('is_active', true)
            ->whereHas('presentation', fn ($query) => $query->where('is_available', true))
            ->get();

        $presentationsByInput = $listItems
            ->filter(fn($item) => $item->presentation && $item->presentation->catalog)
            ->groupBy(fn($item) => $item->presentation->catalog->input_id);

        $activeSelections = \App\Models\Nutricionales\NutritionLaboratoryActivePresentation::with('presentation.catalog')
            ->where('laboratory_id', $hospital->laboratory_id)
            ->whereDate('selected_date', now()->toDateString())
            ->get()
            ->keyBy('nutrition_medicine_catalog_id');

        $inputs = $inputs->map(function ($input) use ($inputs_solicitud, $presentationsByInput, $activeSelections) {
            $solicitudInput = $inputs_solicitud->firstWhere('input_id', $input->input_id);

            $tieneValor = $solicitudInput && (
                (!is_null($solicitudInput->valor) && $solicitudInput->valor !== '') ||
                (!is_null($solicitudInput->valor_ml) && $solicitudInput->valor_ml !== '')
            );

            $presentationsForInput = $presentationsByInput->get($input->input_id, collect());

            $input->presentations_disponibles = $presentationsForInput
                ->map(function ($item) {
                    $presentation = $item->presentation;

                    if (!$presentation) {
                        return null;
                    }

                    $presentation->precio_ml_lista = $item->precio_ml;
                    $presentation->remanente_disponible_ml = round(
                        (float) $presentation->remainders->sum('current_ml'),
                        4
                    );
                    $presentation->remanente_proximo = $presentation->remainders->first();

                    $remainderStocks = $presentation->remainders
                        ->map(function ($remainder) {
                            return [
                                'id' => 'remanente-' . $remainder->id,
                                'lote' => $remainder->lote,
                                'caducidad' => $remainder->caducidad?->format('Y-m-d'),
                                'stock_ml_actual' => (float) $remainder->current_ml,
                                'frascos_actuales' => 0,
                                'is_remainder' => true,
                                'usable_until' => $remainder->usable_until?->format('Y-m-d H:i:s'),
                            ];
                        });

                    $closedStocks = $presentation->stocks
                        ->map(function ($stock) {
                            return [
                                'id' => $stock->id,
                                'lote' => $stock->lote,
                                'caducidad' => $stock->caducidad
                                    ? \Carbon\Carbon::parse($stock->caducidad)->format('Y-m-d')
                                    : null,
                                'stock_ml_actual' => (float) $stock->stock_ml_actual,
                                'frascos_actuales' => (float) ($stock->frascos_actuales ?? 0),
                                'is_remainder' => false,
                                'usable_until' => null,
                            ];
                        });

                    $presentation->stocks_disponibles = $remainderStocks
                        ->concat($closedStocks)
                        ->values();

                    return $presentation;
                })
                ->filter()
                ->values();

            $input->presentation_activa_id = null;
            $input->presentation_precargada_id = $solicitudInput?->nutrition_medicine_presentation_id ?: null;

            $input->lote_precargado = $solicitudInput?->lote ?: null;

            $input->caducidad_precargada = $solicitudInput?->caducidad
                ? \Carbon\Carbon::parse($solicitudInput->caducidad)->format('Y-m-d')
                : null;

            $catalogId = optional(optional($presentationsForInput->first())->presentation)->nutrition_medicine_catalog_id;

            if ($catalogId && isset($activeSelections[$catalogId])) {
                $input->presentation_activa_id = $activeSelections[$catalogId]->nutrition_medicine_presentation_id;
            }

            if (!$input->presentation_precargada_id && $input->presentation_activa_id) {
                $input->presentation_precargada_id = $input->presentation_activa_id;
            }

            if (!$input->presentation_precargada_id && $input->presentations_disponibles->count() > 0) {
                $input->presentation_precargada_id = $input->presentations_disponibles->first()->id;
            }

            if ($tieneValor && $input->presentation_precargada_id) {
                $presentationSeleccionada = $input->presentations_disponibles
                    ->firstWhere('id', $input->presentation_precargada_id);

                if ($presentationSeleccionada) {
                    $stock = $presentationSeleccionada->stocks->first()
                        ?: $presentationSeleccionada->remanente_proximo?->nutritionStock;

                    if ($stock) {
                        if (!$input->lote_precargado) {
                            $input->lote_precargado = $stock->lote;
                        }

                        if (!$input->caducidad_precargada && $stock->caducidad) {
                            $input->caducidad_precargada = \Carbon\Carbon::parse($stock->caducidad)->format('Y-m-d');
                        }
                    }
                }
            }

            return $input;
        });

        $inventarioPorInput = $inputs->mapWithKeys(function ($input) {
            return [
                $input->input_id => [
                    'input_id' => $input->input_id,
                    'presentations' => ($input->presentations_disponibles ?? collect())->map(function ($presentation) {
                        return [
                            'id' => $presentation->id,
                            'denominacion_comercial' => $presentation->denominacion_comercial,
                            'presentacion' => $presentation->presentacion,
                            'presentacion_ml' => (float) $presentation->presentacion_ml,
                            'precio_ml_lista' => (float) ($presentation->precio_ml_lista ?? 0),
                            'remanente_disponible_ml' => (float) ($presentation->remanente_disponible_ml ?? 0),
                            'stocks' => $presentation->stocks_disponibles ?? [],
                        ];
                    })->values(),
                ],
            ];
        });

        $canAssignNutritionDiluentLots = $user->hasAnyRole(['Admin', 'Super Admin']);
        $nutritionDiluents = app(NutritionDiluentService::class)
            ->optionsForHospital($hospital, $solicitud, $canAssignNutritionDiluentLots);
        $selectedNutritionDiluents = $solicitud->diluents()->get()->keyBy('diluent_id');

        return view('admin.nutricionales.solicitudes.edit', compact(
            'solicitud',
            'inputs',
            'inputs_solicitud',
            'presentationsByInput',
            'activeSelections',
            'inventarioPorInput',
            'nutritionDiluents',
            'selectedNutritionDiluents',
            'canAssignNutritionDiluentLots'
        ));
    }

    public function update(Request $request, Solicitud $solicitud)
    {
        abort_if($request->user()->hasAnyRole(['Cliente', 'Institucion'])
            && (int) $request->user()->hospital_id !== (int) $solicitud->hospital_id, 403);
        $adjustments = app(\App\Services\MixtureAdjustmentService::class);
        if (in_array($request->input('accion'), ['aprobar', 'rechazar', 'ajustar'], true)) {
            $adjustments->assertCentral($request->user(), $solicitud);
        }
        if ($request->input('accion') === 'aprobar') {
            $clinicalPayload = app(\App\Services\Clinical\ClinicalPayload::class);
            $clinicalData = $clinicalPayload->withNutritionUnits($request->all());
            $clinicalPayload->validatePatient('nutricionales', $clinicalData);
            $ruleResult = app(\App\Services\ValidationRules\ClinicalRuleEvaluator::class)
                ->evaluate($clinicalPayload->normalize('nutricionales', $clinicalData));
            $blockingFindings = collect($ruleResult['findings'])->where('severity', 'blocking')->values();
            if ($blockingFindings->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'validation_rules' => $blockingFindings->map(fn (array $finding) =>
                        ($finding['message'] ?? 'La mezcla incumple una regla de validación.')
                        .(!empty($finding['calculation']) ? ' '.$finding['calculation'] : '')
                    )->all(),
                ]);
            }

            $identity = $request->validate([
                'nombre_paciente' => 'required|string|max:255',
                'apellidos_paciente' => 'required|string|max:255',
                'registro' => 'nullable|string|max:50',
                'fecha_nacimiento' => 'required|date',
                'fecha_hora_entrega' => 'required|date_format:Y-m-d\TH:i',
            ]);

            $duplicateService = app(NutritionDuplicateRequestService::class);
            $duplicate = $duplicateService->findApprovedForApproval(
                (int) $solicitud->hospital_id,
                $identity,
                (string) $identity['fecha_hora_entrega'],
                (int) $solicitud->id,
                $request->boolean('confirmar_duplicado_aprobacion')
            );

            if ($duplicate) {
                return redirect()->back()->withInput()->with('nutrition_duplicate_confirmation', [
                    'title' => 'Solicitud aprobada para la misma fecha',
                    'message' => 'Este paciente ya tiene una solicitud aprobada para esta fecha de entrega. ¿Deseas aprobar esta solicitud de todos modos?',
                    'confirm_text' => 'Sí, aprobar de todos modos',
                    'confirmation_field' => 'confirmar_duplicado_aprobacion',
                    'form_id' => 'solicitudForm',
                    'action' => 'aprobar',
                    'request' => $duplicateService->confirmationData($duplicate),
                ]);
            }
        }
        DB::beginTransaction();
        $calculationPreview = null;

        try {
            $solicitud = Solicitud::lockForUpdate()->findOrFail($solicitud->id);
            $adjustments->assertWritable($solicitud, $request);
            $estadoAnterior = $solicitud->estado ?? 'pendiente';

            $accion = $request->input('accion', 'actualizar');
            if (in_array($accion, ['aprobar', 'ajustar'], true)) {
                $adjustments->assertPending($solicitud);
            }

            if ($accion === 'rechazar') {
                if (($solicitud->estado ?? 'pendiente') !== 'pendiente') {
                    throw new \Exception('Solo una solicitud pendiente puede rechazarse.');
                }

                $solicitud->estado = 'no_aprobada';
                $solicitud->save();

                DB::commit();

                return $this->redirectAfterSolicitudAction($solicitud, $request)
                    ->with('swal', [
                        'title' => 'Mezcla rechazada',
                        'text' => 'La mezcla fue rechazada correctamente.',
                        'icon' => 'success',
                    ]);
            }

            if ($accion === 'cancelar') {
                if (in_array($solicitud->estado, ['aprobada', 'preparada', 'revisada'], true)) {
                    if (!$this->solicitudYaTieneDevolucionInventario($solicitud)) {
                        $this->devolverStockSolicitud($solicitud);
                    }
                }

                $solicitud->update([
                    'estado' => 'cancelada',
                ]);

                DB::commit();

                session()->flash('swal', [
                    'title' => 'Solicitud cancelada',
                    'text' => 'La solicitud se ha cancelado y el inventario fue devuelto si ya había sido descontado.',
                    'icon' => 'warning',
                ]);

                return redirect()->route('admin.nutricionales.solicitudes.index');
            }

            $fecha_nacimiento = $request->input('fecha_nacimiento');
            $edad = $this->calcularEdad($fecha_nacimiento);

            $inventoryRules = [];
            $inventoryAttributes = [];
            if ($accion === 'aprobar') {
                $requestedInputIds = collect($request->all())
                    ->filter(fn ($value, $key) => preg_match('/^i_(\d+)$/', (string) $key) && (float) $value > 0)
                    ->keys()
                    ->map(fn ($key) => (int) substr((string) $key, 2));
                $bagInputId = (int) $request->input('bolsa_eva');
                if ($bagInputId > 0) $requestedInputIds->push($bagInputId);
                $requestedInputIds = $requestedInputIds->unique()->values();
                $inputNames = Input::whereIn('id', $requestedInputIds)->pluck('description', 'id');

                foreach ($requestedInputIds as $inputId) {
                    $name = (string) ($inputNames[$inputId] ?? 'componente nutricional');
                    $inventoryRules['p_'.$inputId] = ['required', 'integer'];
                    $inventoryRules['l_'.$inputId] = ['required', 'string', 'max:255'];
                    $inventoryRules['c_'.$inputId] = ['required', 'date', 'after_or_equal:today'];
                    $inventoryAttributes['p_'.$inputId] = 'presentación de '.$name;
                    $inventoryAttributes['l_'.$inputId] = 'lote de '.$name;
                    $inventoryAttributes['c_'.$inputId] = 'caducidad de '.$name;
                }
            }

            $request->validate(array_merge([
                'nombre_paciente' => 'required|string|max:255',
                'apellidos_paciente' => 'required|string|max:255',
                'servicio' => 'required|string|max:100',
                'cama' => 'nullable|string|max:50',
                'piso' => 'nullable|string|max:50',
                'registro' => 'nullable|string|max:50',
                'diagnostico' => 'nullable|string|max:255',
                'peso' => 'required|numeric',
                'fecha_nacimiento' => 'required|date',
                'sexo' => 'nullable',
                'via_administracion' => 'required',
                'tiempo_infusion_min' => 'nullable|numeric|gt:0|max:1000',
                'sobrellenado_ml' => 'nullable|numeric',
                'volumen_total' => 'nullable|numeric',
                'npt' => 'required|in:INF,ADULT',
                'observaciones' => 'nullable|string|max:500',
                'fecha_hora_entrega' => 'required|date_format:Y-m-d\TH:i',
                'nombre_medico' => 'required|string|max:255',
                'cedula' => 'required|string|max:50',
                'bolsa_eva' => 'required',
                'velocidad_infusion' => 'nullable|numeric|gt:0|max:100000',
                'hospital_destino' => 'nullable|string|max:255',
            ], $inventoryRules), [], $inventoryAttributes);

            $solicitud->loadMissing('hospital');
            $hospital = $solicitud->preparationHospital();

            if (!$hospital) {
                throw new \Exception('La solicitud no tiene hospital asociado.');
            }

            if (!$hospital->nutri_medicine_list_id) {
                throw new \Exception('El hospital no tiene lista nutricional asignada.');
            }

            if (!$hospital->laboratory_id) {
                throw new \Exception('El hospital no tiene centro de mezclas asignado.');
            }

            $bolsa_eva = (int) $request->input('bolsa_eva');

            $tiempo_infusion_min = $request->input('tiempo_infusion_min');

            if ($tiempo_infusion_min === null || $tiempo_infusion_min === '') {
                $tiempo_infusion_min = 24;
            }

            $solicitud_paciente = $request->only([
                'nombre_paciente',
                'apellidos_paciente',
                'servicio',
                'cama',
                'piso',
                'registro',
                'diagnostico',
                'peso',
                'fecha_nacimiento',
                'sexo',
            ]);

            $solicitud_detalles = $request->only([
                'via_administracion',
                'sobrellenado_ml',
                'volumen_total',
                'npt',
                'observaciones',
                'fecha_hora_entrega',
                'nombre_medico',
                'cedula',
                'velocidad_infusion',
                'hospital_destino',
            ]);

            $solicitud_paciente['edad'] = $edad;
            $solicitud_detalles['tiempo_infusion_min'] = $tiempo_infusion_min;

            if ($accion === 'ajustar') {
                $adjustment = $adjustments->requestAdjustment($solicitud, $request);
                DB::commit();
                return redirect()->route('admin.solicitudes.ajustes.show', [
                    'adjustment' => $adjustment, 'approval_popup' => $request->boolean('approval_popup') ? 1 : null,
                ])->with('success', 'Ajuste solicitado al hospital.')
                    ->with('approval_popup_done', $request->boolean('approval_popup'))
                    ->with('approval_popup_return_to', route('admin.solicitudes.index'));
            }

            $solicitud_patient_u = SolicitudPatient::findOrFail($solicitud->solicitud_patient_id);
            $solicitud_detail_u = SolicitudDetail::findOrFail($solicitud->solicitud_detail_id);

            $solicitud_patient_u->update($solicitud_paciente);
            $solicitud_detail_u->update($solicitud_detalles);

            $peso_paciente = (float) $solicitud_patient_u->peso;

            $originalCaptures = SolicitudInput::where('solicitud_id', $solicitud->id)->get()->keyBy('input_id');
            SolicitudInput::where('solicitud_id', $solicitud->id)->delete();

            $requestData = $request->all();
            $tripletas = [];

            foreach ($requestData as $key => $value) {
                if (preg_match('/^i_[0-9]+$/', $key) && $value !== null && $value !== '') {
                    $numero = (int) explode('_', $key)[1];

                    if ($numero === 40 && (int) $value !== 1) {
                        continue;
                    }

                    $tripletas[$numero] = [
                        "i_{$numero}" => $value,
                        "p_{$numero}" => $requestData["p_{$numero}"] ?? null,
                        "l_{$numero}" => $requestData["l_{$numero}"] ?? null,
                        "c_{$numero}" => $requestData["c_{$numero}"] ?? null,
                    ];
                }
            }

            $registro = SolicitudDetail::findOrFail($solicitud->solicitud_detail_id);
            $explicitDiluentVolume = app(NutritionDiluentService::class)
                ->syncFromRequest(
                    $request,
                    $solicitud,
                    $hospital,
                    $request->user()->hasAnyRole(['Admin', 'Super Admin'])
                );
            $hasExplicitNutritionDiluents = $explicitDiluentVolume > 0;
            $suma_volumen_ml = $explicitDiluentVolume;

            $setInfusionActivo = isset($tripletas[40]) && (int) ($tripletas[40]['i_40'] ?? 0) === 1;

            foreach ($tripletas as $numero => $tripleta) {
                $numero = (int) $numero;

                $resultado = Input::select('description', 'category_id', 'mult', 'div', 'tipo_input')
                    ->where('id', $numero)
                    ->first();

                if (!$resultado) {
                    continue;
                }

                $valor_unidad = $tripleta["i_{$numero}"];

                if ((float) $valor_unidad > 0 && ! $this->inputIsAllowedForNpt($resultado->tipo_input, $registro->npt)) {
                    throw new \DomainException('El componente '.$resultado->description.' no está autorizado para la NPT seleccionada.');
                }

                if ($numero === 40) {
                    $valor_ml = 1;
                } else {
                    if ($registro->npt === 'ADULT') {
                        $valor_ml = ((float) $valor_unidad) * (float) $resultado->mult / (float) $resultado->div;
                    } else {
                        if (in_array((int) $resultado->category_id, [1, 8, 2, 3, 4], true)) {
                            $valor_ml = ((float) $valor_unidad) * $peso_paciente * (float) $resultado->mult / (float) $resultado->div;
                        } else {
                            $valor_ml = ((float) $valor_unidad) * (float) $resultado->mult / (float) $resultado->div;
                        }
                    }

                    $suma_volumen_ml += $valor_ml;
                }

                $presentationId = $tripleta["p_{$numero}"] ?? null;
                $presentation = null;
                $precioMlUnitario = 0;

                if ($presentationId) {
                    $presentation = \App\Models\Nutricionales\NutritionMedicinePresentation::find($presentationId);

                    if ($presentation) {
                        $precioMlUnitario = $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentation);
                    }
                }

                $originalCapture = $originalCaptures->get($numero);
                $capture = $originalCapture?->captured_unit !== null
                    ? ['captured_quantity' => $originalCapture->captured_quantity, 'captured_unit' => $originalCapture->captured_unit]
                    : [];
                SolicitudInput::create([
                    'solicitud_id' => $solicitud->id,
                    'valor' => $valor_unidad,
                    'valor_ml' => $valor_ml,
                    'input_id' => $numero,
                    'nutrition_medicine_presentation_id' => $presentation?->id,
                    'precio_ml' => $precioMlUnitario,
                    'lote' => $tripleta["l_{$numero}"] ?? null,
                    'caducidad' => $tripleta["c_{$numero}"] ?? null,
                ] + $capture);
            }

            if (
                $registro->volumen_total !== null
                && (float) $registro->volumen_total + 0.0001 < $suma_volumen_ml
            ) {
                $calculationPreview = [
                    'sobrellenado_ml' => $registro->sobrellenado_ml,
                    'volumen_total' => $registro->volumen_total,
                    'suma_volumen' => $suma_volumen_ml,
                    'volumen_total_final' => $registro->volumen_total,
                ];

                throw new \Exception(
                    'El volumen total de '.number_format((float) $registro->volumen_total, 2).' mL '
                    .'es menor que la suma calculada de '.number_format($suma_volumen_ml, 2).' mL.'
                );
            }

            if ($registro->sobrellenado_ml != null) {
                if ($registro->volumen_total == null || $registro->volumen_total == 0) {
                    $porcentaje_sobrellenado = $suma_volumen_ml > 0
                        ? ((float) $registro->sobrellenado_ml * 100) / $suma_volumen_ml
                        : 0;

                    $inputs_valores = SolicitudInput::where('solicitud_id', $solicitud->id)
                        ->whereNotIn('input_id', [40])
                        ->get();

                    $suma_volumen_sobrellenado_ml = 0;

                    foreach ($inputs_valores as $input_val) {
                        $valor_en_ml = (float) $input_val->valor_ml;
                        $valor_sobrellenado_ml = (($valor_en_ml * $porcentaje_sobrellenado) / 100) + $valor_en_ml;

                        $suma_volumen_sobrellenado_ml += $valor_sobrellenado_ml;

                        $input_val->valor_sobrellenado = $valor_sobrellenado_ml;
                        $input_val->save();
                    }

                    $registro->suma_volumen_sobrellenado = $suma_volumen_sobrellenado_ml;
                    $registro->volumen_total_final = $suma_volumen_sobrellenado_ml;
                } else {
                    $porcentaje_sobrellenado = ((float) $registro->sobrellenado_ml * 100) / (float) $registro->volumen_total;

                    $inputs_valores = SolicitudInput::where('solicitud_id', $solicitud->id)
                        ->whereNotIn('input_id', [40])
                        ->get();

                    $suma_volumen_sobrellenado_ml = 0;
                    $sumaVolumenBaseSinAgua = 0;

                    foreach ($inputs_valores as $input_val) {
                        $valor_en_ml = (float) $input_val->valor_ml;
                        $sumaVolumenBaseSinAgua += $valor_en_ml;

                        $valor_sobrellenado_ml = (($valor_en_ml * $porcentaje_sobrellenado) / 100) + $valor_en_ml;
                        $suma_volumen_sobrellenado_ml += $valor_sobrellenado_ml;

                        $input_val->valor_sobrellenado = $valor_sobrellenado_ml;
                        $input_val->save();
                    }

                    $registro->suma_volumen_sobrellenado = $suma_volumen_sobrellenado_ml;

                    $agua_inyectable_ml = (float) $registro->volumen_total - $sumaVolumenBaseSinAgua;
                    $agua_valor_sobrellenado = (($agua_inyectable_ml * $porcentaje_sobrellenado) / 100) + $agua_inyectable_ml;

                    $registro->volumen_total_final = $sumaVolumenBaseSinAgua + $agua_inyectable_ml + (float) $registro->sobrellenado_ml;

                    $presentationAguaId = $request->input('p_37');
                    $presentationAgua = $presentationAguaId
                        ? \App\Models\Nutricionales\NutritionMedicinePresentation::find($presentationAguaId)
                        : $this->obtenerPresentacionActivaPorInput($hospital, 37);

                    $precioMlAgua = $presentationAgua
                        ? $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentationAgua)
                        : 0;

                    SolicitudInput::create([
                        'solicitud_id' => $solicitud->id,
                        'valor' => $agua_inyectable_ml,
                        'valor_ml' => $agua_inyectable_ml,
                        'input_id' => 37,
                        'nutrition_medicine_presentation_id' => $presentationAgua?->id,
                        'valor_sobrellenado' => $agua_valor_sobrellenado,
                        'precio_ml' => $precioMlAgua,
                        'lote' => $request->input('l_37'),
                        'caducidad' => $request->input('c_37'),
                    ]);
                }
            } else {
                if ($registro->volumen_total != null && $registro->volumen_total != 0) {
                    $agua_inyectable_ml = $setInfusionActivo
                        ? ((float) $registro->volumen_total - $suma_volumen_ml) + 1
                        : (float) $registro->volumen_total - $suma_volumen_ml;

                    $presentationAguaId = $request->input('p_37');
                    $presentationAgua = $presentationAguaId
                        ? \App\Models\Nutricionales\NutritionMedicinePresentation::find($presentationAguaId)
                        : $this->obtenerPresentacionActivaPorInput($hospital, 37);

                    $precioMlAgua = $presentationAgua
                        ? $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentationAgua)
                        : 0;

                    SolicitudInput::create([
                        'solicitud_id' => $solicitud->id,
                        'valor' => $agua_inyectable_ml,
                        'valor_ml' => $agua_inyectable_ml,
                        'input_id' => 37,
                        'nutrition_medicine_presentation_id' => $presentationAgua?->id,
                        'precio_ml' => $precioMlAgua,
                        'lote' => $request->input('l_37'),
                        'caducidad' => $request->input('c_37'),
                    ]);

                    $registro->volumen_total_final = $agua_inyectable_ml + $suma_volumen_ml;
                } else {
                    $registro->volumen_total_final = $suma_volumen_ml;
                }
            }

            if ($hasExplicitNutritionDiluents) {
                SolicitudInput::where('solicitud_id', $solicitud->id)->where('input_id', 37)->delete();
                $registro->volumen_total_final = $suma_volumen_ml + (float) ($registro->sobrellenado_ml ?? 0);
            }

            $registro->suma_volumen = $suma_volumen_ml;
            $calculationPreview = [
                'sobrellenado_ml' => $registro->sobrellenado_ml,
                'volumen_total' => $registro->volumen_total,
                'suma_volumen' => $registro->suma_volumen,
                'volumen_total_final' => $registro->volumen_total_final,
            ];

            $presentationBolsaEvaId = $request->input('p_' . $bolsa_eva);
            $presentationBolsaEva = $presentationBolsaEvaId
                ? \App\Models\Nutricionales\NutritionMedicinePresentation::find($presentationBolsaEvaId)
                : null;

            $precioBolsaEva = $presentationBolsaEva
                ? $this->obtenerPrecioMlHospitalPorPresentacion($hospital, $presentationBolsaEva)
                : 0;

            SolicitudInput::create([
                'solicitud_id' => $solicitud->id,
                'valor' => 0,
                'valor_ml' => 0,
                'input_id' => $bolsa_eva,
                'nutrition_medicine_presentation_id' => $presentationBolsaEva?->id,
                'lote' => $request->input('l_' . $bolsa_eva),
                'caducidad' => $request->input('c_' . $bolsa_eva),
                'precio_ml' => $precioBolsaEva,
            ]);

            if ($accion === 'aprobar' && $estadoAnterior === 'pendiente') {
                $inputsFinales = SolicitudInput::where('solicitud_id', $solicitud->id)
                    ->whereNotIn('input_id', function ($query) {
                        $query->select('id')
                            ->from('inputs')
                            ->where('category_id', '=', 6);
                    })
                    ->whereNotIn('input_id', [40])
                    ->get();

                foreach ($inputsFinales as $inputFinal) {
                    $presentationId = $inputFinal->nutrition_medicine_presentation_id;

                    if (!$presentationId) {
                        continue;
                    }

                    $presentation = \App\Models\Nutricionales\NutritionMedicinePresentation::find($presentationId);

                    if (!$presentation) {
                        continue;
                    }

                    $cantidadMlADescontar = $inputFinal->valor_sobrellenado ?? $inputFinal->valor_ml ?? 0;

                    if ((float) $cantidadMlADescontar > 0) {
                        $stockUsado = $this->descontarStockPresentacion(
                            $hospital,
                            $presentation,
                            (float) $cantidadMlADescontar,
                            (int) $solicitud->id,
                            null,
                            $inputFinal->lote
                        );

                        $inputFinal->lote = $stockUsado->lote;
                        $inputFinal->caducidad = $stockUsado->caducidad;
                        $inputFinal->save();
                    }
                }

                $insumosPorPieza = SolicitudInput::where('solicitud_id', $solicitud->id)
                    ->whereIn('input_id', [$bolsa_eva, 40])
                    ->whereNotNull('nutrition_medicine_presentation_id')
                    ->get();

                foreach ($insumosPorPieza as $insumoPieza) {
                    $presentation = \App\Models\Nutricionales\NutritionMedicinePresentation::with('catalog')
                        ->find($insumoPieza->nutrition_medicine_presentation_id);

                    if (!$presentation) {
                        continue;
                    }

                    $stockUsado = $this->descontarStockPresentacion(
                        $hospital,
                        $presentation,
                        max(1, (float) ($presentation->presentacion_ml ?? 0)),
                        (int) $solicitud->id,
                        1,
                        $insumoPieza->lote
                    );

                    $insumoPieza->lote = $stockUsado->lote;
                    $insumoPieza->caducidad = $stockUsado->caducidad;
                    $insumoPieza->save();
                }
            }

            $registro->save();

            if ($accion === 'aprobar' && $estadoAnterior === 'pendiente') {
                $adjustments->completeApproval($solicitud, $request);
                $solicitud->estado = 'aprobada';
                $solicitud->validated_by = $this->nombreUsuarioActual();
                $solicitud->validated_at = now();

                $this->generarLoteNutricional($solicitud);
                $this->generarRemisionNutricional($solicitud);
            }

            $solicitud->save();

            if ($accion === 'aprobar') {
                session()->flash('swal', [
                    'title' => 'Solicitud Aprobada',
                    'text' => 'La solicitud se ha aprobado con éxito.',
                    'icon' => 'success',
                ]);
            } else {
                session()->flash('swal', [
                    'title' => 'Solicitud Actualizada',
                    'text' => 'La solicitud se ha editado con éxito.',
                    'icon' => 'success',
                ]);
            }

            DB::commit();

            return $this->redirectAfterSolicitudAction($solicitud, $request);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            $response = redirect()->back()->withErrors([
                'stock' => $e->getMessage(),
            ])->withInput();

            if ($calculationPreview !== null) {
                $response->with('nutrition_calculation_preview', $calculationPreview);
            }

            return $response;
        }
    }

    private function inputIsAllowedForNpt(?string $inputType, string $npt): bool
    {
        $normalizedType = mb_strtolower(trim((string) ($inputType ?: 'ambos')));
        $normalizedType = str_replace(['ñ', 'á', 'é', 'í', 'ó', 'ú'], ['n', 'a', 'e', 'i', 'o', 'u'], $normalizedType);

        return $normalizedType === 'ambos'
            || ($npt === 'ADULT' && $normalizedType === 'adulto')
            || ($npt === 'INF' && in_array($normalizedType, ['nino', 'pediatrico'], true));
    }

    private function obtenerPresentacionActivaPorInput($hospital, int $inputId): ?NutritionMedicinePresentation
    {
        if (!$hospital || !$hospital->laboratory_id) {
            return null;
        }

        $active = \App\Models\Nutricionales\NutritionLaboratoryActivePresentation::with('presentation.catalog')
            ->where('laboratory_id', $hospital->laboratory_id)
            ->whereDate('selected_date', now()->toDateString())
            ->get()
            ->first(function ($item) use ($inputId) {
                return optional(optional($item->presentation)->catalog)->input_id == $inputId;
            });

        return $active?->presentation;
    }

    private function obtenerPrecioMlHospitalPorPresentacion($hospital, NutritionMedicinePresentation $presentation): float
    {
        if (!$hospital || !$hospital->nutri_medicine_list_id) {
            throw new \Exception('El hospital no tiene lista nutricional asignada.');
        }

        $itemLista = NutriMedicineListItem::where('nutri_medicine_list_id', $hospital->nutri_medicine_list_id)
            ->where('nutrition_medicine_presentation_id', $presentation->id)
            ->where('is_active', true)
            ->whereHas('presentation', fn ($query) => $query->where('is_available', true))
            ->first();

        if (!$itemLista) {
            throw new \Exception("La presentación {$presentation->denominacion_comercial} no existe en la lista nutricional del hospital.");
        }

        return (float) $itemLista->precio_ml;
    }

    private function usaInventarioPorPieza(NutritionMedicinePresentation $presentation): bool
    {
        $catalog = $presentation->catalog;
        $genericName = mb_strtolower((string) ($catalog->denominacion_generica ?? ''));
        $inputId = (int) ($catalog->input_id ?? 0);
        $categoryId = (int) ($catalog->category_id ?? 0);

        return $categoryId === 6
            || $inputId === 40
            || str_contains($genericName, 'bolsa eva')
            || str_contains($genericName, 'set de infusión')
            || str_contains($genericName, 'set de infusion');
    }

    private function descontarStockPresentacion(
        ?Hospital $hospital,
        NutritionMedicinePresentation $presentation,
        float $cantidadMl,
        int $solicitudId,
        ?float $cantidadPiezas = null,
        ?string $loteSolicitado = null
    ): MedicineLaboratoryStock {
        if (!$hospital || !$hospital->laboratory_id) {
            throw new \Exception('El hospital no tiene laboratorio asignado.');
        }

        if ($cantidadMl <= 0) {
            throw new \Exception('La cantidad a descontar debe ser mayor a 0.');
        }

        $presentacionMl = (float) ($presentation->presentacion_ml ?? 0);

        if ($presentacionMl <= 0) {
            throw new \Exception("La presentación {$presentation->denominacion_comercial} no tiene presentacion_ml configurado.");
        }

        $controlPorPieza = $this->usaInventarioPorPieza($presentation);
        $cantidadFrascos = $controlPorPieza
            ? max(1, (float) ($cantidadPiezas ?? 1))
            : (float) ceil($cantidadMl / $presentacionMl);

        if (!$controlPorPieza) {
            return $this->descontarMedicamentoConRemanentes(
                $hospital,
                $presentation,
                $cantidadMl,
                $solicitudId,
                $presentacionMl,
                $loteSolicitado
            );
        }

        $stockBaseQuery = MedicineLaboratoryStock::where('nutrition_medicine_presentation_id', $presentation->id)
            ->where('laboratory_id', $hospital->laboratory_id)
            ->where('is_active', 1)
            ->when(trim((string) $loteSolicitado) !== '', fn ($query) => $query->where('lote', trim((string) $loteSolicitado)))
            ->where(function ($q) {
                $q->whereNull('caducidad')
                    ->orWhereDate('caducidad', '>=', now()->toDateString());
            });

        $stock = (clone $stockBaseQuery)
            ->where('frascos_actuales', '>=', $cantidadFrascos)
            ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
            ->orderBy('caducidad')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (!$stock) {
            $stocksVigentes = (clone $stockBaseQuery)
                ->with('warehouse')
                ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
                ->orderBy('caducidad')
                ->orderBy('id')
                ->get();

            throw new \Exception($this->mensajeStockInsuficiente(
                $hospital,
                $presentation,
                $cantidadFrascos,
                'pieza(s)',
                $stocksVigentes,
                $loteSolicitado
            ));
        }

        $stockAntes = (float) $stock->stock_ml_actual;
        $frascosAntes = (float) $stock->frascos_actuales;
        $stockDescontarMl = $controlPorPieza ? ($cantidadFrascos * $presentacionMl) : $cantidadMl;
        $stockDespues = max(0, $stockAntes - $stockDescontarMl);
        $frascosDespues = max(0, $frascosAntes - $cantidadFrascos);

        $stock->update([
            'stock_ml_actual' => $stockDespues,
            'frascos_actuales' => $frascosDespues,
            'is_active' => $stockDespues > 0,
        ]);

        \App\Models\Nutricionales\MedicineStockMovement::create([
            'medicine_laboratory_stock_id' => $stock->id,
            'warehouse_id' => $stock->warehouse_id,
            'user_id' => auth()->id(),
            'tipo' => 'salida',
            'cantidad_ml' => $stockDescontarMl,
            'cantidad_frascos' => $cantidadFrascos,
            'stock_antes' => $stockAntes,
            'stock_despues' => $stockDespues,
            'frascos_antes' => $frascosAntes,
            'frascos_despues' => $frascosDespues,
            'reference_type' => 'Solicitud',
            'reference_id' => $solicitudId,
            'notes' => $controlPorPieza
                ? 'Descuento automático por aprobación de solicitud nutricional (control por pieza)'
                : 'Descuento automático por aprobación de solicitud nutricional',
        ]);

        return $stock;
    }

    private function descontarMedicamentoConRemanentes(
        Hospital $hospital,
        NutritionMedicinePresentation $presentation,
        float $cantidadMl,
        int $solicitudId,
        float $presentacionMl,
        ?string $loteSolicitado = null
    ): MedicineLaboratoryStock {
        $remainderService = app(MedicineRemainderService::class);
        $remainderResult = $remainderService->consumeAvailable(
            'nutricional',
            (int) $presentation->id,
            (int) $hospital->laboratory_id,
            $cantidadMl,
            'Solicitud',
            $solicitudId,
            null,
            auth()->id(),
            $loteSolicitado
        );

        $cantidadPendiente = (float) $remainderResult['remaining_ml'];
        $stockUsado = null;

        if (!empty($remainderResult['allocations'])) {
            $stockId = collect($remainderResult['allocations'])
                ->pluck('medicine_laboratory_stock_id')
                ->filter()
                ->first();
            $stockUsado = $stockId ? MedicineLaboratoryStock::find($stockId) : null;
        }

        if ($cantidadPendiente <= 0.0001) {
            if (!$stockUsado) {
                throw new \Exception('El remanente consumido no tiene un lote de inventario asociado.');
            }

            return $stockUsado;
        }

        $frascosAbrir = (int) ceil($cantidadPendiente / $presentacionMl);
        $stock = MedicineLaboratoryStock::query()
            ->where('nutrition_medicine_presentation_id', $presentation->id)
            ->where('laboratory_id', $hospital->laboratory_id)
            ->where('is_active', 1)
            ->when(trim((string) $loteSolicitado) !== '', fn ($query) => $query->where('lote', trim((string) $loteSolicitado)))
            ->where('frascos_actuales', '>=', $frascosAbrir)
            ->where(function ($query) {
                $query->whereNull('caducidad')
                    ->orWhereDate('caducidad', '>=', now()->toDateString());
            })
            ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
            ->orderBy('caducidad')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (!$stock) {
            $stocksVigentes = MedicineLaboratoryStock::query()
                ->with('warehouse')
                ->where('nutrition_medicine_presentation_id', $presentation->id)
                ->where('laboratory_id', $hospital->laboratory_id)
                ->where('is_active', 1)
                ->when(trim((string) $loteSolicitado) !== '', fn ($query) => $query->where('lote', trim((string) $loteSolicitado)))
                ->where(function ($query) {
                    $query->whereNull('caducidad')
                        ->orWhereDate('caducidad', '>=', now()->toDateString());
                })
                ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
                ->orderBy('caducidad')
                ->orderBy('id')
                ->get();

            throw new \Exception($this->mensajeStockInsuficiente(
                $hospital,
                $presentation,
                $frascosAbrir,
                'frasco(s)',
                $stocksVigentes,
                $loteSolicitado,
                'Volumen pendiente después de usar remanentes: '.$this->formatearCantidadStock($cantidadPendiente).' mL.'
            ));
        }

        $stockAntes = (float) $stock->stock_ml_actual;
        $frascosAntes = (float) $stock->frascos_actuales;
        $mlAbiertos = $frascosAbrir * $presentacionMl;
        $stockDespues = max(0, $stockAntes - $mlAbiertos);
        $frascosDespues = max(0, $frascosAntes - $frascosAbrir);

        $stock->update([
            'stock_ml_actual' => $stockDespues,
            'frascos_actuales' => $frascosDespues,
            'is_active' => $frascosDespues > 0,
        ]);

        MedicineStockMovement::create([
            'medicine_laboratory_stock_id' => $stock->id,
            'warehouse_id' => $stock->warehouse_id,
            'user_id' => auth()->id(),
            'tipo' => 'salida',
            'cantidad_ml' => $mlAbiertos,
            'cantidad_frascos' => $frascosAbrir,
            'stock_antes' => $stockAntes,
            'stock_despues' => $stockDespues,
            'frascos_antes' => $frascosAntes,
            'frascos_despues' => $frascosDespues,
            'reference_type' => 'Solicitud',
            'reference_id' => $solicitudId,
            'notes' => 'Apertura de envase(s); el volumen no usado se registra como remanente.',
        ]);

        $porConsumir = $cantidadPendiente;
        for ($i = 0; $i < $frascosAbrir; $i++) {
            $usadoDelFrasco = min($presentacionMl, $porConsumir);
            $remainderService->openContainer([
                'domain' => 'nutricional',
                'laboratory_id' => $hospital->laboratory_id,
                'warehouse_id' => $stock->warehouse_id,
                'nutrition_medicine_presentation_id' => $presentation->id,
                'medicine_laboratory_stock_id' => $stock->id,
                'lote' => $stock->lote,
                'caducidad' => $stock->caducidad,
                'stability_hours' => $presentation->stability_hours,
                'reference_type' => 'Solicitud',
                'reference_id' => $solicitudId,
                'user_id' => auth()->id(),
            ], $presentacionMl, $usadoDelFrasco);
            $porConsumir = max(0, $porConsumir - $usadoDelFrasco);
        }

        return $stock;
    }

    private function mensajeStockInsuficiente(
        ?Hospital $hospital,
        NutritionMedicinePresentation $presentation,
        float $cantidadRequerida,
        string $unidad,
        $stocksVigentes,
        ?string $loteSolicitado = null,
        ?string $detalleAdicional = null
    ): string {
        $presentation->loadMissing(['catalog.input', 'catalog.category']);

        $catalogo = $presentation->catalog;
        $nombreInsumo = trim((string) ($catalogo?->input?->description
            ?: $catalogo?->denominacion_generica
            ?: 'Insumo sin nombre'));
        $seccion = trim((string) ($catalogo?->category?->name ?: 'Sin sección'));
        $datosPresentacion = array_values(array_filter([
            trim((string) $presentation->denominacion_comercial),
            trim((string) $presentation->presentacion),
        ]));
        $presentacionCompleta = implode(' — ', $datosPresentacion) ?: 'Sin descripción';
        $cantidadDisponible = (float) collect($stocksVigentes)->sum('frascos_actuales');
        $lote = trim((string) $loteSolicitado);
        $hospitalNombre = trim((string) ($hospital?->name ?: 'Hospital sin nombre'));

        $detalleLotes = collect($stocksVigentes)
            ->take(4)
            ->map(function (MedicineLaboratoryStock $stock) {
                $nombreAlmacen = trim((string) ($stock->warehouse?->name ?: 'almacén no especificado'));
                $loteStock = trim((string) ($stock->lote ?: 'sin lote'));
                $caducidad = $stock->caducidad?->format('d/m/Y') ?: 'sin caducidad';

                return $loteStock.' ('.$this->formatearCantidadStock((float) $stock->frascos_actuales)
                    .' pieza(s), '.$nombreAlmacen.', cad. '.$caducidad.')';
            })
            ->implode('; ');

        $partes = [
            'Stock insuficiente para el insumo "'.$nombreInsumo.'" (sección: '.$seccion.').',
            'Presentación seleccionada: '.$presentacionCompleta.' [ID '.$presentation->id.'].',
            'Lote seleccionado: '.($lote !== '' ? $lote : 'sin lote').'.',
            'Requerido: '.$this->formatearCantidadStock($cantidadRequerida).' '.$unidad
                .'; existencia vigente total: '.$this->formatearCantidadStock($cantidadDisponible).' pieza(s).',
            'Hospital: '.$hospitalNombre.'.',
        ];

        if ($detalleLotes !== '') {
            $partes[] = 'Lotes vigentes: '.$detalleLotes.'.';
        } else {
            $partes[] = 'No existen lotes activos y vigentes de esta presentación en el inventario asignado.';
        }

        if ($detalleAdicional) {
            $partes[] = $detalleAdicional;
        }

        $partes[] = 'Revisa el renglón "'.$nombreInsumo.'" o registra existencia para esa presentación.';

        return implode("\n", $partes);
    }

    private function formatearCantidadStock(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 3, '.', ','), '0'), '.');
    }

    public function show(Solicitud $solicitud)
    {
        $user = Auth::user();
        $role = $user->roles[0]->name;

        if ($user->isInstitutionAccount() ? ! $user->canConsultHospital($solicitud->hospital_id)
            : (!in_array($role, ['Admin', 'Super Admin']) && $solicitud->user_id != $user->id)) {
            abort(Response::HTTP_NOT_FOUND, 'Página no encontrada');
        }

        $solicitud_detalles = Solicitud::with(
            'user',
            'solicitud_detail',
            'solicitud_patient',
            'input',
            'hospital'
        )->findOrFail($solicitud->id);

        $inputs = Input::join('categories', 'inputs.category_id', '=', 'categories.id')
            ->where('inputs.is_active', 1)
            ->orderBy('orden_enum', 'asc')
            ->select(
                'inputs.*',
                'inputs.id AS input_id'
            )
            ->get();

        $inputs_solicitud = SolicitudInput::with([
            'input',
            'presentation.catalog'
        ])
            ->where('solicitud_id', $solicitud->id)
            ->get();

        $inputs = $inputs->map(function ($input) use ($inputs_solicitud) {
            $solicitudInput = $inputs_solicitud->firstWhere('input_id', $input->input_id);

            $input->presentation_ml = optional(optional($solicitudInput)->presentation)->presentacion_ml;
            $input->denominacion_comercial = optional(optional($solicitudInput)->presentation)->denominacion_comercial;
            $input->denominacion_generica = optional(optional(optional($solicitudInput)->presentation)->catalog)->denominacion_generica;
            $input->lote = $solicitudInput?->lote;
            $input->caducidad = $solicitudInput?->caducidad;

            return $input;
        });

        return view('admin.nutricionales.solicitudes.show', compact(
            'solicitud',
            'inputs_solicitud',
            'solicitud_detalles',
            'inputs'
        ));
    }
    public function solicitud(Solicitud $solicitud)
    {
        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input',
                'presentation.catalog',
            ])
            ->get();

        $arreglo_resultado = [];
        foreach ($inputs_solicitud as $resultado) {
            $input_id = $resultado['input_id'];
            $valor = $resultado['valor'];
            $descripcion = $resultado['input']['description'];

            $arreglo_resultado[] = [
                'input_id' => $input_id,
                'valor' => $valor,
                'descripcion' => $descripcion
            ];
        }


        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input.nutritionMedicineCatalog.presentations',
                'presentation.catalog',
            ])
            ->get();

        // return $arreglo_resultado;
        //print_r($inputs_solicitud);
        //return $inputs_solicitud;
        $solicitud_detalles = Solicitud::with('user', 'solicitud_detail', 'solicitud_patient', 'input', 'hospital')
            ->find($solicitud->id);
        $set_infusion = SolicitudInput::where('solicitud_id', $solicitud['id'])
            ->where('input_id', 40) // Filtrar por input_id igual a 40
            ->with(['input', 'presentation.catalog'])
            ->first();

        //return $solicitud_detalles;
        $pdf = Pdf::loadView('pdfs.nutricionales.solicitud', \compact('solicitud_detalles', 'arreglo_resultado', 'inputs_solicitud', 'set_infusion'));

        return $pdf->stream();
    }


    public function ordenPreparacion(Solicitud $solicitud, bool $soloInspeccion = false)
    {

        $solicitud->load('hospital.nutriMedicineList', 'inspeccionNutricional');
        $hospital = $solicitud->hospital;
        $imprimirMarcas = (bool) optional($hospital?->nutriMedicineList)->active_brands;
        $inspectionWorkflow = $solicitud->inspeccionNutricional;
        $inspeccion = $inspectionWorkflow;
        if (! $inspeccion?->inspection_completed_at
            || ! is_numeric($inspeccion->peso_mezcla)
            || (float) $inspeccion->peso_mezcla <= 0
            || blank($inspeccion->aprobo_nombre)) {
            $inspeccion = null;
        }
        $elaboroNombre = $this->nombreUsuario($solicitud->user);
        $validacionNombre = $this->nombreUsuarioDesdeTexto($solicitud->validated_by);
        $revisoNombre = $this->nombreUsuarioDesdeTexto($inspeccion?->reviso_nombre);
        $validoNombre = $this->nombreUsuarioDesdeTexto($inspeccion?->aprobo_nombre);
        $preparoNombre = $this->nombreUsuarioDesdeTexto($inspectionWorkflow?->preparo_nombre);

        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input.nutritionMedicineCatalog.presentations.stocks' => function ($query) use ($solicitud) {
                    $query->where('laboratory_id', $solicitud->hospital->laboratory_id)
                        ->where('is_active', 1)
                        ->orderBy('caducidad')
                        ->orderBy('id');
                },
                'presentation.stocks' => function ($query) use ($solicitud) {
                    $query->where('laboratory_id', $solicitud->hospital->laboratory_id)
                        ->where('is_active', 1)
                        ->orderBy('caducidad')
                        ->orderBy('id');
                },
                'presentation.catalog',
            ])
            ->get();

        $inputs_solicitud = \App\Support\NutritionAdditionOrder::sort($inputs_solicitud);

        $solicitud_detalles = Solicitud::with([
            'hospital',
            'solicitud_detail',
            'solicitud_patient',
            'input.input.nutritionMedicineCatalog.presentations',
            'input.presentation.catalog',
        ])->findOrFail($solicitud->id);

        $bolsa_eva = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->with([
                'input.nutritionMedicineCatalog.presentations',
                'presentation.catalog',
            ])
            ->first();

        $set_infusion = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->where('input_id', 40)
            ->with([
                'input.nutritionMedicineCatalog.presentations',
                'presentation.catalog',
            ])
            ->first();

        $theoreticalWeight = app(NutritionTheoreticalWeightService::class)->calculate($inputs_solicitud);

        $presentationIds = $inputs_solicitud
            ->concat([$bolsa_eva, $set_infusion])
            ->filter()
            ->pluck('nutrition_medicine_presentation_id')
            ->filter()
            ->unique()
            ->values();

        $lotesPorPresentacion = collect();

        if ($presentationIds->isNotEmpty() && $hospital?->laboratory_id) {
            $lotesPorPresentacion = MedicineLaboratoryStock::whereIn('nutrition_medicine_presentation_id', $presentationIds)
                ->where('laboratory_id', $hospital->laboratory_id)
                ->orderByRaw('CASE WHEN caducidad IS NULL THEN 1 ELSE 0 END')
                ->orderBy('caducidad')
                ->orderBy('id')
                ->get()
                ->groupBy('nutrition_medicine_presentation_id')
                ->map(fn($stocks) => $stocks->first());

            $lotesUsados = MedicineStockMovement::query()
                ->join('medicine_laboratory_stocks as mls', 'mls.id', '=', 'medicine_stock_movements.medicine_laboratory_stock_id')
                ->where('medicine_stock_movements.reference_type', 'Solicitud')
                ->where('medicine_stock_movements.reference_id', $solicitud->id)
                ->where('medicine_stock_movements.tipo', 'salida')
                ->whereIn('mls.nutrition_medicine_presentation_id', $presentationIds)
                ->select(
                    'mls.nutrition_medicine_presentation_id',
                    'mls.lote',
                    'mls.caducidad'
                )
                ->get()
                ->keyBy('nutrition_medicine_presentation_id');

            $lotesUsados->each(function ($lote, $presentationId) use ($lotesPorPresentacion) {
                $lotesPorPresentacion->put($presentationId, $lote);
            });
        }

        $pdf = Pdf::loadView('pdfs.nutricionales.orden-de-preparacion', compact(
            'solicitud_detalles',
            'inputs_solicitud',
            'bolsa_eva',
            'set_infusion',
            'imprimirMarcas',
            'lotesPorPresentacion',
            'inspeccion',
            'elaboroNombre',
            'validacionNombre',
            'revisoNombre',
            'validoNombre',
            'preparoNombre',
            'theoreticalWeight',
            'soloInspeccion'
        ));

        $fileName = $soloInspeccion
            ? "inspeccion-{$solicitud->id}.pdf"
            : "orden-preparacion-{$solicitud->id}.pdf";

        return $pdf->stream($fileName);
    }

    public function inspeccion(Solicitud $solicitud)
    {
        return $this->ordenPreparacion($solicitud, true);
    }

    public function remision(Request $request, Solicitud $solicitud, InstitutionBillingPricingService $pricing)
    {
        $solicitud->load('hospital.nutriMedicineList.distributor');

        $hospital = $solicitud->hospital;
        $nutriMedicineListId = $hospital?->nutri_medicine_list_id;
        $priceList = $hospital?->nutriMedicineList;
        $imprimirMarcas = (bool) optional($hospital?->nutriMedicineList)->active_brands;
        $subdistributor = $hospital?->nutriMedicineList?->distributor;
        $subdistributorOnly = $request->boolean('subdistribuidor');
        abort_if($subdistributorOnly && !$subdistributor, 404);
        $distributor = $subdistributorOnly ? $subdistributor : null;

        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->get();

        $solicitud_detalles = Solicitud::with([
            'hospital',
            'solicitud_detail',
            'solicitud_patient',

            'input.input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                $query->with([
                    'listItems' => function ($q) use ($nutriMedicineListId) {
                        if ($nutriMedicineListId) {
                            $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                        }
                    },
                ]);
            },
            'input.presentation.catalog',
            'input.presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                if ($nutriMedicineListId) {
                    $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                }
            },
        ])->findOrFail($solicitud->id);

        $bolsa_eva = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->first();

        $set_infusion = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->where('input_id', 40)
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->first();

        $pricingSummary = $pricing->priceNutritionRequest($solicitud_detalles);
        $theoreticalWeight = app(NutritionTheoreticalWeightService::class)->calculate($inputs_solicitud);
        $almacenesPorSolicitudInput = $this->almacenesPorSolicitudInput(
            $solicitud_detalles,
            $inputs_solicitud
                ->concat([$bolsa_eva, $set_infusion])
                ->filter()
        );

        $medicalAuthorizationObservation = null;
        $clinicalReview = ClinicalReview::query()
            ->where('record_type', 'solicituds')
            ->where('record_id', $solicitud->id)
            ->whereNotNull('used_at')
            ->whereNotNull('medical_authorization')
            ->latest('used_at')
            ->first();

        if ($clinicalReview) {
            try {
                $authorization = $clinicalReview->medical_authorization;
                $acceptedWarnings = collect($authorization['findings'] ?? [])
                    ->filter(fn ($finding) => is_array($finding) && ($finding['severity'] ?? null) === 'authorization')
                    ->map(function ($finding) {
                        $message = preg_replace(
                            '/[;,.]?\s*(?:se\s+)?requiere\s+(?:valoraci[oó]n|evaluaci[oó]n|autorizaci[oó]n)\s+m[eé]dica(?:\s+[^.]+)?\.?/iu',
                            '.',
                            (string) ($finding['message'] ?? '')
                        );

                        return collect([$message, $finding['calculation'] ?? null])
                            ->map(fn ($text) => trim(preg_replace('/\s+/u', ' ', (string) $text)))
                            ->filter()
                            ->implode(' ');
                    })
                    ->filter()
                    ->values();

                if ($acceptedWarnings->isNotEmpty()) {
                    $medicalAuthorizationObservation = $acceptedWarnings->implode(' | ');
                }
            } catch (DecryptException) {
                report(new \RuntimeException('No fue posible descifrar la autorización médica de la solicitud '.$solicitud->id.'.'));
            }
        }

        $pdf = Pdf::loadView('pdfs.nutricionales.remision', compact(
            'solicitud_detalles',
            'inputs_solicitud',
            'bolsa_eva',
            'set_infusion',
            'imprimirMarcas',
            'distributor',
            'priceList',
            'pricingSummary',
            'theoreticalWeight',
            'almacenesPorSolicitudInput',
            'medicalAuthorizationObservation'
        ))->setPaper('letter', 'portrait');

        $filename = $subdistributorOnly
            ? "remision-subdistribuidor-{$solicitud->id}.pdf"
            : "remision-{$solicitud->id}.pdf";

        return $pdf->stream($filename);
    }

    public function envio(Solicitud $solicitud)
    {
        $solicitud->load('hospital.nutriMedicineList');

        $hospital = $solicitud->hospital;
        $nutriMedicineListId = $hospital?->nutri_medicine_list_id;
        $imprimirMarcas = (bool) optional($hospital?->nutriMedicineList)->active_brands;

        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->get();

        $solicitud_detalles = Solicitud::with([
            'hospital',
            'solicitud_detail',
            'solicitud_patient',

            'input.input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                $query->with([
                    'listItems' => function ($q) use ($nutriMedicineListId) {
                        if ($nutriMedicineListId) {
                            $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                        }
                    },
                ]);
            },
            'input.presentation.catalog',
            'input.presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                if ($nutriMedicineListId) {
                    $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                }
            },
        ])->findOrFail($solicitud->id);

        $bolsa_eva = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->first();

        $set_infusion = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->where('input_id', 40)
            ->with([
                'input.nutritionMedicineCatalog.presentations' => function ($query) use ($nutriMedicineListId) {
                    $query->with([
                        'listItems' => function ($q) use ($nutriMedicineListId) {
                            if ($nutriMedicineListId) {
                                $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                            }
                        },
                    ]);
                },
                'presentation.catalog',
                'presentation.listItems' => function ($q) use ($nutriMedicineListId) {
                    if ($nutriMedicineListId) {
                        $q->where('nutri_medicine_list_id', $nutriMedicineListId);
                    }
                },
            ])
            ->first();

        $pdf = Pdf::loadView(
            'pdfs.nutricionales.envio',
            compact(
                'solicitud_detalles',
                'inputs_solicitud',
                'bolsa_eva',
                'set_infusion',
                'imprimirMarcas'
            )
        );

        return $pdf->stream();
    }


    public function etiqueta(Solicitud $solicitud, LabelPrintingService $labelPrinting)
    {
        $summary = $labelPrinting->summary(LabelPrintingService::NUTRITION, (int) $solicitud->id);

        return view('admin.labels.print', [
            'documentLabel' => "Solicitud nutricional #{$solicitud->id}",
            'summary' => $summary,
            'printRoute' => route('admin.nutricionales.solicitudes.etiqueta.imprimir', $solicitud),
        ] + $labelPrinting->reprintViewData($solicitud, LabelPrintingService::NUTRITION, auth()->user(), $summary['has_prints']));
    }

    public function imprimirEtiqueta(Request $request, Solicitud $solicitud, LabelPrintingService $labelPrinting)
    {
        $data = $request->validate(['reprint_id' => ['sometimes', 'required', 'integer', 'min:1']]);

        return DB::transaction(function () use ($solicitud, $request, $labelPrinting, $data) {
            $print = $labelPrinting->recordPrint(
                $solicitud, LabelPrintingService::NUTRITION, $request->user(),
                isset($data['reprint_id']) ? (int) $data['reprint_id'] : null, $request->ip()
            );

            return $this->etiquetaPdf($solicitud, $print->copies);
        });
    }

    private function etiquetaPdf(Solicitud $solicitud, int $copies)
    {
        $inputs_solicitud = SolicitudInput::where('solicitud_id', $solicitud->id)
            ->whereNotIn('input_id', function ($query) {
                $query->select('id')
                    ->from('inputs')
                    ->where('category_id', '=', 6);
            })
            ->whereNotIn('input_id', [40])
            ->with([
                'input',
                'presentation.catalog',
            ])
            ->get();

        $solicitud_detalles = Solicitud::with([
            'hospital',
            'solicitud_detail',
            'solicitud_patient'
        ])->findOrFail($solicitud->id);

        $qrUrl = URL::signedRoute('qr.nutricionales.solicitudes.show', ['solicitud' => $solicitud->id]);
        $qrRenderer = new ImageRenderer(new RendererStyle(88, 1), new SvgImageBackEnd());
        $qrSvg = (new Writer($qrRenderer))->writeString($qrUrl);
        $qrImage = 'data:image/svg+xml;base64,' . base64_encode($qrSvg);

        $customPaper = [0, 0, 368.50, 255.12];

        $pdf = Pdf::loadView('pdfs.nutricionales.etiqueta', [
            'solicitud_detalles' => $solicitud_detalles,
            'inputs_solicitud' => $inputs_solicitud,
            'qrUrl' => $qrUrl,
            'qrSvg' => $qrSvg,
            'qrImage' => $qrImage,
            'copies' => $copies,
        ])->setPaper($customPaper, 'landscape');

        return $pdf->stream();
    }


    public function exportarExcel()
    {
        return Excel::download(new SolicitudesExport, 'solicitudes.xlsx');
    }
}
