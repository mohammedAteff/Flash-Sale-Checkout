<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid', 'product_id', 'hold_id', 'quantity', 'amount_cents', 'status', 'order_key',
    ];

    protected $casts = [
        'quantity' => 'int',
        'amount_cents' => 'int',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function hold()
    {
        return $this->belongsTo(Hold::class);
    }

    public function paymentEvents()
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
