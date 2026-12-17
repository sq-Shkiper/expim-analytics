<?php

namespace App\Domain\Fifo;

final class Outflow
{
    public function __construct(
        public readonly int $id,
        public readonly string $date,
        public readonly int $quantity,
    ) {
    }
}
