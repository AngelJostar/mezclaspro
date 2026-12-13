<?php

namespace Tests\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HospitalManagement
{
    public static function seed(): array
    {
        $fixture = HospitalGeneralForm::seed();
        foreach (['medicine_lists', 'nutri_medicine_lists'] as $table) {
            Schema::create($table, function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->boolean('is_active')->default(true);
                $table->string('catalog_category')->nullable();
            });
        }
        DB::table('medicine_lists')->insert(['id' => 14, 'name' => 'Lista oncológica', 'catalog_category' => 'oncologicos']);
        DB::table('nutri_medicine_lists')->insert(['id' => 25, 'name' => 'Lista nutricional']);
        return $fixture;
    }
}
