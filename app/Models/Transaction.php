<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $table = 'transactions';

    // Kita ubah dari $guarded ke $fillable agar lebih eksplisit dan aman.
    // Pastikan semua kolom baru ada di sini.
    protected $fillable = [
        'transaction_code',
        'branch_id',
        'user_id',
        'shift_id',
        'no_nota',
        
        // --- DATA NASABAH UTAMA (UPDATE) ---
        'customer_type',        // <--- PENTING: Agar status KORPORASI tersimpan
        'customer_name',
        'customer_identity_no',
        'customer_id_type',
        'customer_gender',      
        'customer_dob',         
        'customer_address',
        'customer_job',
        'customer_country',
        
        // --- DATA PENGURUS/PIC (UPDATE - KHUSUS KORPORASI) ---
        'representative_name',    
        'representative_id_type', 
        'representative_id_no',   

        // --- DATA APU PPT ---
        'source_of_funds',
        'transaction_purpose',

        // --- DATA TRANSAKSI ---
        'type',
        'currency',
        'amount_foreign',
        'rate',
        'total_idr',
        'payment_method',
        'bank_account_id',
    ];

    // Relasi ke User (Kasir)
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Relasi ke Cabang
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    // Relasi ke Shift
    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }
    
    // Relasi ke Akun Bank (Jika Transfer)
    public function bankAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'bank_account_id');
    }
}