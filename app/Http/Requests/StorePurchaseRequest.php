<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    protected $errorBag = 'purchase';

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'document' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function attributes(): array
    {
        return ['product_id' => 'товар', 'date' => 'дата', 'quantity' => 'количество', 'unit_cost' => 'цена закупки'];
    }
}
