<?php

namespace App\Models;

use App\Enums\ScanTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid', 'name', 'user_id', 'event_id', 'event_gate_id', 'task', 'pending_count',
    'last_downloaded_at', 'last_synced_at', 'released_at',
])]
class ScanDevice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'task' => ScanTask::class,
            'last_downloaded_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<EventGate, $this>
     */
    public function gate(): BelongsTo
    {
        return $this->belongsTo(EventGate::class, 'event_gate_id');
    }
}
