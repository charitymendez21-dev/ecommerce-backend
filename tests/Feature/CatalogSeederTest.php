<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\PublicImageUrl;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_catalog_assigns_products_to_relevant_categories_and_product_images(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertSame(42, Product::query()->where('sku', 'like', 'DEMO-%')->count());
        $this->assertSame(
            0,
            Product::query()
                ->where('sku', 'like', 'DEMO-%')
                ->whereDoesntHave('images')
                ->count(),
        );

        $camera = Product::query()->with(['category', 'images'])->where('slug', '4k-mirrorless-camera')->firstOrFail();
        $this->assertSame('cameras-photography', $camera->category->slug);
        $this->assertSame(
            'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?fit=crop&w=640&q=80&fm=jpg',
            $camera->images->firstWhere('is_primary', true)?->image_path,
        );

        $charger = Product::query()->with('images')->where('slug', '65w-gan-usb-c-charger')->firstOrFail();
        $chargerImagePath = '/images/products/65w-gan-usb-c-charger.svg';
        $this->assertSame($chargerImagePath, $charger->images->firstWhere('is_primary', true)?->image_path);
        $this->assertSame(url($chargerImagePath), PublicImageUrl::fromPath($chargerImagePath));

        $television = Product::query()->with('category')->where('slug', '65-inch-4k-smart-tv')->firstOrFail();
        $this->assertSame('displays-monitors', $television->category->slug);
    }
}
