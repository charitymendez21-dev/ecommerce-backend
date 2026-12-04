<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_use_public_catalog_endpoints_and_inactive_products_are_hidden(): void
    {
        $category = $this->createCategory();
        $brand = $this->createBrand();
        $visible = $this->createProduct($category, $brand);
        $reviewer = User::factory()->create(['name' => 'Jamie Confidential']);
        Review::create([
            'product_id' => $visible->id,
            'user_id' => $reviewer->id,
            'rating' => 5,
            'comment' => 'Excellent.',
        ]);
        $deleted = $this->createProduct($category, $brand, [
            'name' => 'Deleted Product',
            'slug' => 'deleted-product',
            'sku' => 'DELETED-1',
        ]);
        $deleted->delete();

        $inactiveCategory = $this->createCategory(['name' => 'Hidden', 'slug' => 'hidden', 'status' => 'inactive']);
        $this->createProduct($inactiveCategory, $brand, [
            'name' => 'Inactive Category Product',
            'slug' => 'inactive-category-product',
            'sku' => 'INACTIVE-CATEGORY-1',
        ]);
        $this->createProduct($category, $brand, [
            'name' => 'Inactive Product',
            'slug' => 'inactive-product',
            'sku' => 'INACTIVE-1',
            'status' => 'inactive',
        ]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 12)
            ->assertJsonPath('data.0.id', $visible->id);
        $this->getJson('/api/products/featured')->assertOk();
        $this->getJson('/api/products/filters')->assertOk();
        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.products_count', 1);
        $this->getJson('/api/brands')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/products/{$visible->slug}")
            ->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.rating_breakdown.5', 1);
        $this->getJson("/api/products/{$visible->slug}/reviews")
            ->assertOk()
            ->assertJsonPath('data.0.user.display_name', 'Jamie C.')
            ->assertJsonMissingPath('data.0.user.email');
    }

    public function test_external_product_photos_are_returned_as_urls_without_storage_rewriting(): void
    {
        Storage::fake('public');
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $localProduct = $this->createProduct($category, null, [
            'name' => 'Local Image Product',
            'slug' => 'local-image-product',
            'sku' => 'LOCAL-IMAGE-1',
        ]);
        $photoUrl = 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?fit=crop&w=640&q=80&fm=jpg';
        $localImagePath = 'products/catalog/local-image-product.jpg';
        Storage::disk('public')->put($localImagePath, 'test image');
        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => $photoUrl,
            'is_primary' => true,
            'sort_order' => 0,
        ]);
        ProductImage::create([
            'product_id' => $localProduct->id,
            'image_path' => $localImagePath,
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $this->getJson('/api/products?search='.urlencode($product->name))
            ->assertOk()
            ->assertJsonPath('data.0.image_url', $photoUrl);

        $this->getJson("/api/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.image_url', $photoUrl)
            ->assertJsonPath('data.images.0.url', $photoUrl);

        $this->getJson("/api/products/{$localProduct->slug}")
            ->assertOk()
            ->assertJsonPath('data.image_url', url(Storage::disk('public')->url($localImagePath)));
    }

    public function test_missing_local_product_images_return_null_for_the_frontend_fallback(): void
    {
        Storage::fake('public');
        $category = $this->createCategory();
        $product = $this->createProduct($category, null, [
            'name' => 'Missing Image Product',
            'slug' => 'missing-image-product',
            'sku' => 'MISSING-IMAGE-1',
        ]);
        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'products/missing-image.jpg',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $this->getJson("/api/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.images.0.url', null);
    }

    public function test_search_matches_product_brand_and_category_names_case_insensitively(): void
    {
        $category = $this->createCategory(['name' => 'Outdoor Living', 'slug' => 'outdoor-living']);
        $brand = $this->createBrand(['name' => 'Evergreen Works', 'slug' => 'evergreen-works']);
        $product = $this->createProduct($category, $brand, [
            'name' => 'Compact Lantern',
            'slug' => 'compact-lantern',
            'sku' => 'LANTERN-1',
        ]);
        $otherBrand = $this->createBrand(['name' => 'Trail Supply', 'slug' => 'trail-supply']);
        $this->createProduct($category, $otherBrand, [
            'name' => 'Foldable Chair',
            'slug' => 'foldable-chair',
            'sku' => 'CHAIR-1',
        ]);

        foreach (['compact', 'EVERGREEN', 'outdoor'] as $search) {
            $this->getJson('/api/products?search='.urlencode($search))
                ->assertOk()
                ->assertJsonPath('data.0.id', $product->id);
        }

        $this->getJson('/api/products?category='.$category->id.'&brand='.$brand->id.','.$otherBrand->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->getJson('/api/products?category='.$category->slug.'&brand='.$brand->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id);
    }

    public function test_price_filter_uses_sale_price_when_present(): void
    {
        $category = $this->createCategory();
        $saleProduct = $this->createProduct($category, null, [
            'name' => 'Sale Item',
            'slug' => 'sale-item',
            'sku' => 'SALE-1',
            'price' => 80,
            'sale_price' => 25,
        ]);
        $this->createProduct($category, null, [
            'name' => 'Regular Item',
            'slug' => 'regular-item',
            'sku' => 'REGULAR-1',
            'price' => 40,
        ]);

        $this->getJson('/api/products?min_price=20&max_price=30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $saleProduct->id);
    }

    public function test_filter_options_price_range_supports_category_and_empty_category(): void
    {
        $category = $this->createCategory();
        $saleProduct = $this->createProduct($category, null, [
            'name' => 'Category Sale Item',
            'slug' => 'category-sale-item',
            'sku' => 'CATEGORY-SALE-1',
            'price' => 80,
            'sale_price' => 25,
        ]);
        $this->createProduct($category, null, [
            'name' => 'Category Regular Item',
            'slug' => 'category-regular-item',
            'sku' => 'CATEGORY-REGULAR-1',
            'price' => 40,
        ]);
        $otherCategory = $this->createCategory();
        $this->createProduct($otherCategory, null, [
            'name' => 'Other Category Item',
            'slug' => 'other-category-item',
            'sku' => 'OTHER-CATEGORY-1',
            'price' => 100,
        ]);

        $this->getJson('/api/products/filters?category='.$category->slug)
            ->assertOk()
            ->assertJsonPath('data.price.min', 25)
            ->assertJsonPath('data.price.max', 40);

        $this->getJson('/api/products/filters?category=')
            ->assertOk()
            ->assertJsonPath('data.price.min', 25)
            ->assertJsonPath('data.price.max', 100);
    }

    public function test_sort_options_order_by_effective_price_sales_and_average_rating(): void
    {
        $category = $this->createCategory();
        $reviewers = [
            User::factory()->create(['name' => 'One Reviewer']),
            User::factory()->create(['name' => 'Two Reviewer']),
            User::factory()->create(['name' => 'Three Reviewer']),
        ];
        $cheap = $this->createProduct($category, null, [
            'name' => 'Cheap',
            'slug' => 'cheap',
            'sku' => 'CHEAP-1',
            'price' => 10,
        ]);
        $newest = $this->createProduct($category, null, [
            'name' => 'Newest',
            'slug' => 'newest',
            'sku' => 'NEWEST-1',
            'price' => 50,
            'sale_price' => 30,
        ]);
        $popular = $this->createProduct($category, null, [
            'name' => 'Popular',
            'slug' => 'popular',
            'sku' => 'POPULAR-1',
            'price' => 20,
        ]);

        $cheap->forceFill(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)])->save();
        $popular->forceFill(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)])->save();
        $newest->forceFill(['created_at' => now()->subDay(), 'updated_at' => now()->subDay()])->save();
        Review::create(['product_id' => $cheap->id, 'user_id' => $reviewers[0]->id, 'rating' => 2]);
        Review::create(['product_id' => $newest->id, 'user_id' => $reviewers[1]->id, 'rating' => 4]);
        Review::create(['product_id' => $popular->id, 'user_id' => $reviewers[2]->id, 'rating' => 5]);

        $delivered = Order::create([
            'order_number' => 'TEST-DELIVERED',
            'user_id' => $reviewers[0]->id,
            'status' => 'delivered',
            'total' => 0,
        ]);
        OrderItem::create(['order_id' => $delivered->id, 'product_id' => $newest->id, 'quantity' => 4, 'unit_price' => 30]);
        OrderItem::create(['order_id' => $delivered->id, 'product_id' => $popular->id, 'quantity' => 2, 'unit_price' => 20]);

        $cancelled = Order::create([
            'order_number' => 'TEST-CANCELLED',
            'user_id' => $reviewers[1]->id,
            'status' => 'cancelled',
            'total' => 0,
        ]);
        OrderItem::create(['order_id' => $cancelled->id, 'product_id' => $popular->id, 'quantity' => 100, 'unit_price' => 20]);

        $this->assertProductOrder('price_asc', [$cheap, $popular, $newest]);
        $this->assertProductOrder('price_desc', [$newest, $popular, $cheap]);
        $this->assertProductOrder('newest', [$newest, $popular, $cheap]);
        $this->assertProductOrder('best_selling', [$newest, $popular, $cheap]);
        $this->assertProductOrder('highest_rating', [$popular, $newest, $cheap]);
        $this->getJson('/api/products?rating=4.5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $popular->id);
        $this->getJson('/api/products?in_stock=1')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_unknown_or_inactive_product_slug_returns_not_found(): void
    {
        $inactiveCategory = $this->createCategory(['name' => 'Inactive', 'slug' => 'inactive', 'status' => 'inactive']);
        $inactive = $this->createProduct($inactiveCategory, null, [
            'name' => 'Hidden',
            'slug' => 'hidden',
            'sku' => 'HIDDEN-1',
        ]);

        $this->getJson('/api/products/no-such-product')->assertNotFound();
        $this->getJson("/api/products/{$inactive->slug}")->assertNotFound();
    }

    private function assertProductOrder(string $sort, array $products): void
    {
        $response = $this->getJson('/api/products?sort='.$sort)->assertOk();
        foreach ($products as $index => $product) {
            $response->assertJsonPath("data.{$index}.id", $product->id);
        }
    }

    private function createCategory(array $attributes = []): Category
    {
        static $categoryIndex = 0;
        $categoryIndex++;

        return Category::create(array_merge([
            'name' => 'Catalog Category '.$categoryIndex,
            'slug' => 'catalog-category-'.$categoryIndex,
            'status' => 'active',
        ], $attributes));
    }

    private function createBrand(array $attributes = []): Brand
    {
        static $brandIndex = 0;
        $brandIndex++;

        return Brand::create(array_merge([
            'name' => 'Catalog Brand '.$brandIndex,
            'slug' => 'catalog-brand-'.$brandIndex,
        ], $attributes));
    }

    private function createProduct(Category $category, ?Brand $brand = null, array $attributes = []): Product
    {
        static $productIndex = 0;
        $productIndex++;

        return Product::create(array_merge([
            'name' => 'Catalog Product '.$productIndex,
            'slug' => 'catalog-product-'.$productIndex,
            'sku' => 'CATALOG-'.$productIndex,
            'category_id' => $category->id,
            'brand_id' => $brand?->id,
            'description' => 'Public catalog test product.',
            'price' => 100,
            'sale_price' => null,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_featured' => false,
            'status' => 'active',
        ], $attributes));
    }
}
