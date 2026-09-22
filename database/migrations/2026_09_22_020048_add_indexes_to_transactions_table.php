<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Cek satu per satu sebelum menambahkan indeks
            if (!Schema::hasIndex('transactions', 'transactions_status_index')) {
                $table->index('status');
            }
            if (!Schema::hasIndex('transactions', 'transactions_payment_method_index')) {
                $table->index('payment_method');
            }
            if (!Schema::hasIndex('transactions', 'transactions_type_index')) {
                $table->index('type');
            }
            if (!Schema::hasIndex('transactions', 'transactions_currency_index')) {
                $table->index('currency');
            }
            // Kolom created_at dilewati karena sudah ada di database
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasIndex('transactions', 'transactions_status_index')) {
                $table->dropIndex(['status']);
            }
            if (Schema::hasIndex('transactions', 'transactions_payment_method_index')) {
                $table->dropIndex(['payment_method']);
            }
            if (Schema::hasIndex('transactions', 'transactions_type_index')) {
                $table->dropIndex(['type']);
            }
            if (Schema::hasIndex('transactions', 'transactions_currency_index')) {
                $table->dropIndex(['currency']);
            }
        });
    }
};