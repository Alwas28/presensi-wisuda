<?php

namespace App\Models;

use App\Enums\ScanTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_id', 'invitation_id', 'invitation_attendee_id', 'scan_log_id', 'scanned_by',
    'service', 'claimed_at', 'is_duplicate',
])]
class ServiceClaim extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service' => ScanTask::class,
            'claimed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
