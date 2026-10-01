<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MonthlyBalanceSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'year',
        'month',
        'branch_id',
        'ending_cash',
        'bank_balances',
        'forex_stocks',
        'total_forex_valuation',
        'closed_by',
        'closed_at',
    ];

    protected $casts = [
        'year'                  => 'integer',
        'month'                 => 'integer',
        'ending_cash'           => 'decimal:2',
        'total_forex_valuation' => 'decimal:2',
        'bank_balances'         => 'array',
        'forex_stocks'          => 'array',
        'closed_at'             => 'datetime',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function closedByUser()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}