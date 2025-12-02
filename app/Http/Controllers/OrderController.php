<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'hold_uuid' => ['required', 'uuid'],
            'order_uuid' => ['nullable', 'uuid'],
        ]);

        $orderKey = $request->header('X-Idempotency-Key')
            ?? $request->input('order_key');
        if (!$orderKey) {
            return response()->json(['message' => 'Missing X-Idempotency-Key'], 422);
        }

        $orderUuid = $data['order_uuid'] ?? (string) Str::uuid();

        try {
            $order = $this->orders->createFromHold($data['hold_uuid'], $orderUuid, $orderKey);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'uuid' => $order->uuid,
            'status' => $order->status,
            'amount_cents' => $order->amount_cents,
        ], 201);
    }
}
