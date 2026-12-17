<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class Period
{
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $preset = 'custom',
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $today = CarbonImmutable::today();
        $preset = $request->query('period', $request->hasAny(['from', 'to']) ? 'custom' : 'month');

        return match ($preset) {
            'month' => new self($today->startOfMonth(), $today->endOfMonth(), 'month'),
            'prev_month' => new self($today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth(), 'prev_month'),
            'all' => new self(CarbonImmutable::create(2000), CarbonImmutable::create(2100), 'all'),
            default => new self(
                self::parse($request->query('from'), $today->startOfMonth()),
                self::parse($request->query('to'), $today),
            ),
        };
    }

    public function fromDate(): string
    {
        return $this->from->toDateString();
    }

    public function toDate(): string
    {
        return $this->to->toDateString();
    }

    public function untilDate(): string
    {
        return $this->to->addDay()->toDateString();
    }

    public function query(): array
    {
        return $this->preset === 'custom'
            ? ['from' => $this->fromDate(), 'to' => $this->toDate()]
            : ['period' => $this->preset];
    }

    public function label(): string
    {
        return match ($this->preset) {
            'month' => 'Текущий месяц',
            'prev_month' => 'Прошлый месяц',
            'all' => 'Всё время',
            default => $this->from->format('d.m.Y').' - '.$this->to->format('d.m.Y'),
        };
    }

    private static function parse(?string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        try {
            return $value ? CarbonImmutable::parse($value) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
