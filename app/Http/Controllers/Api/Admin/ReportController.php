<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exports\Reports\CustomerReportExport;
use App\Exports\Reports\InventoryReportExport;
use App\Exports\Reports\ProductReportExport;
use App\Exports\Reports\SalesReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportRequest;
use App\Services\Reports\CustomerReportService;
use App\Services\Reports\InventoryReportService;
use App\Services\Reports\ProductReportService;
use App\Services\Reports\ReportService;
use App\Services\Reports\SalesReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    /**
     * @return array{ReportService, class-string}
     */
    private function resolveReport(string $type, array $filters): array
    {
        return match ($type) {
            'sales' => [new SalesReportService($filters), SalesReportExport::class],
            'product' => [new ProductReportService($filters), ProductReportExport::class],
            'inventory' => [new InventoryReportService($filters), InventoryReportExport::class],
            'customer' => [new CustomerReportService($filters), CustomerReportExport::class],
        };
    }

    public function index(ReportRequest $request, string $type): JsonResponse
    {
        [$report] = $this->resolveReport($type, $request->validated());
        $paginator = $report->query()->paginate($request->integer('per_page', 15))->withQueryString();

        return response()->json([
            'title' => $report->title(),
            'columns' => $report->columns(),
            'summary' => $this->normalizeSummary($report->summary()),
            'data' => array_map(fn (object $row): array => $this->normalizeRow((array) $row), $paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function export(ReportRequest $request, string $type): mixed
    {
        $filters = $request->validated();
        $format = $filters['format'] ?? null;
        abort_unless(in_array($format, ['pdf', 'xlsx'], true), 422, 'Choose pdf or xlsx as the export format.');

        [$report, $exportClass] = $this->resolveReport($type, $filters);
        $today = now()->toDateString();
        $from = $filters['date_from'] ?? $today;
        $to = $filters['date_to'] ?? $today;
        $filename = "{$type}-report_{$from}_to_{$to}.{$format}";

        if ($format === 'xlsx') {
            return Excel::download(new $exportClass($report), $filename);
        }

        $totalRows = (clone $report->query())->count();
        $rows = (clone $report->query())->limit(500)->get();
        $pdf = Pdf::loadView('reports.pdf', [
            'title' => $report->title(),
            'columns' => $report->columns(),
            'rows' => $rows,
            'summary' => $report->summary(),
            'filters' => collect($filters)->except(['format', 'page', 'per_page'])->all(),
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
            'truncated' => $totalRows > 500,
            'totalRows' => $totalRows,
        ])->setPaper('a4', 'landscape')->setOption('isPhpEnabled', true);

        return $pdf->download($filename);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function normalizeSummary(array $summary): array
    {
        foreach (['status_breakdown', 'period_breakdown'] as $key) {
            if (isset($summary[$key])) {
                $summary[$key] = array_map(fn (array $row): array => $this->normalizeRow($row), $summary[$key]);
            }
        }

        return $this->normalizeRow($summary);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $money = [
            'subtotal', 'shipping_fee', 'tax', 'grand_total', 'total_subtotal', 'total_shipping',
            'total_tax', 'average_order_value', 'price', 'sale_price', 'revenue', 'total_spent',
            'total_stock_value', 'total_revenue', 'average_spend',
        ];
        $integers = [
            'id', 'order_count', 'product_count', 'units_sold', 'stock', 'threshold',
            'reviews_count', 'total_orders', 'total_customers', 'customers_with_orders',
            'total_units', 'low_stock_count', 'out_of_stock_count', 'count',
        ];
        foreach ($row as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            if ($value !== null && in_array($key, $money, true)) {
                $row[$key] = (float) $value;
            } elseif ($value !== null && in_array($key, $integers, true)) {
                $row[$key] = (int) $value;
            } elseif ($key === 'average_rating' && $value !== null) {
                $row[$key] = (float) $value;
            }
        }

        return $row;
    }
}
