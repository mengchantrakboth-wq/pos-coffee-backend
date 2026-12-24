<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Categories extends Model
{

    public function getRouteKeyName(): string
    {
        return 'category_id';
    }
    //
    protected $primaryKey = 'category_id';

    protected $fillable = [
        'name',
    ];

    public function products(){
        return $this->hasMany(Product::class, 'category_id', 'category_id');
    }
}
