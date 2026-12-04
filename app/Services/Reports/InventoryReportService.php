<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class InventoryReportService extends AbstractReportService
{
    public function title(): string
    {
        return 'Inventory Report';
    }

    public function columns(): array
    {
        return [
            'name' => 'Name',
            'sku' => 'SKU',
            'category' => 'Category',
            'stock' => 'Stock',
            'threshold' => 'Threshold',
            'status_flag' => 'Status',
            'last_stock_change' => 'Last Stock Change',
        ];
    }

    public function query(): Builder
    {
        $query = DB::table('products')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->whereNull('products.deleted_at')
            ->when($this->filters['category'] ?? null, fn (Builder $builder, int $id) => $builder->where('products.category_id', $id))
            ->when($this->filters['brand'] ?? null, fn (Builder $builder, int $id) => $builder->where('products.brand_id', $id))
            ->select([
                'products.id',
                'products.name',
                'products.sku',
                'categories.name as category',
                'products.stock_quantity as stock',
                'products.low_stock_threshold as threshold',
                'products.price',
            ])
            ->selectRaw(
                'CASE WHEN products.stock_quantity = 0 THEN ? '
                .'WHEN products.status = ? AND products.stock_quantity <= products.low_stock_threshold THEN ? ELSE ? END as status_flag',
                ['Out', 'active', 'Low', 'OK'],
            )
            ->selectSub(
                DB::table('inventory_logs')->selectRaw('MAX(created_at)')
                    ->whereColumn('inventory_logs.product_id', 'products.id'),
                'last_stock_change',
            );

        return $query
            ->when(($this->filters['low_stock_only'] ?? false), fn (Builder $builder) => $builder
                ->where('products.status', 'active')
                ->where('products.stock_quantity', '>', 0)
                ->whereColumn('products.stock_quantity', '<=', 'products.low_stock_threshold'))
            ->when(($this->filters['out_of_stock_only'] ?? false), fn (Builder $builder) => $builder->where('products.stock_quantity', 0))
            ->orderBy('products.name');
    }

    public function summary(): array
    {
        $summary = $this->aggregate(
            $this->query(),
            'COUNT(*) as product_count, COALESCE(SUM(stock), 0) as total_units, '
            .'COALESCE(SUM(stock * price), 0) as total_stock_value, '
            ."SUM(CASE WHEN status_flag = 'Low' THEN 1 ELSE 0 END) as low_stock_count, "
            ."SUM(CASE WHEN status_flag = 'Out' THEN 1 ELSE 0 END) as out_of_stock_count",
        );

        return $summary;
    }
}
