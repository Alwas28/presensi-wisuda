<?php

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable([
    'event_type_id', 'name', 'slug', 'description', 'venue', 'starts_at', 'ends_at',
    'status', 'allow_reentry', 'max_attendees_per_invitation', 'named_attendees', 'primary_color', 'created_by',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'max_attendees_per_invitation' => 2,
        'named_attendees' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => EventStatus::class,
            'allow_reentry' => 'boolean',
            'max_attendees_per_invitation' => 'integer',
            'named_attendees' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<EventType, $this>
     */
    public function eventType(): BelongsTo
    {
        return $this->belongsTo(EventType::class);
    }

    /**
     * @return HasMany<EventMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(EventMember::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_members')->withPivot('role')->withTimestamps();
    }

    /**
     * @return HasMany<EventGate, $this>
     */
    public function gates(): HasMany
    {
        return $this->hasMany(EventGate::class)->orderBy('id');
    }

    /**
     * @return HasMany<GuestCategory, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(GuestCategory::class)->orderBy('name');
    }

    /**
     * @return HasMany<EventField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(EventField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /**
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /**
     * @return HasManyThrough<InvitationAttendee, Invitation, $this>
     */
    public function attendees(): HasManyThrough
    {
        return $this->hasManyThrough(InvitationAttendee::class, Invitation::class);
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    /**
     * @return HasMany<AttendanceMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(AttendanceMovement::class);
    }

    /**
     * @return HasMany<ScanDevice, $this>
     */
    public function scanDevices(): HasMany
    {
        return $this->hasMany(ScanDevice::class);
    }

    /**
     * @return HasMany<ServiceClaim, $this>
     */
    public function serviceClaims(): HasMany
    {
        return $this->hasMany(ServiceClaim::class);
    }

    public function isActive(): bool
    {
        return $this->status === EventStatus::Active;
    }
}
