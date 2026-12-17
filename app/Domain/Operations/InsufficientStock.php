<?php

namespace App\Domain\Operations;

use RuntimeException;

class InsufficientStock extends RuntimeException
{
    public function __construct(public readonly int $missing)
    {
        parent::__construct("Не хватает остатка: {$missing} шт. Продажа задним числом оставила бы без себестоимости эту или более поздние продажи.");
    }
}
