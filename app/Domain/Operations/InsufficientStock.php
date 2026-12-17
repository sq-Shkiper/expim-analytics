<?php

namespace App\Domain\Operations;

class InsufficientStock extends InvalidOperation
{
    public function __construct(public readonly int $missing)
    {
        parent::__construct("Не хватает остатка: {$missing} шт. После этого изменения эта или более поздние продажи остались бы без себестоимости.");
    }
}
