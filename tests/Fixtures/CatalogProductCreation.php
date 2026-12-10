<?php

namespace Tests\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CatalogProductCreation
{
    public static function seed(): void
    {
        CatalogAvailabilityData::seed();
        foreach ([
            'medicines_catalog' => ['conc_min', 'conc_max', 'requires_infusor', 'state'],
            'nutrition_medicines_catalog' => ['category_id', 'conc_min', 'conc_max', 'osmolaridad', 'calorias', 'densidad', 'diluent_ids', 'administration_route_ids'],
        ] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) $table->string($column)->nullable();
                $table->timestamps();
            });
        }
        Schema::table('inputs', function (Blueprint $table) {
            foreach (['description', 'unidad', 'is_active', 'tipo_input', 'orden_enum', 'category_id', 'mult', 'div'] as $column) {
                $table->string($column)->nullable();
            }
        });
        foreach ([
            'categories' => ['name'],
            'administration_routes' => ['name'],
            'diluent_medicine_catalog' => ['medicine_catalog_id', 'diluent_id'],
            'administration_route_medicine_catalog' => ['medicine_catalog_id', 'administration_route_id'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                foreach ($columns as $column) $table->string($column)->nullable();
                $table->timestamps();
            });
        }
        (require database_path('migrations/2026_12_10_120000_add_barcode_to_catalog_presentations.php'))->up();
        DB::table('administration_routes')->insert(['id' => 1, 'name' => 'INTRAVENOSA']);
        auth()->setUser(CatalogAvailabilityData::user());
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
    }
}
