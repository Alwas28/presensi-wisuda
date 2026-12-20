<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

#[Fillable(['event_id', 'guest_id', 'code', 'token_hash', 'token_encrypted', 'status', 'expires_at'])]
#[Hidden(['token_hash', 'token_encrypted'])]
class Invitation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return HasMany<InvitationAttendee, $this>
     */
    public function attendees(): HasMany
    {
        return $this->hasMany(InvitationAttendee::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<AttendanceMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(AttendanceMovement::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function plainToken(): string
    {
        return Crypt::decryptString($this->token_encrypted);
    }

    public function publicUrl(): string
    {
        return route('invitations.public', $this->plainToken());
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
