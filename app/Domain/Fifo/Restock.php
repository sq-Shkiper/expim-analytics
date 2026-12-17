<?php

namespace App\Domain\Fifo;

/**
 * Возврат годного товара на склад по конкретной продаже.
 */
final class Restock
{
    public function __construct(
        public readonly int $id,
        public readonly string $date,
        public readonly int $outflowId,
        public readonly int $quantity,
    ) {
    }
}
