<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(private InventoryService $inventory)
    {
    }

    /**
     * Record a webhook event and apply to the order if present. Idempotent by event_key.
     */
    public function handleWebhook(string $eventKey, string $orderUuid, string $status, array $payload = []): PaymentEvent
    {
        $existing = PaymentEvent::where('event_key', $eventKey)->first();
        if ($existing) {
            Log::info('webhook.dedupe', ['event_key' => $eventKey]);
            return $existing;
        }

        $event = PaymentEvent::create([
            'event_key' => $eventKey,
            'order_uuid' => $orderUuid,
            'status' => $status,
            'payload' => $payload,
        ]);

        $order = Order::where('uuid', $orderUuid)->first();
        if ($order) {
            $this->applyEventToOrder($event, $order);
        }

        return $event;
    }

    /**
     * On order creation, apply any pending events for the order uuid.
     */
    public function applyPendingForOrderUuid(string $orderUuid, Order $order): void
    {
        $events = PaymentEvent::where('order_uuid', $orderUuid)
            ->whereNull('applied_at')->get();
        foreach ($events as $event) {
            $this->applyEventToOrder($event, $order);
        }
    }

    private function applyEventToOrder(PaymentEvent $event, Order $order): void
    {
        if ($event->applied_at) {
            return; // already applied
        }

        DB::transaction(function () use ($event, $order) {
            $order->refresh();

            if ($event->status === 'succeeded') {
                if ($order->status === 'pending_payment') {
                    $order->status = 'paid';
                    $order->save();
                    Log::info('payment.succeeded', ['order_id' => $order->id, 'event_key' => $event->event_key]);
                }
            } elseif ($event->status === 'failed') {
                if ($order->status === 'pending_payment') {
                    $order->status = 'cancelled';
                    $order->save();
                    // Release stock if any
                    if ($order->hold) {
                        $this->inventory->cancelAndRelease($order->hold, 'payment_failed');
                    }
                    Log::info('payment.failed', ['order_id' => $order->id, 'event_key' => $event->event_key]);
                }
            }

            $event->order_id = $order->id;
            $event->applied_at = now();
            $event->save();
        }, 3);
    }
}
