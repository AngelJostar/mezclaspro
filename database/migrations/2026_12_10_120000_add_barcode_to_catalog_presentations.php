<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['medicine_presentations', 'nutrition_medicine_presentations', 'diluent_presentations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('barcode', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['medicine_presentations', 'nutrition_medicine_presentations', 'diluent_presentations'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('barcode'));
        }
    }
};
