<?php

namespace App\Enums;

enum ScanResult: string
{
    case Valid = 'valid';
    case SelectAttendees = 'select_attendees';
    case AlreadyInside = 'already_inside';
    case NotInside = 'not_inside';
    case ReentryNotAllowed = 'reentry_not_allowed';
    case InvalidToken = 'invalid_token';
    case WrongEvent = 'wrong_event';
    case EventInactive = 'event_inactive';
    case Expired = 'expired';
    case Revoked = 'revoked';
    case QuotaExceeded = 'quota_exceeded';
    case Duplicate = 'duplicate';
    case Reverted = 'reverted';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Berhasil',
            self::SelectAttendees => 'Pilih anggota',
            self::AlreadyInside => 'Sudah di dalam',
            self::NotInside => 'Belum masuk',
            self::ReentryNotAllowed => 'Masuk ulang tidak diizinkan',
            self::InvalidToken => 'QR tidak dikenal',
            self::WrongEvent => 'Bukan untuk event ini',
            self::EventInactive => 'Event tidak aktif',
            self::Expired => 'Kedaluwarsa',
            self::Revoked => 'Undangan dicabut',
            self::QuotaExceeded => 'Melebihi kuota',
            self::Duplicate => 'Scan ganda',
            self::Reverted => 'Dibatalkan admin',
        };
    }

    public function isSuccess(): bool
    {
        return $this === self::Valid;
    }
}
