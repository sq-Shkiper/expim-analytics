<?php

namespace App\Domain\Reports;

use Illuminate\Support\Collection;

final class ProfitRow
{
    public const MONEY_FIELDS = ['revenue', 'returns_amount', 'cogs', 'commission', 'logistics', 'advertising', 'other'];

    public ?int $product_id = null;
    public ?string $product_name = null;
    public ?int $marketplace_id = null;
    public ?string $marketplace_name = null;
    public int $units = 0;
    public int $returned_units = 0;
    public int $revenue = 0;
    public int $returns_amount = 0;
    public int $cogs = 0;
    public int $commission = 0;
    public int $logistics = 0;
    public int $advertising = 0;
    public int $other = 0;
    public int $shortage_units = 0;

    public static function fromDb(object $row): self
    {
        $self = new self();

        foreach (get_object_vars($row) as $field => $value) {
            $self->{$field} = in_array($field, ['product_name', 'marketplace_name'], true) ? $value : (int) $value;
        }

        return $self;
    }

    /**
     * @param  Collection<int, self>  $rows
     */
    public static function sum(Collection $rows, array $keys = []): self
    {
        $self = new self();

        foreach ([...self::MONEY_FIELDS, 'units', 'returned_units', 'shortage_units'] as $field) {
            $self->{$field} = (int) $rows->sum($field);
        }

        foreach ($keys as $field => $value) {
            $self->{$field} = $value;
        }

        return $self;
    }

    public function grossRevenue(): int
    {
        return $this->revenue + $this->returns_amount;
    }

    public function expenses(): int
    {
        return $this->commission + $this->logistics + $this->advertising + $this->other;
    }

    public function profit(): int
    {
        return $this->revenue - $this->cogs - $this->expenses();
    }

    public function margin(): ?float
    {
        return $this->revenue > 0 ? $this->profit() / $this->revenue * 100 : null;
    }
}
