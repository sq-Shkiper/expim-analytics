<?php

namespace App\Domain\Pricing;

/**
 * Значение ставки и откуда оно взято - показывается рядом с полем, чтобы было понятно, что править.
 */
final class Rate
{
    public function __construct(
        public readonly float|int $value,
        public readonly string $source,
    ) {
    }
}
