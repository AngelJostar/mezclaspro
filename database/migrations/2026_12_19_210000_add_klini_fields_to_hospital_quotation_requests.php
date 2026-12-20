<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('hospital_quotation_requests', function (Blueprint $table) {
            $table->uuid('klini_npt_link_id')->nullable();
            $table->string('klini_quote_folio', 80)->nullable();
            $table->unsignedBigInteger('klini_total_cents')->nullable();
            $table->foreignId('klini_priced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('klini_priced_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hospital_quotation_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('klini_priced_by');
            $table->dropColumn(['klini_npt_link_id', 'klini_quote_folio', 'klini_total_cents', 'klini_priced_at']);
        });
    }
};
