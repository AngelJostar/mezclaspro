<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\Institucion;
use App\Models\Nutricionales\NutriMedicineList;
use App\Models\Oncologicos\MedicineList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PriceListAssignmentController extends Controller
{
    private const COLUMNS = [
        'oncologicos' => 'onco_medicine_list_id',
        'nutricionales' => 'nutri_medicine_list_id',
        'antibioticos' => 'antibiotic_medicine_list_id',
    ];

    public static function canManage(string $category): bool
    {
        $user = auth()->user();
        return isset(self::COLUMNS[$category]) && $user && ! $user->hasAnyRole(['Cliente', 'Institucion'])
            && ($user->hasRole('Super Admin')
                || $user->checkPermissionTo($category === 'nutricionales' ? 'medicamentos_nutricionales' : 'medicamentos_oncologicos'));
    }

    private function lists(string $category)
    {
        abort_unless(isset(self::COLUMNS[$category]), 404);
        abort_unless(self::canManage($category), 403);
        return $category === 'nutricionales' ? NutriMedicineList::query() : MedicineList::forCategory($category);
    }

    public function edit(string $category, int $list)
    {
        $priceList = $this->lists($category)->findOrFail($list);
        $column = self::COLUMNS[$category];
        $names = $this->lists($category)->pluck('name', 'id');
        $hospitals = Hospital::query()->select(['id', 'name', $column])
            ->with('instituciones:id,nombre')->orderBy('name')->get();
        $groups = Institucion::orderBy('nombre')->get(['id', 'nombre'])->map(fn ($institution) => [
            'id' => $institution->id, 'name' => $institution->nombre,
            'hospital_ids' => $hospitals->filter(fn ($hospital) => $hospital->instituciones->contains('id', $institution->id))->pluck('id')->values(),
        ]);
        $unlinked = $hospitals->filter(fn ($hospital) => $hospital->instituciones->isEmpty())->pluck('id')->values();
        if ($unlinked->isNotEmpty()) $groups->push(['id' => 'unlinked', 'name' => 'Hospitales sin institución', 'hospital_ids' => $unlinked]);

        return response()->json([
            'list' => ['id' => $priceList->id, 'name' => $priceList->name, 'category' => CatalogoListasController::CATEGORIES[$category]['label']],
            'institutions' => $groups,
            'hospitals' => $hospitals->map(fn ($hospital) => [
                'id' => $hospital->id, 'name' => $hospital->name,
                'current_list_id' => $hospital->$column === null ? null : (int) $hospital->$column,
                'current_list_name' => $hospital->$column === null ? null : ($names[$hospital->$column] ?? 'Lista #'.$hospital->$column.' (no disponible)'),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $category, int $list)
    {
        $this->lists($category)->findOrFail($list);
        $data = $request->validate([
            'changes' => ['required', 'array', 'min:1', 'max:10000'],
            'changes.*.hospital_id' => ['required', 'integer', 'distinct', 'min:1'],
            'changes.*.expected_list_id' => ['present', 'nullable', 'integer', 'min:1'],
            'changes.*.assigned' => ['required', 'boolean'],
        ]);
        $column = self::COLUMNS[$category];
        DB::transaction(function () use ($data, $column, $list, $category) {
            $this->lists($category)->lockForUpdate()->findOrFail($list);
            $hospitals = Hospital::whereKey(array_column($data['changes'], 'hospital_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($hospitals->count() === count($data['changes']), 422, 'Uno de los hospitales ya no está disponible. Vuelve a abrir la ventana.');
            foreach ($data['changes'] as $change) {
                $hospital = $hospitals[$change['hospital_id']];
                $current = $hospital->$column === null ? null : (int) $hospital->$column;
                $expected = $change['expected_list_id'] === null ? null : (int) $change['expected_list_id'];
                abort_unless($current === $expected, 409, 'La asignación de '.$hospital->name.' cambió. Vuelve a abrir la ventana para consultar la lista actual.');
                // Unchecking can only remove the list being edited, never another list.
                abort_if(! $change['assigned'] && $current !== $list, 422, 'Solo puedes retirar la lista que estás editando.');
                $hospital->update([$column => $change['assigned'] ? $list : null]);
            }
        });
        return response()->json(['message' => 'Asignaciones guardadas correctamente.']);
    }
}
