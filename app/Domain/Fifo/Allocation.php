<?php

namespace App\Domain\Fifo;

/**
 * Списание партии продажей, а при restockId - возврат единиц в партию.
 */
final class Allocation
{
    public function __construct(
        public readonly int $outflowId,
        public readonly ?int $batchId,
        public readonly int $quantity,
        public readonly int $unitCost,
        public readonly ?int $restockId = null,
    ) {
    }

    public function totalCost(): int
    {
        return $this->quantity * $this->unitCost;
    }

    public function isShortage(): bool
    {
        return $this->batchId === null && $this->restockId === null;
    }

    public function isRestock(): bool
    {
        return $this->restockId !== null;
    }
}
