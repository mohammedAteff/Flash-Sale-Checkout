<?php

namespace App\Services;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class OrderService
{
    public function __construct(
        private InventoryService $inventory,
        private PaymentService $payments,
    ) {}

    public function createFromHold(string $holdUuid, string $orderUuid, string $orderKey): Order
    {
        // Idempotency on order_key
        $existing = Order::where('order_key', $orderKey)->first();
        if ($existing) {
            return $existing;
        }

        $order = DB::transaction(function () use ($holdUuid, $orderUuid, $orderKey) {
            $hold = Hold::where('uuid', $holdUuid)->lockForUpdate()->first();
            if (!$hold) {
                throw new \RuntimeException('Hold not found');
            }
            if ($hold->status !== InventoryService::HOLD_STATUS_ACTIVE) {
                $existing = Order::where('hold_id', $hold->id)->first();
                if ($existing) {
                    return $existing;
                }
                throw new \RuntimeException('Hold not active');
            }
            if ($hold->expires_at->isPast()) {
                throw new \RuntimeException('Hold expired');
            }

            $product = Product::lockForUpdate()->find($hold->product_id);
            if (!$product) {
                throw new \RuntimeException('Product missing');
            }

            if (!$this->inventory->markHoldUsed($hold)) {
                $existing = Order::where('hold_id', $hold->id)->first();
                if ($existing) {
                    return $existing;
                }
                throw new \RuntimeException('Could not use hold');
            }

            $amount = $hold->quantity * $product->price_cents;

            $order = Order::create([
                'uuid' => $orderUuid,
                'product_id' => $product->id,
                'hold_id' => $hold->id,
                'quantity' => $hold->quantity,
                'amount_cents' => $amount,
                'status' => 'pending_payment',
                'order_key' => $orderKey,
            ]);

            $hold->order_id = $order->id;
            $hold->save();

            Log::info('order.create', ['order_id' => $order->id, 'uuid' => $orderUuid, 'hold_id' => $hold->id]);

            return $order;
        }, 3);

        // Apply any pending webhook events for this order UUID (out-of-order resolution)
        $this->payments->applyPendingForOrderUuid($order->uuid, $order);

        return $order;
    }
}
