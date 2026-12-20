<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case EventAdmin = 'event_admin';
    case Officer = 'officer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::EventAdmin => 'Admin Event',
            self::Officer => 'Petugas Check-in',
        };
    }
}
