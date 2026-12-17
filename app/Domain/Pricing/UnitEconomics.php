<?php

namespace App\Domain\Pricing;

final class UnitEconomics
{
    public function __construct(
        public readonly int $price,
        public readonly int $commission,
        public readonly int $advertising,
        public readonly int $logistics,
        public readonly int $other,
        public readonly int $cost,
    ) {
    }

    public function expenses(): int
    {
        return $this->commission + $this->advertising + $this->logistics + $this->other;
    }

    public function profit(): int
    {
        return $this->price - $this->cost - $this->expenses();
    }

    public function margin(): ?float
    {
        return $this->price > 0 ? $this->profit() / $this->price * 100 : null;
    }
}
