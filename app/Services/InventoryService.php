<?php

namespace App\Services;

use App\Models\Hold;
use App\Models\Product;
use App\Repositories\ProductRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class InventoryService
{
    public const HOLD_STATUS_ACTIVE = 'active';
    public const HOLD_STATUS_USED = 'used';
    public const HOLD_STATUS_EXPIRED = 'expired';
    public const HOLD_STATUS_CANCELLED = 'cancelled';

    public function __construct(private ProductRepository $repo)
    {
    }

    /**
     * Create a hold that immediately reduces available stock atomically.
     * Idempotent on $idempotencyKey.
     */
    public function createHold(int $productId, int $quantity, string $idempotencyKey): Hold
    {
        $existing = Hold::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $ttl = (int) config('hold.ttl_seconds', 120);

        return $this->withDeadlockRetry(function () use ($productId, $quantity, $idempotencyKey, $ttl) {
            return DB::transaction(function () use ($productId, $quantity, $idempotencyKey, $ttl) {
                $updated = DB::update(
                    'UPDATE products SET available_stock = available_stock - ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND available_stock >= ?'
                    , [$quantity, $productId, $quantity]
                );
                if ($updated !== 1) {
                    Log::info('hold.create.insufficient', ['product_id' => $productId, 'qty' => $quantity]);
                    throw new \RuntimeException('Insufficient stock');
                }

                $hold = Hold::create([
                    'uuid' => (string) Str::uuid(),
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'status' => self::HOLD_STATUS_ACTIVE,
                    'expires_at' => now()->addSeconds($ttl),
                    'idempotency_key' => $idempotencyKey,
                ]);

                $this->repo->invalidate($productId);
                Log::info('hold.create.success', ['hold_id' => $hold->id, 'product_id' => $productId, 'qty' => $quantity]);
                return $hold;
            }, 3);
        });
    }

    /** Cancel a hold (active or used) and release stock exactly once. */
    public function cancelAndRelease(Hold $hold, string $reason = 'cancelled'): bool
    {
        return $this->withDeadlockRetry(function () use ($hold, $reason) {
            return DB::transaction(function () use ($hold, $reason) {
                // Try to mark active -> cancelled
                $affected = DB::update('UPDATE holds SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
                    , [self::HOLD_STATUS_CANCELLED, $hold->id, self::HOLD_STATUS_ACTIVE]);

                // Or if already used, allow cancellation too (for payment failure) but release stock once
                if ($affected === 0) {
                    $affected = DB::update('UPDATE holds SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
                        , [self::HOLD_STATUS_CANCELLED, $hold->id, self::HOLD_STATUS_USED]);
                }

                if ($affected === 1) {
                    DB::update('UPDATE products SET available_stock = available_stock + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
                        , [$hold->quantity, $hold->product_id]);
                    $this->repo->invalidate($hold->product_id);
                    Log::info('hold.cancel.released', ['hold_id' => $hold->id, 'product_id' => $hold->product_id, 'qty' => $hold->quantity, 'reason' => $reason]);
                    return true;
                }

                Log::info('hold.cancel.noop', ['hold_id' => $hold->id, 'status' => $hold->status]);
                return false;
            }, 3);
        });
    }

    /** Expire due holds in small batches, idempotent and safe for double-run. Returns number expired. */
    public function expireDueHoldsBatch(): int
    {
        $batch = (int) config('hold.expiry_batch', 100);
        $now = now();

        $ids = Hold::query()
            ->where('status', self::HOLD_STATUS_ACTIVE)
            ->where('expires_at', '<=', $now)
            ->orderBy('id')
            ->limit($batch)
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            $expired += $this->expireHoldId((int) $id) ? 1 : 0;
        }

        if ($expired > 0) {
            Log::info('holds.expired.batch', ['count' => $expired]);
        }
        return $expired;
    }

    /** Attempt to expire a single hold id exactly once. */
    public function expireHoldId(int $id): bool
    {
        return $this->withDeadlockRetry(function () use ($id) {
            return DB::transaction(function () use ($id) {
                $hold = Hold::lockForUpdate()->find($id);
                if (!$hold) {
                    return false;
                }
                if ($hold->status !== self::HOLD_STATUS_ACTIVE) {
                    return false;
                }
                if ($hold->expires_at->isFuture()) {
                    return false;
                }

                $affected = DB::update('UPDATE holds SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
                    , [self::HOLD_STATUS_EXPIRED, $hold->id, self::HOLD_STATUS_ACTIVE]);
                if ($affected !== 1) {
                    return false;
                }

                DB::update('UPDATE products SET available_stock = available_stock + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
                    , [$hold->quantity, $hold->product_id]);
                $this->repo->invalidate($hold->product_id);
                Log::info('hold.expired', ['hold_id' => $hold->id, 'product_id' => $hold->product_id, 'qty' => $hold->quantity]);
                return true;
            }, 3);
        });
    }

    /** Mark hold as used exactly once. */
    public function markHoldUsed(Hold $hold): bool
    {
        return $this->withDeadlockRetry(function () use ($hold) {
            return DB::transaction(function () use ($hold) {
                $affected = DB::update('UPDATE holds SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?'
                    , [self::HOLD_STATUS_USED, $hold->id, self::HOLD_STATUS_ACTIVE]);
                return $affected === 1;
            }, 3);
        });
    }

    private function withDeadlockRetry(callable $fn, int $attempts = 5)
    {
        $delayMs = 50;
        beginning:
        try {
            return $fn();
        } catch (Throwable $e) {
            $message = (string) $e->getMessage();
            if ($attempts > 1 && $this->isRetryable($e)) {
                Log::warning('db.retry', ['error' => $message, 'attempts_left' => $attempts - 1]);
                usleep($delayMs * 1000);
                $delayMs = min(1000, $delayMs * 2);
                $attempts--;
                goto beginning;
            }
            throw $e;
        }
    }

    private function isRetryable(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'deadlock') || str_contains($msg, 'lock wait timeout');
    }
}
