<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookEarlyArrivalTest extends TestCase
{
    use RefreshDatabase;

    public function test_success_webhook_before_order_marks_paid_after_order_created(): void
    {
        $product = Product::create([
            'name' => 'P',
            'price_cents' => 1000,
            'total_stock' => 3,
            'available_stock' => 3,
        ]);

        $orderUuid = (string) Str::uuid();
        $eventKey = (string) Str::uuid();

        // Webhook arrives first
        $w = $this->postJson('/api/payments/webhook', [
            'order_uuid' => $orderUuid,
            'status' => 'succeeded',
            'payload' => ['pre' => true],
        ], ['X-Idempotency-Key' => $eventKey]);
        $w->assertAccepted();

        // Create hold
        $holdKey = (string) Str::uuid();
        $holdRes = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 1,
        ], ['X-Idempotency-Key' => $holdKey]);
        $holdRes->assertCreated();
        $holdUuid = $holdRes->json('uuid');

        // Create order using the same orderUuid
        $orderKey = (string) Str::uuid();
        $orderRes = $this->postJson('/api/orders', [
            'hold_uuid' => $holdUuid,
            'order_uuid' => $orderUuid,
        ], ['X-Idempotency-Key' => $orderKey]);
        $orderRes->assertCreated();

        $order = Order::where('uuid', $orderUuid)->first();
        $this->assertNotNull($order);
        $this->assertSame('paid', $order->status);
    }

    public function test_failed_webhook_before_order_cancels_and_releases_after_order_created(): void
    {
        $product = Product::create([
            'name' => 'P',
            'price_cents' => 1000,
            'total_stock' => 3,
            'available_stock' => 3,
        ]);

        $orderUuid = (string) Str::uuid();
        $eventKey = (string) Str::uuid();

        // Webhook arrives first (failed)
        $w = $this->postJson('/api/payments/webhook', [
            'order_uuid' => $orderUuid,
            'status' => 'failed',
            'payload' => ['pre' => true],
        ], ['X-Idempotency-Key' => $eventKey]);
        $w->assertAccepted();

        // Create hold
        $holdKey = (string) Str::uuid();
        $holdRes = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 2,
        ], ['X-Idempotency-Key' => $holdKey]);
        $holdRes->assertCreated();
        $holdUuid = $holdRes->json('uuid');

        // Create order using the same orderUuid
        $orderKey = (string) Str::uuid();
        $orderRes = $this->postJson('/api/orders', [
            'hold_uuid' => $holdUuid,
            'order_uuid' => $orderUuid,
        ], ['X-Idempotency-Key' => $orderKey]);
        $orderRes->assertCreated();

        $order = Order::where('uuid', $orderUuid)->first();
        $this->assertNotNull($order);
        $this->assertSame('cancelled', $order->status);

        // Stock released
        $product->refresh();
        $this->assertSame(3, (int) $product->available_stock);
    }
}
