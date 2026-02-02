<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            
            // --- 1. RELASI & IDENTITAS ---
            $table->string('transaction_code')->unique(); 
            $table->foreignId('branch_id')->constrained()->onDelete('cascade'); 
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); 
            $table->foreignId('shift_id')->constrained('shifts')->onDelete('cascade'); 
            
            // --- 2. DATA KEUANGAN ---
            $table->enum('type', ['buy', 'sell']); 
            $table->string('currency', 3);         
            $table->decimal('amount_foreign', 15, 2); 
            $table->decimal('rate', 15, 2);           
            $table->decimal('total_idr', 15, 2);      
            
            // --- 3. DATA NASABAH (CDD - Customer Due Diligence) ---
            $table->string('no_nota')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_type')->nullable(); // Perorangan / Korporasi
            $table->string('customer_gender', 20)->nullable();
            $table->date('customer_dob')->nullable(); // Tanggal Lahir
            $table->string('customer_identity_no')->nullable();
            $table->string('customer_id_type')->nullable(); // KTP / PASPOR  
            $table->string('customer_country')->nullable();  
            $table->string('customer_job')->nullable();      
            $table->string('customer_address')->nullable();  

            // --- 4. DATA PERWAKILAN (Jika transaksi diwakilkan) ---
            $table->string('representative_name')->nullable();
            $table->string('representative_id_type', 50)->nullable();
            $table->string('representative_id_no', 50)->nullable();

            // --- 5. DATA APU-PPT ---
            $table->string('source_of_funds')->nullable(); 
            $table->string('transaction_purpose')->nullable(); 

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};