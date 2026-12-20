<?php

namespace App\Http\Resources;

use App\Models\Invitation;
use App\Services\AcademicInfo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Deliberately excludes phone, email and custom fields other than NIM: phones only need what the officer sees or searches.
 *
 * @mixin Invitation
 */
class MobileInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'token_hash' => $this->token_hash,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'name' => $this->guest->name,
            'nim' => AcademicInfo::for($this->event, $this->guest)['nim'],
            'category' => $this->guest->category?->name,
            'attendees' => $this->attendees->map(fn ($attendee): array => [
                'id' => $attendee->id,
                'name' => $attendee->name,
                'relationship' => $attendee->relationship,
                'presence' => $attendee->presence_status->value,
                'first_checked_in_at' => $attendee->first_checked_in_at?->toIso8601String(),
                'last_movement_at' => $attendee->last_movement_at?->toIso8601String(),
                'consumption_taken_at' => $attendee->consumption_taken_at?->toIso8601String(),
            ]),
        ];
    }
}
