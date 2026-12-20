<?php

namespace App\Models;

use App\Enums\EventMemberRole;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var array<int, EventMemberRole|null>
     */
    protected array $eventRoleCache = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Event, $this>
     */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Role of this user inside the given event, or null when not assigned.
     */
    public function roleInEvent(Event $event): ?EventMemberRole
    {
        if ($this->isAdmin()) {
            return EventMemberRole::Admin;
        }

        if (! array_key_exists($event->id, $this->eventRoleCache)) {
            $this->eventRoleCache[$event->id] = EventMember::query()
                ->where('event_id', $event->id)
                ->where('user_id', $this->id)
                ->first()?->role;
        }

        return $this->eventRoleCache[$event->id];
    }

    public function canManageEvent(Event $event): bool
    {
        return $this->roleInEvent($event) === EventMemberRole::Admin;
    }

    public function canScanEvent(Event $event): bool
    {
        return $this->roleInEvent($event) !== null;
    }

    /**
     * Events visible to this user.
     *
     * @return Builder<Event>
     */
    public function accessibleEvents(): Builder
    {
        $query = Event::query();

        if (! $this->isAdmin()) {
            $query->whereHas('members', fn (Builder $members) => $members->where('user_id', $this->id));
        }

        return $query;
    }

    /**
     * Events this user may administer.
     *
     * @return Builder<Event>
     */
    public function manageableEvents(): Builder
    {
        $query = Event::query();

        if (! $this->isAdmin()) {
            $query->whereHas('members', fn (Builder $members) => $members
                ->where('user_id', $this->id)
                ->where('role', EventMemberRole::Admin));
        }

        return $query;
    }
}
