<?php

namespace App\Http\Controllers;

use App\Services\InventoryService;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HoldController extends Controller
{
    public function __construct(private InventoryService $inventory)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $idempotencyKey = $request->header('X-Idempotency-Key')
            ?? $request->input('idempotency_key');
        if (!$idempotencyKey) {
            return response()->json(['message' => 'Missing X-Idempotency-Key'], 422);
        }

        try {
            $hold = $this->inventory->createHold((int)$data['product_id'], (int)$data['quantity'], (string)$idempotencyKey);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => 'Insufficient stock'], 409);
        }

        return response()->json([
            'uuid' => $hold->uuid,
            'product_id' => $hold->product_id,
            'quantity' => $hold->quantity,
            'status' => $hold->status,
            'expires_at' => $hold->expires_at?->toIso8601String(),
        ], 201);
    }
}
