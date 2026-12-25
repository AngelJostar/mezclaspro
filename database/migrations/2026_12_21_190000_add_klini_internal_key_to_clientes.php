<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('clientes', 'internal_key')) {
            Schema::table('clientes', fn (Blueprint $table) => $table->string('internal_key', 50)->nullable()->unique());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clientes', 'internal_key')) {
            Schema::table('clientes', function (Blueprint $table): void {
                $table->dropUnique(['internal_key']);
                $table->dropColumn('internal_key');
            });
        }
    }
};
