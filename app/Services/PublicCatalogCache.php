<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Support\Facades\Cache;

class PublicCatalogCache
{
    private const CATEGORY_KEY = 'public.catalog.categories.v1';

    private const BRAND_KEY = 'public.catalog.brands.v1';

    public function categories(): array
    {
        return Cache::remember(self::CATEGORY_KEY, now()->addMinutes(5), fn (): array => Category::query()
            ->where('status', 'active')
            ->select(['id', 'name', 'slug'])
            ->withCount(['products as products_count' => fn ($products) => $products->where('status', 'active')])
            ->orderBy('name')
            ->get()
            ->toArray());
    }

    public function brands(): array
    {
        return Cache::remember(self::BRAND_KEY, now()->addMinutes(5), fn (): array => Brand::query()
            ->select(['id', 'name', 'slug'])
            ->whereHas('products', fn ($products) => $products
                ->where('status', 'active')
                ->whereHas('category', fn ($categories) => $categories->where('status', 'active')))
            ->withCount(['products as products_count' => fn ($products) => $products
                ->where('status', 'active')
                ->whereHas('category', fn ($categories) => $categories->where('status', 'active'))])
            ->orderBy('name')
            ->get()
            ->toArray());
    }

    public function clear(): void
    {
        Cache::forget(self::CATEGORY_KEY);
        Cache::forget(self::BRAND_KEY);
    }
}
