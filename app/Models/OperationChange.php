<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['entity', 'entity_id', 'product_id', 'action', 'before', 'after', 'reason'];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function entityLabel(): string
    {
        return match ($this->entity) {
            'purchase' => 'Поступление',
            'sale' => 'Продажа',
            'return' => 'Возврат',
            default => $this->entity,
        };
    }

    public function actionLabel(): string
    {
        return $this->action === 'deleted' ? 'удалено' : 'изменено';
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}> поле => [было, стало]
     */
    public function diff(): array
    {
        $before = $this->before ?? [];
        $after = $this->after ?? [];
        $diff = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $diff[$field] = [$before[$field] ?? null, $after[$field] ?? null];
            }
        }

        return $diff;
    }
}
