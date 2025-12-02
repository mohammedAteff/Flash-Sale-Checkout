<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::query()->delete();
        Product::create([
            'name' => 'Flash-Sale Product',
            'price_cents' => 1999,
            'total_stock' => 50,
            'available_stock' => 50,
        ]);
    }
}
