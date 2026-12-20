<?php

namespace App\Models;

use App\Enums\PresenceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['invitation_id', 'name', 'relationship', 'presence_status', 'first_checked_in_at', 'last_movement_at', 'consumption_taken_at', 'sort_order'])]
class InvitationAttendee extends Model
{
    /**
     * Attendance changes must reach phones that download by invitation timestamp.
     *
     * @var array<int, string>
     */
    protected $touches = ['invitation'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'presence_status' => 'not_arrived',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'presence_status' => PresenceStatus::class,
            'first_checked_in_at' => 'datetime',
            'last_movement_at' => 'datetime',
            'consumption_taken_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invitation, $this>
     */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    /**
     * @return HasMany<AttendanceMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(AttendanceMovement::class);
    }
}
