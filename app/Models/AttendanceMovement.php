<?php

namespace App\Models;

use App\Enums\MovementDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_id', 'invitation_id', 'invitation_attendee_id', 'event_gate_id', 'scan_log_id',
    'scanned_by', 'direction', 'occurred_at', 'is_duplicate',
])]
class AttendanceMovement extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MovementDirection::class,
            'occurred_at' => 'datetime',
            'is_duplicate' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<InvitationAttendee, $this>
     */
    public function attendee(): BelongsTo
    {
        return $this->belongsTo(InvitationAttendee::class, 'invitation_attendee_id');
    }

    /**
     * @return BelongsTo<Invitation, $this>
     */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    /**
     * @return BelongsTo<EventGate, $this>
     */
    public function gate(): BelongsTo
    {
        return $this->belongsTo(EventGate::class, 'event_gate_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
