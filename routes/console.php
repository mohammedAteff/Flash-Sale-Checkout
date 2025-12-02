<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Services\InventoryService;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('holds:expire', function (InventoryService $inventory) {
    $total = 0;
    do {
        $n = $inventory->expireDueHoldsBatch();
        $total += $n;
    } while ($n > 0);
    $this->info("Expired holds: {$total}");
})->purpose('Expire due holds and release stock');

Artisan::command('holds:create {product_id} {qty} {key}', function (InventoryService $inventory) {
    $productId = (int) $this->argument('product_id');
    $qty = (int) $this->argument('qty');
    $key = (string) $this->argument('key');
    try {
        $hold = $inventory->createHold($productId, $qty, $key);
        $this->info('OK '.$hold->uuid);
        return 0;
    } catch (\Throwable $e) {
        $this->error('FAIL '.$e->getMessage());
        return 1;
    }
})->purpose('Create a hold (test helper)');
