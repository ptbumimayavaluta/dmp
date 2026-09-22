<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Indeks ini mengamankan pencarian transaksi valid ('done') per cabang dan tanggal
            $table->index(['status', 'branch_id', 'created_at'], 'idx_trx_status_branch_date');
            
            // Indeks ini khusus mempercepat agregasi perputaran uang tunai/transfer
            $table->index(['status', 'branch_id', 'created_at', 'payment_method'], 'idx_trx_payment_flow');
            
            // Indeks ini khusus mempercepat perhitungan stok valas
            $table->index(['status', 'branch_id', 'currency', 'created_at'], 'idx_trx_forex_stock');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('idx_trx_status_branch_date');
            $table->dropIndex('idx_trx_payment_flow');
            $table->dropIndex('idx_trx_forex_stock');
        });
    }
};