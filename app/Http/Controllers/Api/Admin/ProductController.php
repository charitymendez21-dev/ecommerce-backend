<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Http\Requests\Admin\StockAdjustmentRequest;
use App\Http\Resources\Admin\ProductImageResource;
use App\Http\Resources\Admin\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\CatalogImageService;
use App\Services\PublicCatalogCache;
use App\Services\UniqueSlug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function __construct(
        private readonly CatalogImageService $images,
        private readonly UniqueSlug $slugs,
        private readonly PublicCatalogCache $catalogCache,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'integer'],
            'brand' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'featured' => ['sometimes', 'nullable', 'boolean'],
            'low_stock' => ['sometimes', 'nullable', 'boolean'],
            'sort' => ['sometimes', 'in:newest,oldest,price_asc,price_desc,name'],
            'trashed' => ['sometimes', 'in:only,with'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Product::query()->with(['category', 'brand', 'images']);

        if (($filters['trashed'] ?? null) === 'only') {
            $query->onlyTrashed();
        } elseif (($filters['trashed'] ?? null) === 'with') {
            $query->withTrashed();
        }

        $sorts = [
            'newest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'price_asc' => ['price', 'asc'],
            'price_desc' => ['price', 'desc'],
            'name' => ['name', 'asc'],
        ];
        [$sortColumn, $sortDirection] = $sorts[$filters['sort'] ?? 'newest'];

        $query
            ->when($filters['search'] ?? null, function ($builder, $search): void {
                $builder->where(function ($searchQuery) use ($search): void {
                    $searchQuery
                        ->where('products.name', 'like', "%{$search}%")
                        ->orWhere('products.sku', 'like', "%{$search}%")
                        ->orWhereHas('brand', fn ($brandQuery) => $brandQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['category'] ?? null, fn ($builder, $category) => $builder->where('category_id', $category))
            ->when($filters['brand'] ?? null, fn ($builder, $brand) => $builder->where('brand_id', $brand))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('status', $status))
            ->when(array_key_exists('featured', $filters), fn ($builder) => $builder->where('is_featured', $filters['featured']))
            ->when(($filters['low_stock'] ?? false), fn ($builder) => $builder
                ->where('products.status', 'active')
                ->whereNull('products.deleted_at')
                ->whereColumn('products.stock_quantity', '<=', 'products.low_stock_threshold'))
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('id');

        return ProductResource::collection($query->paginate($filters['per_page'] ?? 15)->withQueryString());
    }

    public function store(ProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        $uploads = array_values($data['images'] ?? []);
        $sortOrders = array_values($data['image_sort_orders'] ?? []);
        $primaryIndex = isset($data['primary_image_index']) ? (int) $data['primary_image_index'] : null;
        unset(
            $data['images'],
            $data['image_sort_orders'],
            $data['primary_image_index'],
            $data['primary_image_id'],
            $data['inventory_reason'],
        );
        $data['slug'] = $this->slugs->forModel(Product::class, $data['name']);

        $product = DB::transaction(function () use ($data, $uploads, $sortOrders, $primaryIndex): Product {
            $product = Product::create($data);
            $this->images->storeProductImages($product, $uploads, $sortOrders, $primaryIndex);

            return $product;
        });
        $this->catalogCache->clear();

        return (new ProductResource($product->load(['category', 'brand', 'images'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(['category', 'brand', 'images']));
    }

    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $data = $request->validated();
        $uploads = array_values($data['images'] ?? []);
        $sortOrders = array_values($data['image_sort_orders'] ?? []);
        $primaryIndex = isset($data['primary_image_index']) ? (int) $data['primary_image_index'] : null;
        $primaryImageId = isset($data['primary_image_id']) ? (int) $data['primary_image_id'] : null;
        $reason = $data['inventory_reason'] ?? null;
        unset(
            $data['images'],
            $data['image_sort_orders'],
            $data['primary_image_index'],
            $data['primary_image_id'],
            $data['inventory_reason'],
        );

        $product = DB::transaction(function () use (
            $data,
            $uploads,
            $sortOrders,
            $primaryIndex,
            $primaryImageId,
            $reason,
            $product,
        ): Product {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $quantityBefore = (int) $lockedProduct->stock_quantity;

            if ($lockedProduct->name !== $data['name']) {
                $data['slug'] = $this->slugs->forModel(Product::class, $data['name'], $lockedProduct->id);
            }

            $lockedProduct->update($data);
            $quantityAfter = (int) $lockedProduct->stock_quantity;

            if ($quantityAfter !== $quantityBefore) {
                $lockedProduct->inventoryLogs()->create([
                    'user_id' => auth()->id(),
                    'change' => $quantityAfter - $quantityBefore,
                    'quantity_before' => $quantityBefore,
                    'quantity_after' => $quantityAfter,
                    'reason' => $reason,
                ]);
            }

            if ($primaryImageId !== null) {
                $primaryImage = $lockedProduct->images()->findOrFail($primaryImageId);
                $this->images->setPrimaryImage($primaryImage);
            }

            $this->images->storeProductImages($lockedProduct, $uploads, $sortOrders, $primaryIndex);

            return $lockedProduct;
        });
        $this->catalogCache->clear();

        return new ProductResource($product->load(['category', 'brand', 'images']));
    }

    public function destroy(Product $product)
    {
        $product->delete();
        $this->catalogCache->clear();

        return response()->noContent();
    }

    public function restore(int $id): ProductResource
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();
        $this->catalogCache->clear();

        return new ProductResource($product->load(['category', 'brand', 'images']));
    }

    public function adjustStock(StockAdjustmentRequest $request, Product $product): ProductResource
    {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data, $product, $request): Product {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $quantityBefore = $lockedProduct->stock_quantity;
            $quantityAfter = $quantityBefore + (int) $data['change'];

            if ($quantityAfter < 0) {
                throw ValidationException::withMessages([
                    'change' => ['This adjustment would make stock negative.'],
                ]);
            }

            $lockedProduct->update(['stock_quantity' => $quantityAfter]);
            $lockedProduct->inventoryLogs()->create([
                'user_id' => $request->user()->id,
                'change' => (int) $data['change'],
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'reason' => $data['reason'],
            ]);

            return $lockedProduct;
        });

        return new ProductResource($product->load(['category', 'brand', 'images']));
    }

    public function deleteImage(Product $product, ProductImage $image)
    {
        abort_unless($image->product_id === $product->id, 404);

        DB::transaction(fn () => $this->images->deleteProductImage($image));

        return response()->noContent();
    }

    public function setPrimaryImage(Product $product, ProductImage $image): ProductImageResource
    {
        abort_unless($image->product_id === $product->id, 404);

        DB::transaction(fn () => $this->images->setPrimaryImage($image));

        return new ProductImageResource($image->refresh());
    }
}
