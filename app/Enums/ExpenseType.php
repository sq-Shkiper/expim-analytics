<?php

namespace App\Enums;

enum ExpenseType: string
{
    case Commission = 'commission';
    case Logistics = 'logistics';
    case Advertising = 'advertising';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Commission => 'Комиссия',
            self::Logistics => 'Логистика',
            self::Advertising => 'Реклама',
            self::Other => 'Прочее',
        };
    }
}
