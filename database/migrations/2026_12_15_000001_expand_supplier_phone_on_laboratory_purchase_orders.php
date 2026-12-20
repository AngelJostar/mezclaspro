<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->resizePhone(50);
    }

    public function down(): void
    {
        $this->resizePhone(40);
    }

    private function resizePhone(int $length): void
    {
        // SQLite does not enforce the declared VARCHAR length.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('laboratory_purchase_orders', function (Blueprint $table) use ($length) {
            $table->string('supplier_phone', $length)->nullable()->change();
        });
    }
};
