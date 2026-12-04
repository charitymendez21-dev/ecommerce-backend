<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CustomerReportService extends AbstractReportService
{
    public function title(): string
    {
        return 'Customer Report';
    }

    public function columns(): array
    {
        return [
            'name' => 'Name',
            'email' => 'Email',
            'registered_at' => 'Registered Date',
            'total_orders' => 'Total Orders',
            'total_spent' => 'Total Spent',
            'last_order_at' => 'Last Order Date',
        ];
    }

    private function customerOrders(): Builder
    {
        $query = DB::table('orders')->whereIn('status', $this->revenueStatuses());
        if (($this->filters['date_scope'] ?? 'registered') === 'orders') {
            $this->applyDateRange($query, 'created_at');
        }

        return $query;
    }

    public function query(): Builder
    {
        $orders = $this->customerOrders();
        $query = DB::table('users')
            ->where('users.role', 'customer')
            ->whereNull('users.deleted_at')
            ->select(['users.id', 'users.name', 'users.email', 'users.created_at as registered_at'])
            ->selectSub((clone $orders)->selectRaw('COUNT(*)')->whereColumn('orders.user_id', 'users.id'), 'total_orders')
            ->selectSub((clone $orders)->selectRaw('COALESCE(SUM(grand_total), 0)')->whereColumn('orders.user_id', 'users.id'), 'total_spent')
            ->selectSub((clone $orders)->selectRaw('MAX(created_at)')->whereColumn('orders.user_id', 'users.id'), 'last_order_at');

        if (($this->filters['date_scope'] ?? 'registered') === 'registered') {
            $this->applyDateRange($query, 'users.created_at');
        } elseif (! empty($this->filters['date_from']) || ! empty($this->filters['date_to'])) {
            $query->whereExists(function (Builder $subquery) use ($orders): void {
                $subquery->fromSub(clone $orders, 'customer_orders')
                    ->whereColumn('customer_orders.user_id', 'users.id');
            });
        }

        if (isset($this->filters['min_orders'])) {
            $query->whereIn(
                'users.id',
                (clone $orders)->select('user_id')->groupBy('user_id')
                    ->havingRaw('COUNT(*) >= ?', [(int) $this->filters['min_orders']]),
            );
        }

        return $query->orderBy('users.name')->orderBy('users.id');
    }

    public function summary(): array
    {
        return $this->aggregate(
            $this->query(),
            'COUNT(*) as total_customers, '
            .'SUM(CASE WHEN total_orders > 0 THEN 1 ELSE 0 END) as customers_with_orders, '
            .'COALESCE(SUM(total_spent), 0) as total_revenue, '
            .'COALESCE(SUM(total_spent) / NULLIF(SUM(CASE WHEN total_orders > 0 THEN 1 ELSE 0 END), 0), 0) as average_spend',
        );
    }
}
