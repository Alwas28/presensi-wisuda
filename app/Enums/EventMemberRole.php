<?php

namespace App\Enums;

enum EventMemberRole: string
{
    case Admin = 'admin';
    case Officer = 'officer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin Event',
            self::Officer => 'Petugas',
        };
    }
}
