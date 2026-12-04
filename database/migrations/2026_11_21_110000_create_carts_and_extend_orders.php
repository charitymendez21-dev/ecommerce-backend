<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['cart_id', 'product_id']);
            $table->index(['product_id', 'cart_id']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_status')->default('unpaid')->index();
            $table->string('payment_method')->default('cod');
            $table->string('shipping_name')->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('contact_number', 32)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('shipping_fee', 10, 2)->default(0);
            $table->decimal('tax', 10, 2)->default(0);
            $table->decimal('grand_total', 10, 2)->default(0);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('product_name')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('line_total', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['product_name', 'sku', 'line_total']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropIndex(['payment_status']);
            $table->dropColumn([
                'payment_status',
                'payment_method',
                'shipping_name',
                'shipping_address',
                'contact_number',
                'notes',
                'subtotal',
                'shipping_fee',
                'tax',
                'grand_total',
            ]);
        });

        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
    }
};
