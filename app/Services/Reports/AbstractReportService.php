<?php

namespace App\Services\Reports;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

abstract class AbstractReportService implements ReportService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected readonly array $filters) {}

    /**
     * @return list<string>
     */
    protected function revenueStatuses(): array
    {
        return config('shop.reports.revenue_statuses', []);
    }

    protected function applyDateRange(Builder $query, string $column): void
    {
        if (! empty($this->filters['date_from'])) {
            $query->where($column, '>=', Carbon::parse($this->filters['date_from'], config('app.timezone'))->startOfDay());
        }
        if (! empty($this->filters['date_to'])) {
            $query->where($column, '<=', Carbon::parse($this->filters['date_to'], config('app.timezone'))->endOfDay());
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function aggregate(Builder $query, string $select, array $extra = []): array
    {
        $row = DB::query()->fromSub(clone $query, 'report_rows')->selectRaw($select)->first();

        return [...(array) $row, ...$extra];
    }
}
