<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');
        $productId = $product?->getKey();

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($productId)],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')],
            'description' => ['nullable', 'string', 'max:20000'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0.01', 'lt:price'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'is_featured' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'inventory_reason' => ['nullable', 'string', 'max:255'],
            'images' => ['sometimes', 'array', 'max:6'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_sort_orders' => ['sometimes', 'array', 'max:6'],
            'image_sort_orders.*' => ['integer', 'min:0'],
            'primary_image_index' => ['nullable', 'integer', 'min:0', 'max:5'],
            'primary_image_id' => [
                'nullable',
                'integer',
                Rule::exists('product_images', 'id')->where('product_id', $productId),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Product|null $product */
                $product = $this->route('product');
                $newStock = $this->input('stock_quantity');

                if (
                    $product !== null
                    && is_numeric($newStock)
                    && (int) $newStock !== (int) $product->stock_quantity
                    && ! $this->filled('inventory_reason')
                ) {
                    $validator->errors()->add('inventory_reason', 'A reason is required when changing stock.');
                }

                $uploads = $this->file('images', []);
                if ($product !== null && is_array($uploads)) {
                    $existingImages = $product->images()->count();

                    if ($existingImages + count($uploads) > 6) {
                        $validator->errors()->add('images', 'A product may have no more than 6 images.');
                    }
                }

                if (
                    $this->filled('primary_image_index')
                    && (! is_array($uploads) || (int) $this->input('primary_image_index') >= count($uploads))
                ) {
                    $validator->errors()->add('primary_image_index', 'Choose one of the uploaded images as primary.');
                }

                if ($this->filled('primary_image_index') && $this->filled('primary_image_id')) {
                    $validator->errors()->add('primary_image_id', 'Choose an existing or a new primary image, not both.');
                }
            },
        ];
    }
}
