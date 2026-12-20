<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('klini_hospital_link_revocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->json('link_snapshot');
            $table->string('klini_actor_reference', 80);
            $table->timestamp('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klini_hospital_link_revocations');
    }
};
