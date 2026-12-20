<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['guest_id', 'event_field_id', 'value'])]
class GuestFieldValue extends Model
{
    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return BelongsTo<EventField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(EventField::class, 'event_field_id');
    }
}
