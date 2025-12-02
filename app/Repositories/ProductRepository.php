<?php

namespace App\Repositories;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class ProductRepository
{
    private function cacheKey(int $id): string
    {
        return "product:static:".$id;
    }

    /**
     * Returns product array, reading static fields from cache and stock from DB.
     */
    public function getById(int $id): ?array
    {
        $static = Cache::rememberForever($this->cacheKey($id), function () use ($id) {
            $p = Product::query()->select(['id','name','price_cents','updated_at'])->find($id);
            return $p ? $p->toArray() : null;
        });
        if (!$static) return null;
        $stock = Product::query()->select(['available_stock'])->find($id);
        if (!$stock) return null;
        $static['available_stock'] = (int) $stock->available_stock;
        return $static;
    }

    /**
     * Returns list of products. For simplicity, one product.
     */
    public function listAll(): array
    {
        // Cache static list of ids and attributes without stock
        $list = Cache::rememberForever('products:list:static', function () {
            return Product::query()->select(['id','name','price_cents','updated_at'])->orderBy('id')->get()->toArray();
        });
        // Merge live stock from DB
        $ids = array_map(fn($p) => $p['id'], $list);
        if (empty($ids)) return [];
        $stocks = Product::query()->whereIn('id',$ids)->pluck('available_stock','id');
        foreach ($list as &$p) {
            $p['available_stock'] = (int) ($stocks[$p['id']] ?? 0);
        }
        return $list;
    }

    public function invalidate(int $id): void
    {
        Cache::forget($this->cacheKey($id));
        Cache::forget('products:list:static');
    }
}
