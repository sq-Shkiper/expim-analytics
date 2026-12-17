<?php

namespace App\Domain\Fifo;

final class Batch
{
    public function __construct(
        public readonly int $id,
        public readonly string $date,
        public readonly int $quantity,
        public readonly int $unitCost,
    ) {
    }
}
