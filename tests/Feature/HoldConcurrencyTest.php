<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class HoldConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_parallel_hold_attempts_do_not_oversell(): void
    {
        if (env('DB_CONNECTION') !== 'mysql') {
            $this->markTestSkipped('This test requires MySQL/InnoDB to validate concurrency.');
        }

        $product = Product::create([
            'name' => 'P',
            'price_cents' => 1000,
            'total_stock' => 20,
            'available_stock' => 20,
        ]);

        // Ensure migrations/seed are applied for external processes too
        // (same database connection)
        // phpunit already migrated, but other processes just use the same DB.

        $processes = [];
        $attempts = 40; // 2x stock
        for ($i = 0; $i < $attempts; $i++) {
            $key = (string) Str::uuid();
            $cmd = [PHP_BINARY, 'artisan', 'holds:create', (string)$product->id, '1', $key];
            $proc = new Process($cmd, base_path());
            $proc->setTimeout(10);
            // forward testing env
            $proc->setEnv([
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => env('DB_CONNECTION'),
                'DB_DATABASE' => env('DB_DATABASE'),
                'DB_HOST' => env('DB_HOST'),
                'DB_USERNAME' => env('DB_USERNAME'),
                'DB_PASSWORD' => env('DB_PASSWORD'),
            ]);
            $proc->start();
            $processes[] = $proc;
        }

        $ok = 0; $fail = 0;
        foreach ($processes as $p) {
            $p->wait();
            $out = $p->getOutput().$p->getErrorOutput();
            if (str_contains($out, 'OK')) $ok++; else $fail++;
        }

        $product->refresh();
        $this->assertSame(20 - $ok, (int) $product->available_stock, 'available stock should reduce by successes');
        $this->assertLessThanOrEqual(20, $ok, 'successes not exceed total stock');
    }
}
