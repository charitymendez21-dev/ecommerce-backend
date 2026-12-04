<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PublicCatalogService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function productsQuery(array $filters, bool $includeSort = true): Builder
    {
        $query = Product::query()
            ->where('products.status', 'active')
            ->whereHas('category', fn ($category) => $category->where('status', 'active'))
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'images' => fn ($images) => $images->reorder()->orderByDesc('is_primary')->orderBy('sort_order'),
            ])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        if (($search = trim((string) ($filters['search'] ?? ''))) !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery
                    ->whereRaw('LOWER(products.name) LIKE ?', [$like])
                    ->orWhereHas('brand', fn ($brand) => $brand->whereRaw('LOWER(brands.name) LIKE ?', [$like]))
                    ->orWhereHas('category', fn ($category) => $category->whereRaw('LOWER(categories.name) LIKE ?', [$like]));
            });
        }

        if (($category = $filters['category'] ?? null) !== null && $category !== '') {
            $query->whereHas('category', function (Builder $categoryQuery) use ($category): void {
                $categoryQuery->where('status', 'active')
                    ->where(function (Builder $identifierQuery) use ($category): void {
                        if (ctype_digit((string) $category)) {
                            $identifierQuery->whereKey((int) $category);
                        } else {
                            $identifierQuery->where('slug', $category);
                        }
                    });
            });
        }

        if (($brand = $filters['brand'] ?? null) !== null && $brand !== '') {
            $brandIds = array_map('intval', explode(',', (string) $brand));
            $query->whereIn('products.brand_id', $brandIds);
        }

        if (($minimum = $filters['min_price'] ?? null) !== null && $minimum !== '') {
            $query->whereRaw($this->effectivePriceExpression().' >= ?', [(float) $minimum]);
        }

        if (($maximum = $filters['max_price'] ?? null) !== null && $maximum !== '') {
            $query->whereRaw($this->effectivePriceExpression().' <= ?', [(float) $maximum]);
        }

        if (($rating = $filters['rating'] ?? null) !== null && $rating !== '') {
            $query->where('products.avg_rating', '>=', (float) $rating);
        }

        if (filter_var($filters['in_stock'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->where('products.stock_quantity', '>', 0);
        }

        if (! $includeSort) {
            return $query;
        }

        $sort = $filters['sort'] ?? 'newest';
        if ($sort === 'price_asc') {
            $query->orderByRaw($this->effectivePriceExpression().' ASC');
        } elseif ($sort === 'price_desc') {
            $query->orderByRaw($this->effectivePriceExpression().' DESC');
        } elseif ($sort === 'best_selling') {
            $query->withSum([
                'orderItems as best_selling' => fn ($items) => $items->whereHas(
                    'order',
                    fn ($orders) => $orders->where('status', '!=', 'cancelled'),
                ),
            ], 'quantity')
                ->orderByDesc('best_selling');
        } elseif ($sort === 'highest_rating') {
            $query->orderByDesc('reviews_avg_rating');
        } else {
            $query->orderByDesc('products.created_at');
        }

        return $query->orderBy('products.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{min: float, max: float}
     */
    public function priceRange(array $filters): array
    {
        $query = $this->productsQuery(
            Arr::except($filters, ['min_price', 'max_price', 'sort', 'page', 'per_page']),
            false,
        )
            ->reorder()
            ->select([])
            ->selectRaw($this->effectivePriceExpression().' AS effective_price');

        $range = DB::query()
            ->fromSub(
                $query,
                'filtered_products',
            )
            ->selectRaw('MIN(effective_price) AS min_price, MAX(effective_price) AS max_price')
            ->first();

        return [
            'min' => (float) ($range?->min_price ?? 0),
            'max' => (float) ($range?->max_price ?? 0),
        ];
    }

    private function effectivePriceExpression(): string
    {
        $expression = 'COALESCE(products.sale_price, products.price)';

        return DB::connection()->getDriverName() === 'sqlite'
            ? 'CAST('.$expression.' AS REAL)'
            : $expression;
    }
}
