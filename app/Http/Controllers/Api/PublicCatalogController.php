<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ProductIndexRequest;
use App\Http\Resources\Catalog\ProductDetailResource;
use App\Http\Resources\Catalog\ProductListResource;
use App\Http\Resources\Catalog\ProductReviewResource;
use App\Services\PublicCatalogCache;
use App\Services\PublicCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;

class PublicCatalogController extends Controller
{
    public function __construct(
        private readonly PublicCatalogService $catalog,
        private readonly PublicCatalogCache $cache,
    ) {}

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->cache->categories()]);
    }

    public function brands(): JsonResponse
    {
        return response()->json(['data' => $this->cache->brands()]);
    }

    public function filters(ProductIndexRequest $request): JsonResponse
    {
        $filters = Arr::except($request->validated(), ['min_price', 'max_price', 'sort', 'page', 'per_page']);

        return response()->json([
            'data' => [
                'price' => $this->catalog->priceRange($filters),
                'brands' => $this->cache->brands(),
                'categories' => $this->cache->categories(),
            ],
        ]);
    }

    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $products = $this->catalog->productsQuery($filters)
            ->paginate($filters['per_page'] ?? 12)
            ->withQueryString();

        return ProductListResource::collection($products);
    }

    public function featured(): AnonymousResourceCollection
    {
        $products = $this->catalog->productsQuery([], false)
            ->where('products.is_featured', true)
            ->orderByDesc('products.created_at')
            ->orderBy('products.id')
            ->limit(8)
            ->get();

        return ProductListResource::collection($products);
    }

    public function show(string $slug): ProductDetailResource
    {
        $product = $this->catalog->productsQuery([], false)
            ->withCount([
                'reviews as rating_1_count' => fn ($reviews) => $reviews->where('rating', 1),
                'reviews as rating_2_count' => fn ($reviews) => $reviews->where('rating', 2),
                'reviews as rating_3_count' => fn ($reviews) => $reviews->where('rating', 3),
                'reviews as rating_4_count' => fn ($reviews) => $reviews->where('rating', 4),
                'reviews as rating_5_count' => fn ($reviews) => $reviews->where('rating', 5),
            ])
            ->with('reviews:id,product_id,rating')
            ->where('products.slug', $slug)
            ->firstOrFail();

        return new ProductDetailResource($product);
    }

    public function reviews(string $slug, Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);
        $product = $this->catalog->productsQuery([], false)
            ->where('products.slug', $slug)
            ->firstOrFail();

        return ProductReviewResource::collection($product->reviews()
            ->with('user:id,name')
            ->latest()
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 10)
            ->withQueryString());
    }
}
