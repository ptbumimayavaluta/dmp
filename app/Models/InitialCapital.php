<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InitialCapital extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'branch_id',
        'amount',
        'forex_stocks', // Pastikan kolom ini terdaftar agar bisa disimpan
        'description',
        'user_id'
    ];

    /**
     * BAGIAN INI SANGAT PENTING!
     * Tanpa ini, stok valas dianggap teks biasa (String) dan tidak bisa dibaca sistem.
     * Dengan 'array', Laravel otomatis mengubah JSON database menjadi Array PHP.
     */
    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
        'forex_stocks' => 'array', // <--- WAJIB ADA
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}