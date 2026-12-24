<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{

    public function getRouteKeyName(): string
    {
        return 'payment_id';
    }
    protected $primaryKey = 'payment_id';

    protected $fillable = [
        'order_id',
        'method',
        'amount',
        'bakong_transaction_id',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(
            Order::class,
            'order_id',
            'order_id'
        );
    }
}
