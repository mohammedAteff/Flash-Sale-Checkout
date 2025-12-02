<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_idempotency_and_order_payment(): void
    {
        $product = Product::create([
            'name' => 'P',
            'price_cents' => 1000,
            'total_stock' => 5,
            'available_stock' => 5,
        ]);

        // Create hold
        $holdKey = (string) Str::uuid();
        $holdRes = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 2,
        ], ['X-Idempotency-Key' => $holdKey]);
        $holdRes->assertCreated();
        $holdUuid = $holdRes->json('uuid');

        // Create order from hold
        $orderUuid = (string) Str::uuid();
        $orderKey = (string) Str::uuid();
        $orderRes = $this->postJson('/api/orders', [
            'hold_uuid' => $holdUuid,
            'order_uuid' => $orderUuid,
        ], ['X-Idempotency-Key' => $orderKey]);
        $orderRes->assertCreated();

        // Send webhook twice with same event key
        $eventKey = (string) Str::uuid();
        $w1 = $this->postJson('/api/payments/webhook', [
            'order_uuid' => $orderUuid,
            'status' => 'succeeded',
            'payload' => ['t' => 1],
        ], ['X-Idempotency-Key' => $eventKey]);
        $w1->assertAccepted();

        $w2 = $this->postJson('/api/payments/webhook', [
            'order_uuid' => $orderUuid,
            'status' => 'succeeded',
            'payload' => ['t' => 2],
        ], ['X-Idempotency-Key' => $eventKey]);
        $w2->assertAccepted();

        $this->assertSame(1, PaymentEvent::where('event_key', $eventKey)->count());

        $order = Order::where('uuid', $orderUuid)->first();
        $this->assertNotNull($order);
        $this->assertSame('paid', $order->status);
    }
}
