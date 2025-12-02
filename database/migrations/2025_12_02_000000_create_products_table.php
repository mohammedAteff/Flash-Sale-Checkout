<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('total_stock');
            $table->unsignedBigInteger('available_stock');
            $table->timestamps();
            $table->index(['available_stock']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
