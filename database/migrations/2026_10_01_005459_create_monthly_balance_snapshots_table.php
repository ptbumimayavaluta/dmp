<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_balance_snapshots', function (Blueprint $table) {
            $table->id();
            
            // Periode Penutupan
            $table->integer('year');
            $table->integer('month');
            
            // Cabang (Bisa null jika agregasi global, atau foreignId ke branches)
            $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('cascade');
            
            // 1. Saldo Kas Fisik Akhir Bulan
            $table->decimal('ending_cash', 20, 2)->default(0);
            
            // 2. Rincian Saldo Bank Akhir Bulan (Disimpan dalam JSON: bank_id, name, end)
            $table->json('bank_balances')->nullable();
            
            // 3. Rincian Stok & Kurs Valas Akhir Bulan (JSON: currency_code => qty, rate, valuation)
            $table->json('forex_stocks')->nullable();
            
            // 4. Ringkasan Total Valuasi Valas Akhir Bulan
            $table->decimal('total_forex_valuation', 20, 2)->default(0);
            
            // Informasi Petugas Tutup Buku
            $table->foreignId('closed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('closed_at')->nullable();
            
            $table->timestamps();

            // Mencegah duplikasi: 1 cabang hanya boleh memiliki 1 snapshot per bulan & tahun
            $table->unique(['year', 'month', 'branch_id'], 'unique_monthly_branch_closing');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_balance_snapshots');
    }
};