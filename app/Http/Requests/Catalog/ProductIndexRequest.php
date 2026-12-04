<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProductIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand' => ['sometimes', 'nullable', 'string', 'regex:/^\d+(,\d+)*$/'],
            'min_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'max_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'rating' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:5'],
            'in_stock' => ['sometimes', 'nullable', 'boolean'],
            'sort' => ['sometimes', 'in:newest,price_asc,price_desc,best_selling,highest_rating'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    $this->filled('min_price')
                    && $this->filled('max_price')
                    && (float) $this->input('min_price') > (float) $this->input('max_price')
                ) {
                    $validator->errors()->add('max_price', 'The maximum price must be at least the minimum price.');
                }
            },
        ];
    }
}
