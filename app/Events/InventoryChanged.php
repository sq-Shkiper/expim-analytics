<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Изменились поступления или продажи товара. На это событие подписываются модули,
 * которым нужны актуальные остатки и себестоимость (FIFO, в будущем - склад, закупки, уведомления).
 */
class InventoryChanged
{
    use Dispatchable;

    public function __construct(public readonly int $productId)
    {
    }
}
