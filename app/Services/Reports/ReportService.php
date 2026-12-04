<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;

interface ReportService
{
    public function title(): string;

    /**
     * @return array<string, string>
     */
    public function columns(): array;

    public function query(): Builder;

    /**
     * @return array<string, mixed>
     */
    public function summary(): array;
}
