<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('holds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->string('status')->index(); // active, used, expired, cancelled
            $table->timestamp('expires_at')->index();
            $table->string('idempotency_key')->nullable()->unique();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamps();
            $table->index(['product_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holds');
    }
};
