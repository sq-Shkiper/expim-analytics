<?php

namespace App\Domain\Fifo;

final class Allocation
{
    public function __construct(
        public readonly int $outflowId,
        public readonly ?int $batchId,
        public readonly int $quantity,
        public readonly int $unitCost,
    ) {
    }

    public function totalCost(): int
    {
        return $this->quantity * $this->unitCost;
    }

    public function isShortage(): bool
    {
        return $this->batchId === null;
    }
}
