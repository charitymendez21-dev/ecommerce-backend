<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\BrandResource;
use App\Models\Brand;
use App\Services\UniqueSlug;
use App\Services\PublicCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class BrandController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return BrandResource::collection(Brand::query()
            ->select(['id', 'name', 'slug'])
            ->when($filters['search'] ?? null, fn ($builder, $search) => $builder->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 100)
            ->withQueryString());
    }

    public function store(Request $request, UniqueSlug $slugs, PublicCatalogCache $catalogCache)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('brands', 'name')],
        ]);

        $brand = Brand::create([
            'name' => $data['name'],
            'slug' => $slugs->forModel(Brand::class, $data['name']),
        ]);
        $catalogCache->clear();

        return (new BrandResource($brand))
            ->response()
            ->setStatusCode(201);
    }
}
