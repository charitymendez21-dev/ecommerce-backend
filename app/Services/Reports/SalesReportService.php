<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SalesReportService extends AbstractReportService
{
    public function title(): string
    {
        return 'Sales Report';
    }

    public function columns(): array
    {
        return [
            'order_number' => 'Order Number',
            'created_at' => 'Date',
            'customer' => 'Customer',
            'status' => 'Status',
            'payment_method' => 'Payment Method',
            'subtotal' => 'Subtotal',
            'shipping_fee' => 'Shipping',
            'tax' => 'Tax',
            'grand_total' => 'Grand Total',
        ];
    }

    public function query(): Builder
    {
        $query = DB::table('orders')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->whereIn('orders.status', $this->revenueStatuses())
            ->when($this->filters['status'] ?? null, fn (Builder $builder, string $status) => $builder->where('orders.status', $status));

        $this->applyDateRange($query, 'orders.created_at');

        return $query->select([
            'orders.id',
            'orders.order_number',
            'orders.created_at',
            DB::raw("COALESCE(users.name, 'Deleted customer') as customer"),
            'orders.status',
            'orders.payment_method',
            'orders.subtotal',
            'orders.shipping_fee',
            'orders.tax',
            'orders.grand_total',
        ])->orderByDesc('orders.created_at')->orderByDesc('orders.id');
    }

    public function summary(): array
    {
        $query = $this->query();
        $driver = DB::connection()->getDriverName();
        $groupBy = $this->filters['group_by'] ?? 'day';
        $periodExpression = $groupBy === 'month'
            ? ($driver === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')")
            : ($driver === 'sqlite' ? 'DATE(created_at)' : 'DATE(created_at)');
        $summary = $this->aggregate(
            $query,
            'COUNT(*) as order_count, COALESCE(SUM(subtotal), 0) as total_subtotal, '
            .'COALESCE(SUM(shipping_fee), 0) as total_shipping, COALESCE(SUM(tax), 0) as total_tax, '
            .'COALESCE(SUM(grand_total), 0) as grand_total, COALESCE(AVG(grand_total), 0) as average_order_value',
        );
        $summary['status_breakdown'] = DB::query()->fromSub(clone $query, 'report_rows')
            ->selectRaw('status, COUNT(*) as order_count, COALESCE(SUM(grand_total), 0) as grand_total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(fn ($row): array => [
                'status' => $row->status,
                'order_count' => (int) $row->order_count,
                'grand_total' => (float) $row->grand_total,
            ])->all();
        $summary['period_breakdown'] = DB::query()->fromSub(clone $query, 'report_rows')
            ->selectRaw("{$periodExpression} as period, COUNT(*) as order_count, COALESCE(SUM(grand_total), 0) as grand_total")
            ->groupByRaw($periodExpression)
            ->orderBy('period')
            ->get()
            ->map(fn ($row): array => [
                'period' => $row->period,
                'order_count' => (int) $row->order_count,
                'grand_total' => (float) $row->grand_total,
            ])->all();

        return $summary;
    }
}
