<?php

namespace App\Services;

use App\Enums\InvitationStatus;
use App\Enums\PresenceStatus;
use App\Models\Guest;
use App\Models\Invitation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationService
{
    private const CodeAlphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Create the invitation and QR token for a guest.
     *
     * @param  array<int, array{id?: int|null, name: string, relationship?: string|null}>  $attendees
     */
    public function issue(Guest $guest, array $attendees): Invitation
    {
        $token = $this->generateToken();

        $invitation = Invitation::query()->create([
            'event_id' => $guest->event_id,
            'guest_id' => $guest->id,
            'code' => $this->generateCode(),
            'token_hash' => Invitation::hashToken($token),
            'token_encrypted' => Crypt::encryptString($token),
            'status' => InvitationStatus::Active,
        ]);

        $this->syncAttendees($invitation, $attendees);

        return $invitation;
    }

    /**
     * Replace the QR token. Old QR codes stop working immediately.
     */
    public function regenerate(Invitation $invitation): Invitation
    {
        $token = $this->generateToken();

        $invitation->update([
            'code' => $this->generateCode(),
            'token_hash' => Invitation::hashToken($token),
            'token_encrypted' => Crypt::encryptString($token),
            'status' => InvitationStatus::Active,
        ]);

        AuditLogger::log('invitation.regenerated', "Token QR undangan {$invitation->guest->name} diterbitkan ulang", $invitation, $invitation->event);

        return $invitation;
    }

    /**
     * Synchronise the attendee list. Attendees who already have attendance history cannot be removed.
     *
     * @param  array<int, array{id?: int|null, name: string, relationship?: string|null}>  $attendees
     */
    public function syncAttendees(Invitation $invitation, array $attendees): void
    {
        $existing = $invitation->attendees()->get()->keyBy('id');
        $keptIds = [];

        foreach (array_values($attendees) as $index => $attendee) {
            $name = trim($attendee['name']);

            if ($name === '') {
                continue;
            }

            $attributes = [
                'name' => $name,
                'relationship' => filled($attendee['relationship'] ?? null) ? trim((string) $attendee['relationship']) : null,
                'sort_order' => $index,
            ];

            $id = $attendee['id'] ?? null;

            if ($id !== null && $existing->has($id)) {
                $existing[$id]->update($attributes);
                $keptIds[] = (int) $id;

                continue;
            }

            $keptIds[] = $invitation->attendees()->create($attributes)->id;
        }

        $removed = $existing->except($keptIds);

        $blocked = $removed->filter(fn ($attendee): bool => $attendee->presence_status !== PresenceStatus::NotArrived || $attendee->consumption_taken_at !== null);

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'attendees' => 'Anggota yang sudah tercatat hadir atau mengambil konsumsi tidak dapat dihapus: '.$blocked->pluck('name')->implode(', '),
            ]);
        }

        $invitation->attendees()->whereKey($removed->keys())->delete();
        $invitation->touch();
    }

    public function generateToken(): string
    {
        return Str::random(40);
    }

    public function generateCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= self::CodeAlphabet[random_int(0, strlen(self::CodeAlphabet) - 1)];
            }
        } while (Invitation::query()->where('code', $code)->exists());

        return $code;
    }
}
