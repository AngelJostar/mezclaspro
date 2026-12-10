<?php

namespace Tests\Fixtures;

use App\Models\Institucion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PriceListAssignments
{
    public static function seed(): array
    {
        $manager = HospitalCredentialList::seed()->refresh();
        Schema::table('hospitals', function (Blueprint $table) {
            $table->unsignedBigInteger('onco_medicine_list_id')->nullable();
            $table->unsignedBigInteger('nutri_medicine_list_id')->nullable();
            $table->unsignedBigInteger('antibiotic_medicine_list_id')->nullable();
        });
        foreach (['medicine_lists', 'nutri_medicine_lists'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id(); $table->string('name'); $table->string('catalog_category')->nullable();
                foreach (['laboratory_id', 'warehouse_id', 'backup_warehouse_id', 'primary_warehouse_id'] as $column) $table->unsignedBigInteger($column)->nullable();
                $table->boolean('is_backup')->default(false); $table->timestamps();
            });
        }
        foreach ([1 => 'oncologicos', 2 => 'oncologicos', 3 => 'antibioticos', 4 => 'antibioticos'] as $id => $category) {
            DB::table('medicine_lists')->insert(['id' => $id, 'name' => ($category === 'oncologicos' ? 'Oncológicos' : 'Antibióticos').' '.$id, 'catalog_category' => $category]);
        }
        foreach ([1, 2] as $id) DB::table('nutri_medicine_lists')->insert(['id' => $id, 'name' => 'Nutricionales '.$id]);
        $a = Institucion::create(['nombre' => 'Institución Norte']);
        $b = Institucion::create(['nombre' => 'Institución Sur']);
        $empty = Institucion::create(['nombre' => 'Institución sin hospitales']);
        $assigned = HospitalCredentialList::hospital('Hospital Central');
        $other = HospitalCredentialList::hospital('Hospital con otra lista');
        $unassigned = HospitalCredentialList::hospital('Hospital sin lista');
        $unlinked = HospitalCredentialList::hospital('Hospital independiente');
        $assigned->update(['onco_medicine_list_id' => 1, 'nutri_medicine_list_id' => 1, 'antibiotic_medicine_list_id' => 3]);
        $other->update(['onco_medicine_list_id' => 2, 'nutri_medicine_list_id' => 2, 'antibiotic_medicine_list_id' => 4, 'is_active' => false]);
        $a->hospitals()->attach([$assigned->id, $other->id, $unassigned->id]);
        $b->hospitals()->attach($unassigned->id);
        return compact('manager', 'a', 'b', 'empty', 'assigned', 'other', 'unassigned', 'unlinked');
    }
}
