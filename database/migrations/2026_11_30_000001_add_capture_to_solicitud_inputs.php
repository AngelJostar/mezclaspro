<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitud_inputs', function (Blueprint $table) {
            $table->double('captured_quantity')->nullable();
            $table->string('captured_unit', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('solicitud_inputs', function (Blueprint $table) {
            $table->dropColumn(['captured_quantity', 'captured_unit']);
        });
    }
};
