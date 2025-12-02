<?php

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(private PaymentService $payments)
    {
    }

    public function handle(Request $request)
    {
        $data = $request->validate([
            'order_uuid' => ['required', 'uuid'],
            'status' => ['required', 'in:succeeded,failed'],
            'payload' => ['nullable', 'array'],
        ]);

        $eventKey = $request->header('X-Idempotency-Key')
            ?? $request->input('event_key');
        if (!$eventKey) {
            return response()->json(['message' => 'Missing X-Idempotency-Key'], 422);
        }

        $event = $this->payments->handleWebhook($eventKey, $data['order_uuid'], $data['status'], $data['payload'] ?? []);

        return response()->json([
            'event_id' => $event->id,
            'event_key' => $event->event_key,
            'applied_at' => $event->applied_at?->toIso8601String(),
        ], 202);
    }
}
