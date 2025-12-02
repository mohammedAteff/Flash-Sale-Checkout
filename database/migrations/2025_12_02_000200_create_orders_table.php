<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hold_id')->unique()->constrained('holds')->cascadeOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('amount_cents');
            $table->string('status')->index(); // pending_payment, paid, cancelled
            $table->string('order_key')->unique(); // idempotency key for order creation
            $table->timestamps();
            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
