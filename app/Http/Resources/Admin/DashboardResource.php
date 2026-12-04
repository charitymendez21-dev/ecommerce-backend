<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'generated_at' => $this->resource['generated_at'],
            'widgets' => $this->resource['widgets'],
            'low_stock_products' => $this->resource['low_stock_products'],
            'monthly_sales' => $this->resource['monthly_sales'],
            'orders_per_month' => $this->resource['orders_per_month'],
            'top_products' => $this->resource['top_products'],
            'recent_orders' => $this->resource['recent_orders'],
            'revenue_note' => 'Sales include pending orders and exclude cancelled orders.',
        ];
    }
}
