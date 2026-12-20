<?php

namespace App\Models;

use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['event_id', 'guest_category_id', 'name', 'phone', 'email', 'notes'])]
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<GuestCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(GuestCategory::class, 'guest_category_id');
    }

    /**
     * @return HasMany<GuestFieldValue, $this>
     */
    public function fieldValues(): HasMany
    {
        return $this->hasMany(GuestFieldValue::class);
    }

    /**
     * @return HasOne<Invitation, $this>
     */
    public function invitation(): HasOne
    {
        return $this->hasOne(Invitation::class);
    }

    /**
     * Custom field values keyed by event field id.
     *
     * @return array<int, string|null>
     */
    public function fieldValueMap(): array
    {
        return $this->fieldValues->pluck('value', 'event_field_id')->all();
    }
}
