<?php

namespace App\Enums;

enum PresenceStatus: string
{
    case NotArrived = 'not_arrived';
    case Inside = 'inside';
    case Outside = 'outside';

    public function label(): string
    {
        return match ($this) {
            self::NotArrived => 'Belum hadir',
            self::Inside => 'Di dalam',
            self::Outside => 'Izin keluar',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::NotArrived => 'bg-slate-100 text-slate-700',
            self::Inside => 'bg-emerald-100 text-emerald-800',
            self::Outside => 'bg-amber-100 text-amber-800',
        };
    }
}
