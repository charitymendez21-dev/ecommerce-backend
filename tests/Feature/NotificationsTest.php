<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Events\OrderPlaced;
use App\Events\OrderShipped;
use App\Events\OrderStatusChanged;
use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\LowStockNotification;
use App\Notifications\NewOrderNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\OrderShippedNotification;
use App\Notifications\OrderStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_notifications_go_to_the_right_recipients_and_low_stock_crossing_is_sent_once(): void
    {
        Notification::fake();
        $customer = User::factory()->create(['role' => 'customer']);
        $firstAdmin = User::factory()->create(['role' => 'admin']);
        $secondAdmin = User::factory()->create(['role' => 'admin']);
        $order = $this->createOrder($customer);
        $product = $this->createProduct();
        InventoryLog::create([
            'product_id' => $product->id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'change' => -4,
            'quantity_before' => 6,
            'quantity_after' => 2,
            'reason' => 'order',
            'low_stock_crossed' => true,
        ]);
        InventoryLog::create([
            'product_id' => $product->id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'change' => -1,
            'quantity_before' => 2,
            'quantity_after' => 1,
            'reason' => 'order',
            'low_stock_crossed' => false,
        ]);

        event(new OrderPlaced($order));
        event(new OrderPlaced($order));

        Notification::assertSentTo($customer, OrderPlacedNotification::class);
        Notification::assertSentTo($firstAdmin, NewOrderNotification::class);
        Notification::assertSentTo($secondAdmin, NewOrderNotification::class);
        $this->assertCount(1, Notification::sent($firstAdmin, LowStockNotification::class));
        $this->assertNotNull(InventoryLog::query()->where('low_stock_crossed', true)->firstOrFail()->low_stock_notified_at);

        event(new OrderShipped($order));
        Notification::assertSentTo($customer, OrderShippedNotification::class);

        $admin = $firstAdmin;
        event(new OrderStatusChanged($order, OrderStatus::Shipped, OrderStatus::Delivered, $admin));
        event(new OrderStatusChanged($order, OrderStatus::Processing, OrderStatus::Cancelled, $admin));
        Notification::assertSentToTimes($customer, OrderStatusNotification::class, 2);
    }

    public function test_users_can_only_list_or_modify_their_own_notifications(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $own = $this->createNotification($owner, 'order_placed');
        $foreign = $this->createNotification($other, 'order_shipped');

        $this->actingAs($owner)
            ->getJson('/api/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id);
        $this->postJson("/api/notifications/{$foreign->id}/read")->assertNotFound();
        $this->deleteJson("/api/notifications/{$foreign->id}")->assertNotFound();

        $this->postJson("/api/notifications/{$own->id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $own->id);
        $this->assertNotNull($own->fresh()->read_at);
        $this->postJson('/api/notifications/read-all')->assertOk();
        $this->deleteJson("/api/notifications/{$own->id}")->assertOk();
    }

    public function test_guests_cannot_access_notifications(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
    }

    private function createNotification(User $user, string $type): \Illuminate\Notifications\DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => $type,
            'data' => [
                'type' => $type,
                'title' => 'Test notification',
                'message' => 'Notification test',
                'link' => '/orders/1',
            ],
        ]);
    }

    private function createOrder(User $customer): Order
    {
        return Order::create([
            'order_number' => 'NOTIFY-'.strtoupper(uniqid()),
            'user_id' => $customer->id,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'cod',
            'shipping_name' => $customer->name,
            'shipping_address' => 'Notification test address',
            'contact_number' => '+1 555 010 2000',
            'subtotal' => 20,
            'shipping_fee' => 0,
            'tax' => 0,
            'grand_total' => 20,
            'total' => 20,
        ]);
    }

    private function createProduct(): Product
    {
        $category = Category::create([
            'name' => 'Notification Category',
            'slug' => 'notification-category',
            'status' => 'active',
        ]);

        return Product::create([
            'name' => 'Notification Product',
            'slug' => 'notification-product',
            'sku' => 'NOTIFICATION-SKU',
            'category_id' => $category->id,
            'price' => 20,
            'stock_quantity' => 1,
            'low_stock_threshold' => 2,
            'is_featured' => false,
            'status' => 'active',
        ]);
    }
}
