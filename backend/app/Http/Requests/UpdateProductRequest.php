<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    public function rules(): array
    {
        $productId = $this->route('product')?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('products', 'slug')->ignore($productId),
            ],
            'description' => ['sometimes', 'nullable', 'string'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],

            'prices' => ['sometimes', 'array', 'min:1'],
            'prices.*.amount' => ['required_with:prices', 'integer', 'min:1'],
            'prices.*.currency' => ['required_with:prices', 'string', 'size:3', 'uppercase', 'alpha:ascii'],
            'prices.*.billing_interval' => [
                'required_with:prices',
                Rule::in(['one_time', 'monthly', 'yearly']),
            ],
            'prices.*.interval_count' => [
                'sometimes',
                'integer',
                'min:1',
                'max:120',
            ],
        ];
    }
}
