<?php

namespace App\Enums;

enum ScanTask: string
{
    case Arrival = 'arrival';
    case Consumption = 'consumption';

    public function label(): string
    {
        return match ($this) {
            self::Arrival => 'Kedatangan',
            self::Consumption => 'Konsumsi',
        };
    }
}
