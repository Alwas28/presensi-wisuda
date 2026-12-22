<?php

namespace App\Models;

use App\Enums\MovementDirection;
use App\Enums\ScanResult;
use App\Enums\ScanTask;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'event_id', 'event_gate_id', 'user_id', 'scan_device_id', 'invitation_id', 'direction', 'task', 'result', 'message',
    'attendee_count', 'idempotency_key', 'response_payload', 'client_scanned_at',
    'reverted_at', 'reverted_by', 'revert_reason',
])]
class ScanLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MovementDirection::class,
            'result' => ScanResult::class,
            'task' => ScanTask::class,
            'response_payload' => 'array',
            'client_scanned_at' => 'datetime',
            'reverted_at' => 'datetime',
        ];
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'task' => 'arrival',
    ];

    /**
     * When the scan really happened. Phone scans may reach the server hours later.
     */
    public function happenedAt(): Carbon
    {
        return $this->scan_device_id !== null ? ($this->client_scanned_at ?? $this->created_at) : $this->created_at;
    }

    public function modeLabel(): string
    {
        return $this->task === ScanTask::Consumption ? $this->task->label() : $this->direction->label();
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    /**
     * A successful scan that still counts can be undone by an admin.
     */
    public function canBeReverted(): bool
    {
        return $this->result === ScanResult::Valid && $this->reverted_at === null && $this->invitation_id !== null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reverted_by');
    }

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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Invitation, $this>
     */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }
}
