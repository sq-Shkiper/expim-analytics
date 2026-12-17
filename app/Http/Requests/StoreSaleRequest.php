<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSaleRequest extends FormRequest
{
    protected $errorBag = 'sale';

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'marketplace_id' => ['required', 'exists:marketplaces,id'],
            'date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_price' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'expenses' => ['array'],
            'expenses.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'product_id' => 'товар', 'marketplace_id' => 'площадка', 'date' => 'дата',
            'quantity' => 'количество', 'unit_price' => 'цена', 'expenses.*' => 'расход',
        ];
    }
}
