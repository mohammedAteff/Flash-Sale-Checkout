<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class HoldExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_hold_expiry_restores_availability(): void
    {
        config(['hold.ttl_seconds' => 1]);

        $product = Product::create([
            'name' => 'P',
            'price_cents' => 1000,
            'total_stock' => 2,
            'available_stock' => 2,
        ]);

        $inv = app(InventoryService::class);
        $hold = $inv->createHold($product->id, 2, (string) Str::uuid());

        $product->refresh();
        $this->assertSame(0, (int) $product->available_stock);

        sleep(2);
        Artisan::call('holds:expire');

        $product->refresh();
        $this->assertSame(2, (int) $product->available_stock);
    }
}
