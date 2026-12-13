<?php

namespace App\Support;

use App\Models\PersonnelProfile;

class PersonnelPositions
{
    public static function catalog(): array
    {
        $catalog = [
            'Operacion tecnica' => ['Responsable sanitario', 'Auxiliar de responsable sanitario', 'Coordinador de produccion',
                'Preparador de mezclas', 'Verificador', 'Auxiliar tecnico'],
            'Calidad' => ['Garantia de calidad', 'Control microbiologico', 'Control documental'],
            'Logistica y administracion' => ['Responsable de almacen', 'Auxiliar de almacen', PersonnelProfile::POSITION_COURIER, 'Capturista administrativo'],
            'Ventas' => [PersonnelProfile::POSITION_SELLER, PersonnelProfile::POSITION_SALES_SUPPORT, PersonnelProfile::POSITION_MOBILE],
        ];
        if (\Illuminate\Support\Facades\Schema::hasTable('roles')) {
            $reserved = array_merge(\App\Services\MenuAccess::EXTERNAL_ROLES, ['Super Admin', 'Admin', AdminMenuAccess::GENERAL_ROLE]);
            $extra = \Spatie\Permission\Models\Role::where('guard_name', 'web')->whereNotIn('name', array_merge($reserved, collect($catalog)->flatten()->all()))->orderBy('name')->pluck('name')->all();
            if ($extra) $catalog['Otros puestos'] = $extra;
        }
        return $catalog;
    }
}
