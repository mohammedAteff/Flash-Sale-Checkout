<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'price_cents', 'total_stock', 'available_stock',
    ];

    protected $casts = [
        'price_cents' => 'int',
        'total_stock' => 'int',
        'available_stock' => 'int',
    ];

    public function holds()
    {
        return $this->hasMany(Hold::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}
