<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'gateway' => [
                'required',
                'string',
                Rule::in(['stripe', 'razorpay']),
            ],

            'payment_method' => [
                'nullable',
                'string',
                Rule::in([
                    'card',
                    'upi',
                    'netbanking',
                    'wallet',
                ]),
            ],
        ];
    }
}
