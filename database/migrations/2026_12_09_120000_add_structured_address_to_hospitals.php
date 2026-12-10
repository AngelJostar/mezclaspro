<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hospitals', function (Blueprint $table) {
            $table->string('street')->nullable();
            $table->string('exterior_number', 50)->nullable();
            $table->string('interior_number', 50)->nullable();
        });

        // A complete address can exceed the original varchar(255). SQLite text is unbounded.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE hospitals MODIFY adress TEXT NOT NULL');
            DB::statement('ALTER TABLE hospitals MODIFY street_number TEXT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('hospitals', fn (Blueprint $table) => $table->dropColumn([
            'street', 'exterior_number', 'interior_number',
        ]));
        // Keep the expanded legacy address column so a rollback cannot truncate saved addresses.
    }
};
