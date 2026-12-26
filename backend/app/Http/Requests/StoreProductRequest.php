<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:products,slug'],
            'description' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],

            'prices' => ['required', 'array', 'min:1'],
            'prices.*.amount' => ['required', 'integer', 'min:1'],
            'prices.*.currency' => ['required', 'string', 'size:3', 'uppercase', 'alpha:ascii'],
            'prices.*.billing_interval' => [
                'required',
                Rule::in(['one_time', 'monthly', 'yearly']),
            ],
            'prices.*.interval_count' => ['sometimes', 'integer', 'min:1', 'max:120'],
        ];
    }
}
