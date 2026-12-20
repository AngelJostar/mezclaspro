<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('klini_npt_links', function (Blueprint $table): void {
            $table->string('klini_actor_reference', 80)->nullable();
        });
        Schema::create('klini_hospital_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('hospital_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('integration_user_id')->constrained('users')->restrictOnDelete();
            $table->string('klini_unit_reference', 80);
            $table->string('klini_unit_name', 255);
            $table->string('klini_actor_reference', 80);
            $table->unique(['integration_user_id', 'klini_unit_reference'], 'klini_hospital_links_origin_unique');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klini_hospital_links');
        Schema::table('klini_npt_links', fn (Blueprint $table) => $table->dropColumn('klini_actor_reference'));
    }
};
