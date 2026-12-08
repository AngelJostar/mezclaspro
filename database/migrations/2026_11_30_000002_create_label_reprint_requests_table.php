<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_reprint_requests', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 40);
            $table->unsignedBigInteger('document_id');
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('authorized_by')->nullable()->constrained('users');
            $table->timestamp('authorized_at')->nullable();
            $table->foreignId('label_print_id')->nullable()->unique()->constrained('label_prints');
            $table->timestamps();

            $table->index(['document_type', 'document_id', 'requested_by'], 'label_reprints_document_requester_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_reprint_requests');
    }
};
