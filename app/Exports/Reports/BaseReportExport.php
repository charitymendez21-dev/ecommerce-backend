<?php

namespace App\Exports\Reports;

use App\Services\Reports\ReportService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

abstract class BaseReportExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithMapping, WithMultipleSheets, WithStyles, WithTitle
{
    public function __construct(protected readonly ReportService $report) {}

    public function query()
    {
        return $this->report->query();
    }

    public function headings(): array
    {
        return array_values($this->report->columns());
    }

    public function map($row): array
    {
        return array_map(function (string $key) use ($row): mixed {
            $value = $row->{$key} ?? null;
            if ($value !== null && in_array($key, ['created_at', 'registered_at', 'last_order_at', 'last_stock_change'], true)) {
                return Date::dateTimeToExcel(Carbon::parse($value));
            }

            return $value;
        }, array_keys($this->report->columns()));
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach (array_keys($this->report->columns()) as $index => $key) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            if (in_array($key, [
                'subtotal', 'shipping_fee', 'tax', 'grand_total', 'price', 'sale_price',
                'revenue', 'total_spent',
            ], true)) {
                $currencySymbol = (string) config('shop.currency_symbol', '₱');
                $formats[$letter] = '"'.$currencySymbol.'" #,##0.00';
            } elseif (in_array($key, ['created_at', 'registered_at', 'last_order_at', 'last_stock_change'], true)) {
                $formats[$letter] = 'yyyy-mm-dd hh:mm';
            } elseif ($key === 'average_rating') {
                $formats[$letter] = '0.00';
            }
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function sheets(): array
    {
        return [$this, new SummarySheet($this->report)];
    }

    public function title(): string
    {
        return 'Report Data';
    }
}
