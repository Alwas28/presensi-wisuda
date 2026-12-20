<?php

namespace App\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case Textarea = 'textarea';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Teks singkat',
            self::Number => 'Angka',
            self::Date => 'Tanggal',
            self::Select => 'Pilihan',
            self::Textarea => 'Teks panjang',
        };
    }
}
