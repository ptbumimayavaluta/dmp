<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index('created_at');      // Biar filter tanggal cepat
            $table->index('status');          // Biar filter status cepat
            $table->index('payment_method');  // Biar filter CASH/TRANSFER cepat
            $table->index('type');            // Biar filter buy/sell cepat
            $table->index('currency');        // Biar filter kode valas cepat
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['status']);
            $table->dropIndex(['payment_method']);
            $table->dropIndex(['type']);
            $table->dropIndex(['currency']);
        });
    }
};