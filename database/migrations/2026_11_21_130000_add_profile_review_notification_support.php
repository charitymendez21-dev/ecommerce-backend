<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone', 32)->nullable();
            $table->string('avatar_path')->nullable();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('avg_rating', 4, 2)->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
        });

        Schema::table('inventory_logs', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->boolean('low_stock_crossed')->default(false);
            $table->timestamp('low_stock_notified_at')->nullable();
            $table->index(['order_id', 'reason'], 'inventory_order_reason_index');
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notifications_unread_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');

        Schema::table('inventory_logs', function (Blueprint $table): void {
            $table->dropIndex('inventory_order_reason_index');
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn(['low_stock_crossed', 'low_stock_notified_at']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['avg_rating', 'reviews_count']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'avatar_path']);
        });
    }
};
