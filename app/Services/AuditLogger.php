<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Event;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Record an important activity.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function log(string $action, string $description, ?Model $subject = null, ?Event $event = null, array $properties = []): AuditLog
    {
        return AuditLog::query()->create([
            'user_id' => auth()->id(),
            'event_id' => $event?->id ?? ($subject instanceof Event ? $subject->id : null),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => request()->ip(),
        ]);
    }
}
