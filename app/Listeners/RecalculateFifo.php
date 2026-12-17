<?php

namespace App\Listeners;

use App\Domain\Fifo\FifoRecalculator;
use App\Events\InventoryChanged;

class RecalculateFifo
{
    public function __construct(private readonly FifoRecalculator $recalculator)
    {
    }

    public function handle(InventoryChanged $event): void
    {
        $this->recalculator->recalculate($event->productId);
    }
}
