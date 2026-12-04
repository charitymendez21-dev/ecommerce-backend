<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ProductReportService extends AbstractReportService
{
    public function title(): string
    {
        return 'Product Report';
    }

    public function columns(): array
    {
        return [
            'name' => 'Name',
            'sku' => 'SKU',
            'category' => 'Category',
            'brand' => 'Brand',
            'price' => 'Price',
            'sale_price' => 'Sale Price',
            'stock' => 'Stock',
            'units_sold' => 'Units Sold',
            'revenue' => 'Revenue',
            'average_rating' => 'Average Rating',
            'reviews_count' => 'Reviews Count',
        ];
    }

    private function soldItems(): Builder
    {
        $query = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', $this->revenueStatuses());
        $this->applyDateRange($query, 'orders.created_at');

        return $query->selectRaw(
            'order_items.product_id, SUM(order_items.quantity) as units_sold, '
            .'SUM(COALESCE(order_items.line_total, order_items.unit_price * order_items.quantity)) as revenue',
        )->groupBy('order_items.product_id');
    }

    private function ratings(): Builder
    {
        return DB::table('reviews')
            ->selectRaw('product_id, AVG(rating) as average_rating, COUNT(*) as reviews_count')
            ->groupBy('product_id');
    }

    public function query(): Builder
    {
        return DB::table('products')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoinSub($this->soldItems(), 'sold', 'sold.product_id', '=', 'products.id')
            ->leftJoinSub($this->ratings(), 'ratings', 'ratings.product_id', '=', 'products.id')
            ->whereNull('products.deleted_at')
            ->when($this->filters['category'] ?? null, fn (Builder $query, int $id) => $query->where('products.category_id', $id))
            ->when($this->filters['brand'] ?? null, fn (Builder $query, int $id) => $query->where('products.brand_id', $id))
            ->when($this->filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('products.status', $status))
            ->select([
                'products.id',
                'products.name',
                'products.sku',
                'categories.name as category',
                'brands.name as brand',
                'products.price',
                'products.sale_price',
                'products.stock_quantity as stock',
                DB::raw('COALESCE(sold.units_sold, 0) as units_sold'),
                DB::raw('COALESCE(sold.revenue, 0) as revenue'),
                DB::raw('COALESCE(ratings.average_rating, 0) as average_rating'),
                DB::raw('COALESCE(ratings.reviews_count, 0) as reviews_count'),
            ])->orderBy('products.name');
    }

    public function summary(): array
    {
        return $this->aggregate(
            $this->query(),
            'COUNT(*) as product_count, COALESCE(SUM(units_sold), 0) as units_sold, COALESCE(SUM(revenue), 0) as revenue',
        );
    }
}
