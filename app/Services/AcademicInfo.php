<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventField;
use App\Models\Guest;

/**
 * Reads the academic custom fields that are safe to show on stickers, the public page and officer phones.
 */
class AcademicInfo
{
    private const array Fields = [
        'nim' => ['nim', 'npm', 'nomor_induk', 'nomor induk'],
        'faculty' => ['fakultas'],
        'study_program' => ['program_studi', 'prodi', 'jurusan', 'program studi'],
    ];

    /**
     * @return array{nim: string|null, faculty: string|null, study_program: string|null}
     */
    public static function for(Event $event, Guest $guest): array
    {
        $values = $guest->fieldValueMap();

        return array_map(function (array $names) use ($event, $values): ?string {
            $field = self::findField($event, $names);
            $value = trim((string) ($field ? ($values[$field->id] ?? '') : ''));

            return in_array($value, ['', '-'], true) ? null : $value;
        }, self::Fields);
    }

    /**
     * Find a custom field by its key, falling back to its label.
     *
     * @param  array<int, string>  $names
     */
    private static function findField(Event $event, array $names): ?EventField
    {
        return $event->fields->first(fn (EventField $field): bool => in_array(mb_strtolower($field->key), $names, true))
            ?? $event->fields->first(fn (EventField $field): bool => in_array(mb_strtolower(trim($field->label)), $names, true));
    }
}
