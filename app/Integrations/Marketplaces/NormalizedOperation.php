<?php

namespace App\Integrations\Marketplaces;

use App\Enums\ExpenseType;

final class NormalizedOperation
{
    private function __construct(
        public readonly string $kind,
        public readonly string $externalId,
        public readonly string $date,
        public readonly string $productExternalId,
        public readonly int $quantity = 0,
        public readonly int $amount = 0,
        public readonly ?ExpenseType $expenseType = null,
        public readonly ?string $saleExternalId = null,
    ) {
    }

    public static function sale(string $externalId, string $date, string $productExternalId, int $quantity, int $unitPrice): self
    {
        return new self('sale', $externalId, $date, $productExternalId, $quantity, $unitPrice);
    }

    public static function expense(
        string $externalId,
        string $date,
        string $productExternalId,
        ExpenseType $type,
        int $amount,
        ?string $saleExternalId = null,
    ): self {
        return new self('expense', $externalId, $date, $productExternalId, 0, $amount, $type, $saleExternalId);
    }

    public function isSale(): bool
    {
        return $this->kind === 'sale';
    }
}
