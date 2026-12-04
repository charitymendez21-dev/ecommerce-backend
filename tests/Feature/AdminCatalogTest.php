<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_delete_and_restore_a_category(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/admin/categories', [
            'name' => 'Kitchen & Dining',
            'description' => 'Kitchen essentials',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'kitchen-dining');

        $category = Category::query()->where('slug', 'kitchen-dining')->firstOrFail();

        $this->putJson("/api/admin/categories/{$category->id}", [
            'name' => 'Kitchen',
            'description' => 'Updated description',
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('data.slug', 'kitchen')
            ->assertJsonPath('data.status', 'inactive');

        $this->deleteJson("/api/admin/categories/{$category->id}")->assertNoContent();
        $this->assertSoftDeleted('categories', ['id' => $category->id]);

        $this->patchJson("/api/admin/categories/{$category->id}/restore")
            ->assertOk()
            ->assertJsonPath('data.deleted_at', null);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'status' => 'active',
        ]);
        $this->createProduct($category);

        $this->deleteJson("/api/admin/categories/{$category->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This category cannot be deleted while products are assigned to it.');

        $this->assertNotSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_sku_must_be_unique_and_sale_price_must_be_below_price(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create([
            'name' => 'Electronics',
            'slug' => 'electronics',
            'status' => 'active',
        ]);
        $this->createProduct($category, ['sku' => 'SKU-UNIQUE']);

        $payload = [
            'name' => 'Second product',
            'sku' => 'SKU-UNIQUE',
            'category_id' => $category->id,
            'price' => 100,
            'sale_price' => 90,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_featured' => false,
            'status' => 'active',
        ];

        $this->postJson('/api/admin/products', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');

        $payload['sku'] = 'SKU-ANOTHER';
        $payload['sale_price'] = 100;

        $this->postJson('/api/admin/products', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sale_price');

        $payload['sale_price'] = null;
        $payload['sku'] = 'SKU-VALID';

        $this->postJson('/api/admin/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'second-product')
            ->assertJsonPath('data.category.id', $category->id);
    }

    public function test_customer_cannot_access_admin_catalog_routes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->getJson('/api/admin/categories')
            ->assertForbidden();
    }

    public function test_stock_adjustment_rejects_negative_stock_and_records_valid_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $category = Category::create([
            'name' => 'Sports',
            'slug' => 'sports',
            'status' => 'active',
        ]);
        $product = $this->createProduct($category, ['stock_quantity' => 3]);

        $this->patchJson("/api/admin/products/{$product->id}/stock", [
            'change' => -4,
            'reason' => 'Incorrect count',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('change');

        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_logs', 0);

        $this->patchJson("/api/admin/products/{$product->id}/stock", [
            'change' => 5,
            'reason' => 'New delivery',
        ])->assertOk()
            ->assertJsonPath('data.stock_quantity', 8);

        $this->assertDatabaseHas('inventory_logs', [
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'change' => 5,
            'quantity_before' => 3,
            'quantity_after' => 8,
            'reason' => 'New delivery',
        ]);
        $this->assertSame(1, InventoryLog::query()->count());
    }

    public function test_normal_product_update_logs_stock_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $category = Category::create([
            'name' => 'Sports',
            'slug' => 'sports',
            'status' => 'active',
        ]);
        $product = $this->createProduct($category, ['stock_quantity' => 10]);

        $this->putJson("/api/admin/products/{$product->id}", [
            'name' => $product->name,
            'sku' => $product->sku,
            'category_id' => $category->id,
            'brand_id' => '',
            'description' => $product->description,
            'price' => $product->price,
            'sale_price' => '',
            'stock_quantity' => 7,
            'low_stock_threshold' => $product->low_stock_threshold,
            'is_featured' => false,
            'status' => $product->status,
            'inventory_reason' => 'Cycle count',
        ])->assertOk()
            ->assertJsonPath('data.stock_quantity', 7);

        $this->assertDatabaseHas('inventory_logs', [
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'change' => -3,
            'quantity_before' => 10,
            'quantity_after' => 7,
            'reason' => 'Cycle count',
        ]);
    }

    public function test_product_update_with_unchanged_stock_does_not_create_an_inventory_log(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create([
            'name' => 'Sports',
            'slug' => 'sports',
            'status' => 'active',
        ]);
        $product = $this->createProduct($category, ['stock_quantity' => 10]);

        $this->putJson("/api/admin/products/{$product->id}", [
            'name' => $product->name,
            'sku' => $product->sku,
            'category_id' => $category->id,
            'brand_id' => '',
            'description' => $product->description,
            'price' => $product->price,
            'sale_price' => '',
            'stock_quantity' => '10',
            'low_stock_threshold' => $product->low_stock_threshold,
            'is_featured' => false,
            'status' => $product->status,
        ])->assertOk()
            ->assertJsonPath('data.stock_quantity', 10);

        $this->assertDatabaseCount('inventory_logs', 0);

        $this->putJson("/api/admin/products/{$product->id}", [
            'name' => $product->name,
            'sku' => $product->sku,
            'category_id' => $category->id,
            'brand_id' => '',
            'description' => $product->description,
            'price' => $product->price,
            'sale_price' => '',
            'stock_quantity' => '9',
            'low_stock_threshold' => $product->low_stock_threshold,
            'is_featured' => false,
            'status' => $product->status,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('inventory_reason');

        $this->assertDatabaseCount('inventory_logs', 0);
    }

    public function test_admin_can_remove_an_external_seeded_product_photo(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create([
            'name' => 'Technology',
            'slug' => 'technology',
            'status' => 'active',
        ]);
        $product = $this->createProduct($category);
        $image = ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?fit=crop&w=640&q=80&fm=jpg',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $this->deleteJson("/api/admin/products/{$product->id}/images/{$image->id}")->assertNoContent();

        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
    }

    public function test_admin_can_remove_a_product_image_with_a_missing_file(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $category = Category::create([
            'name' => 'Technology',
            'slug' => 'technology',
            'status' => 'active',
        ]);
        $product = $this->createProduct($category);
        $image = ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'products/missing-file.jpg',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $this->deleteJson("/api/admin/products/{$product->id}/images/{$image->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
    }

    private function createProduct(Category $category, array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Wireless Speaker',
            'slug' => 'wireless-speaker-'.uniqid(),
            'sku' => 'SKU-'.uniqid(),
            'category_id' => $category->id,
            'brand_id' => null,
            'description' => 'Product test fixture.',
            'price' => 100,
            'sale_price' => null,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_featured' => false,
            'status' => 'active',
        ], $overrides));
    }
}
