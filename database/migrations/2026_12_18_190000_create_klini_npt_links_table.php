<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('klini_npt_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('hospital_id')->constrained()->restrictOnDelete();
            $table->foreignId('integration_user_id')->constrained('users')->restrictOnDelete();
            $table->string('klini_unit_reference', 80);
            $table->string('klini_unit_name', 255);
            $table->string('clues', 40);
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('expires_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['hospital_id', 'integration_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('klini_npt_links');
    }
};
