<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Event
 */
class MobileEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'venue' => $this->venue,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'status' => $this->status->value,
            'allow_reentry' => $this->allow_reentry,
            'max_consumption_per_invitation' => $this->max_attendees_per_invitation,
            'named_attendees' => $this->named_attendees,
            'invitations_count' => $this->invitations_count,
            'gates' => $this->gates->map(fn ($gate): array => ['id' => $gate->id, 'name' => $gate->name]),
        ];
    }
}
