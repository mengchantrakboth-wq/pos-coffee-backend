<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{

    public function getRouteKeyName(): string
    {
        return 'variant_id';
    }
    //
    protected $primaryKey = 'variant_id';

    protected $fillable = [
        'product_id',
        'size_name',
        'price_modifier',
    ];

    protected $casts = [
        'price_modifier' => 'decimal:2',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }
}
