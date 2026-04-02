<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('equity_mutations', function (Blueprint $table) {
            // Menambahkan kolom account_id (Boleh kosong untuk data lama agar tidak error)
            $table->unsignedBigInteger('account_id')->nullable()->after('type');
        });
    }

    public function down()
    {
        Schema::table('equity_mutations', function (Blueprint $table) {
            $table->dropColumn('account_id');
        });
    }
};