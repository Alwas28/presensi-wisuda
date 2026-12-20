<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventField;
use App\Models\Guest;
use App\Models\GuestFieldValue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GuestService
{
    public function __construct(private InvitationService $invitations) {}

    /**
     * Create or update a guest including custom field values and invitation attendees.
     *
     * @param  array{name: string, phone?: string|null, email?: string|null, guest_category_id?: int|string|null, notes?: string|null}  $data
     * @param  array<int|string, string|null>  $fieldValues  Values keyed by event field id.
     * @param  array<int, array{id?: int|null, name: string, relationship?: string|null}>  $attendees
     */
    public function save(Event $event, ?Guest $guest, array $data, array $fieldValues, array $attendees): Guest
    {
        return DB::transaction(function () use ($event, $guest, $data, $fieldValues, $attendees): Guest {
            $attributes = [
                'name' => trim($data['name']),
                'phone' => filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null,
                'email' => filled($data['email'] ?? null) ? trim((string) $data['email']) : null,
                'guest_category_id' => filled($data['guest_category_id'] ?? null) ? (int) $data['guest_category_id'] : null,
                'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
            ];

            $isNew = $guest === null;

            if ($isNew) {
                $guest = $event->guests()->create($attributes);
            } else {
                $guest->update($attributes);
            }

            $this->saveFieldValues($guest, $event->fields, $fieldValues);

            // Phones download changed guests only, and a new NIM alone does not change the guest row.
            $guest->touch();

            $attendees = collect($attendees)->filter(fn (array $attendee): bool => trim($attendee['name']) !== '')->values()->all();

            if ($attendees === []) {
                $attendees = [['name' => $guest->name, 'relationship' => null]];
            }

            if ($isNew || $guest->invitation === null) {
                $this->invitations->issue($guest, $attendees);
            } else {
                $this->invitations->syncAttendees($guest->invitation, $attendees);
            }

            return $guest->refresh();
        });
    }

    /**
     * @param  Collection<int, EventField>  $fields
     * @param  array<int|string, string|null>  $values
     */
    private function saveFieldValues(Guest $guest, Collection $fields, array $values): void
    {
        foreach ($fields as $field) {
            $value = $values[$field->id] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '') {
                GuestFieldValue::query()->where('guest_id', $guest->id)->where('event_field_id', $field->id)->delete();

                continue;
            }

            GuestFieldValue::query()->updateOrCreate(
                ['guest_id' => $guest->id, 'event_field_id' => $field->id],
                ['value' => (string) $value],
            );
        }
    }

    /**
     * Attendee rows for an event that only counts people. Existing rows keep their id, so
     * attendance already recorded stays attached; rows still carrying the old guest name are renamed.
     *
     * @return array<int, array{id: int|null, name: string, relationship: string|null}>
     */
    public static function unnamedSeats(?Guest $guest, string $guestName, int $count): array
    {
        $guestName = trim($guestName);
        $existing = $guest?->invitation?->attendees()->get() ?? collect();
        $seats = [];

        foreach (range(1, max(1, $count)) as $number) {
            $attendee = $existing[$number - 1] ?? null;
            $isSeat = $attendee === null || $attendee->name === $guest?->name;

            $seats[] = [
                'id' => $attendee?->id,
                'name' => $isSeat ? $guestName : $attendee->name,
                'relationship' => $isSeat ? "Orang ke-{$number}" : $attendee->relationship,
            ];
        }

        return $seats;
    }

    /**
     * Parse a free-text member list such as "Budi; Siti (istri)" into attendee rows.
     *
     * @return array<int, array{name: string, relationship: string|null}>
     */
    public static function parseAttendeeList(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        return collect(preg_split('/[;\n|]+/', $text) ?: [])
            ->map(fn (string $part): string => trim($part))
            ->filter()
            ->map(function (string $part): array {
                if (preg_match('/^(.*?)\s*\((.+)\)\s*$/', $part, $matches)) {
                    return ['name' => trim($matches[1]), 'relationship' => trim($matches[2])];
                }

                return ['name' => $part, 'relationship' => null];
            })
            ->values()
            ->all();
    }
}
