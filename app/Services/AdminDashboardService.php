<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\PublicImageUrl;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function build(int $months): array
    {
        $now = now();
        $today = $now->copy()->startOfDay();
        $dayEnd = $today->copy()->endOfDay();
        $monthStart = $now->copy()->startOfMonth();
        $statuses = config('shop.reports.revenue_statuses', []);

        $widgets = [
            'total_users' => User::query()->where('role', 'customer')->count(),
            'total_products' => Product::query()->count(),
            'total_orders' => Order::query()->count(),
            'sales_today' => $this->salesBetween($today, $dayEnd, $statuses),
            'sales_this_month' => $this->salesBetween($monthStart, $dayEnd, $statuses),
            'low_stock_count' => Product::query()->where('status', 'active')
                ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')->count(),
            'pending_orders_count' => Order::query()->where('status', 'pending')->count(),
        ];

        $lowStock = DB::table('products')
            ->whereNull('products.deleted_at')
            ->where('products.status', 'active')
            ->whereColumn('products.stock_quantity', '<=', 'products.low_stock_threshold')
            ->orderBy('products.stock_quantity')
            ->orderBy('products.id')
            ->limit(10)
            ->select([
                'products.id',
                'products.name',
                'products.sku',
                'products.stock_quantity as stock',
                'products.low_stock_threshold as threshold',
            ])
            ->selectSub(
                DB::table('product_images')->select('image_path')
                    ->whereColumn('product_images.product_id', 'products.id')
                    ->where('is_primary', true)
                    ->orderBy('id')
                    ->limit(1),
                'thumbnail_path',
            )
            ->get()
            ->map(fn ($product): array => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'stock' => (int) $product->stock,
                'threshold' => (int) $product->threshold,
                'thumbnail' => PublicImageUrl::fromPath($product->thumbnail_path),
            ])->all();

        $firstMonth = $now->copy()->startOfMonth()->subMonths($months - 1);
        $driver = DB::connection()->getDriverName();
        $monthExpression = $driver === 'sqlite'
            ? "strftime('%Y-%m', orders.created_at)"
            : "DATE_FORMAT(orders.created_at, '%Y-%m')";

        $salesByMonth = DB::table('orders')
            ->whereIn('status', $statuses)
            ->where('created_at', '>=', $firstMonth)
            ->where('created_at', '<=', $dayEnd)
            ->selectRaw("{$monthExpression} as month, SUM(grand_total) as total")
            ->groupByRaw($monthExpression)
            ->pluck('total', 'month');

        $ordersByMonth = DB::table('orders')
            ->where('created_at', '>=', $firstMonth)
            ->where('created_at', '<=', $dayEnd)
            ->selectRaw("{$monthExpression} as month, COUNT(*) as total")
            ->groupByRaw($monthExpression)
            ->pluck('total', 'month');

        $monthlySales = [];
        $ordersPerMonth = [];
        for ($month = $firstMonth->copy(); $month <= $now; $month->addMonth()) {
            $label = $month->format('Y-m');
            $monthlySales[] = ['label' => $label, 'total' => (float) ($salesByMonth[$label] ?? 0)];
            $ordersPerMonth[] = ['label' => $label, 'count' => (int) ($ordersByMonth[$label] ?? 0)];
        }

        $topProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('orders.status', $statuses)
            ->groupBy('order_items.product_id', 'products.name', 'order_items.product_name')
            ->orderByRaw('SUM(order_items.quantity) DESC')
            ->orderByRaw('SUM(COALESCE(order_items.line_total, order_items.unit_price * order_items.quantity)) DESC')
            ->orderBy('order_items.product_id')
            ->limit(5)
            ->get([
                'order_items.product_id as id',
                DB::raw('COALESCE(products.name, order_items.product_name) as name'),
                DB::raw('SUM(order_items.quantity) as quantity'),
                DB::raw('SUM(COALESCE(order_items.line_total, order_items.unit_price * order_items.quantity)) as revenue'),
            ])
            ->map(fn ($product): array => [
                'id' => (int) $product->id,
                'name' => $product->name,
                'quantity' => (int) $product->quantity,
                'revenue' => (float) $product->revenue,
            ])->all();

        $recentOrders = Order::query()->with('user:id,name')
            ->where('created_at', '<=', $now)
            ->latest('created_at')->limit(5)->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer' => $order->user?->name,
                'status' => $order->status,
                'grand_total' => (float) $order->grand_total,
                'created_at' => $order->created_at?->toIso8601String(),
            ])->all();

        return [
            'generated_at' => now()->toIso8601String(),
            'widgets' => $widgets,
            'low_stock_products' => $lowStock,
            'monthly_sales' => $monthlySales,
            'orders_per_month' => $ordersPerMonth,
            'top_products' => $topProducts,
            'recent_orders' => $recentOrders,
        ];
    }

    /**
     * @param  list<string>  $statuses
     */
    private function salesBetween(Carbon $from, Carbon $to, array $statuses): float
    {
        return (float) Order::query()->whereIn('status', $statuses)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<=', $to)
            ->sum('grand_total');
    }
}
