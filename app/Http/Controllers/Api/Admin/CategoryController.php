<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Resources\Admin\CategoryResource;
use App\Models\Category;
use App\Services\CatalogImageService;
use App\Services\PublicCatalogCache;
use App\Services\UniqueSlug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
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
            'status' => ['sometimes', 'nullable', 'in:active,inactive'],
            'trashed' => ['sometimes', 'in:only,with'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Category::query()->withCount([
            'products' => fn ($products) => $products->withTrashed(),
        ]);

        if (($filters['trashed'] ?? null) === 'only') {
            $query->onlyTrashed();
        } elseif (($filters['trashed'] ?? null) === 'with') {
            $query->withTrashed();
        }

        $query
            ->when($filters['search'] ?? null, fn ($builder, $search) => $builder->where('name', 'like', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($builder, $status) => $builder->where('status', $status))
            ->orderBy('name');

        return CategoryResource::collection($query->paginate($filters['per_page'] ?? 15)->withQueryString());
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $image = $data['image'] ?? null;
        unset($data['image']);
        $data['slug'] = $this->slugs->forModel(Category::class, $data['name']);

        if ($image !== null) {
            $data['image_path'] = $this->images->storeCategoryImage($image);
        }

        try {
            $category = DB::transaction(fn () => Category::create($data));
        } catch (\Throwable $exception) {
            if (isset($data['image_path'])) {
                $this->images->delete($data['image_path']);
            }

            throw $exception;
        }
        $this->catalogCache->clear();

        return (new CategoryResource($category->loadCount([
            'products' => fn ($products) => $products->withTrashed(),
        ])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category->loadCount([
            'products' => fn ($products) => $products->withTrashed(),
        ]));
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $data = $request->validated();
        $image = $data['image'] ?? null;
        unset($data['image']);

        if ($category->name !== $data['name']) {
            $data['slug'] = $this->slugs->forModel(Category::class, $data['name'], $category->id);
        }

        $oldImage = $category->image_path;
        if ($image !== null) {
            $data['image_path'] = $this->images->storeCategoryImage($image);
        }

        try {
            $category->update($data);
        } catch (\Throwable $exception) {
            if (isset($data['image_path'])) {
                $this->images->delete($data['image_path']);
            }

            throw $exception;
        }

        $this->catalogCache->clear();

        if ($image !== null && $oldImage !== null) {
            $this->images->delete($oldImage);
        }

        return new CategoryResource($category->refresh()->loadCount([
            'products' => fn ($products) => $products->withTrashed(),
        ]));
    }

    public function destroy(Category $category)
    {
        if ($category->products()->withTrashed()->exists()) {
            return response()->json([
                'message' => 'This category cannot be deleted while products are assigned to it.',
            ], 422);
        }

        $category->delete();
        $this->catalogCache->clear();

        return response()->noContent();
    }

    public function restore(int $id): CategoryResource
    {
        $category = Category::onlyTrashed()->findOrFail($id);
        $category->restore();
        $this->catalogCache->clear();

        return new CategoryResource($category->loadCount([
            'products' => fn ($products) => $products->withTrashed(),
        ]));
    }
}
