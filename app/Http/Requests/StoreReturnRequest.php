<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReturnRequest extends FormRequest
{
    public const CONDITIONS = [
        'restock' => 'Вернулся на склад',
        'defect' => 'Брак, списание',
        'lost' => 'Утерян',
    ];

    protected $errorBag = 'return';

    public function rules(): array
    {
        return [
            'sale_id' => ['required', 'exists:sales,id'],
            'date' => ['required', 'date'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'condition' => ['required', Rule::in(array_keys(self::CONDITIONS))],
            'logistics' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'reason' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return ['sale_id' => 'продажа', 'date' => 'дата', 'quantity' => 'количество', 'condition' => 'состояние'];
    }

    public function restocked(): bool
    {
        return $this->input('condition') === 'restock';
    }

    /**
     * Для брака и утери причина нужна в отчётах, поэтому состояние дописывается к комментарию.
     */
    public function reasonText(): ?string
    {
        $comment = trim((string) $this->input('reason'));
        $condition = $this->input('condition');

        if ($condition === 'restock') {
            return $comment !== '' ? $comment : null;
        }

        $label = self::CONDITIONS[$condition] ?? null;

        return $comment !== '' && ! str_starts_with($comment, (string) $label) ? "{$label}: {$comment}" : ($comment ?: $label);
    }
}
