<?php

namespace App\Exports\Reports;

use App\Services\Reports\ReportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SummarySheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(private readonly ReportService $report) {}

    public function array(): array
    {
        $rows = [['Metric', 'Value']];
        foreach ($this->report->summary() as $key => $value) {
            if ($key === 'status_breakdown') {
                foreach ($value as $status) {
                    $rows[] = ["Status: {$status['status']} orders", $status['order_count']];
                    $rows[] = [
                        "Status: {$status['status']} grand total",
                        config('shop.currency_symbol', '₱').' '.number_format((float) $status['grand_total'], 2),
                    ];
                }

                continue;
            }
            if ($key === 'period_breakdown') {
                foreach ($value as $period) {
                    $rows[] = ["{$period['period']} orders", $period['order_count']];
                    $rows[] = [
                        "{$period['period']} grand total",
                        config('shop.currency_symbol', '₱').' '.number_format((float) $period['grand_total'], 2),
                    ];
                }

                continue;
            }
            $moneyKeys = [
                'total_subtotal', 'total_shipping', 'total_tax', 'grand_total', 'average_order_value',
                'revenue', 'total_stock_value', 'total_revenue', 'average_spend',
            ];
            $displayValue = in_array($key, $moneyKeys, true)
                ? config('shop.currency_symbol', '₱').' '.number_format((float) $value, 2)
                : (is_numeric($value) ? (float) $value : $value);
            $rows[] = [str_replace('_', ' ', ucfirst($key)), $displayValue];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return 'Summary';
    }
}
