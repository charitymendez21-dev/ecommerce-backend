<?php

namespace App\Http\Requests\Admin;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['sometimes', 'nullable', Rule::in(['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'active', 'inactive'])],
            'group_by' => ['sometimes', Rule::in(['day', 'month'])],
            'category' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'brand' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'low_stock_only' => ['sometimes', 'boolean'],
            'out_of_stock_only' => ['sometimes', 'boolean'],
            'date_scope' => ['sometimes', Rule::in(['registered', 'orders'])],
            'min_orders' => ['sometimes', 'integer', 'min:0'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'format' => ['sometimes', Rule::in(['pdf', 'xlsx'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $from = $this->input('date_from');
            $to = $this->input('date_to');
            if (
                $from && $to
                && ! $validator->errors()->has('date_from')
                && ! $validator->errors()->has('date_to')
                && Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366
            ) {
                $validator->errors()->add('date_to', 'Date ranges may not exceed 366 days.');
            }

            if ($this->input('low_stock_only') && $this->input('out_of_stock_only')) {
                $validator->errors()->add('out_of_stock_only', 'Low-stock and out-of-stock filters cannot be combined.');
            }
        });
    }
}
