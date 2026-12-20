<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedBigInteger('farmasoma_provider_id')->nullable()->unique();
            $table->uuid('farmasoma_link_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['farmasoma_provider_id']);
            $table->dropColumn(['farmasoma_provider_id', 'farmasoma_link_id']);
        });
    }
};
