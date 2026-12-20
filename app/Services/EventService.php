<?php

namespace App\Services;

use App\Enums\EventMemberRole;
use App\Enums\FieldType;
use App\Models\Event;
use App\Models\EventType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventService
{
    /**
     * Create an event and apply the field and category template of its event type.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $creator): Event
    {
        return DB::transaction(function () use ($data, $creator): Event {
            $event = Event::query()->create([
                ...$data,
                'slug' => $this->uniqueSlug($data['name']),
                'created_by' => $creator->id,
            ]);

            $this->applyTemplate($event, $event->eventType);

            $event->gates()->create(['name' => 'Pintu Utama']);

            if (! $creator->isAdmin()) {
                $event->members()->create(['user_id' => $creator->id, 'role' => EventMemberRole::Admin]);
            }

            AuditLogger::log('event.created', "Event {$event->name} dibuat", $event);

            return $event;
        });
    }

    public function applyTemplate(Event $event, EventType $type): void
    {
        foreach ($type->field_template ?? [] as $index => $field) {
            $event->fields()->firstOrCreate(
                ['key' => $field['key']],
                [
                    'label' => $field['label'],
                    'field_type' => FieldType::tryFrom($field['field_type'] ?? 'text') ?? FieldType::Text,
                    'is_required' => (bool) ($field['is_required'] ?? false),
                    'options' => $field['options'] ?? null,
                    'sort_order' => $index,
                ],
            );
        }

        foreach ($type->category_template ?? [] as $category) {
            $event->categories()->firstOrCreate(['name' => $category]);
        }
    }

    public function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'event';
        $slug = $base;
        $suffix = 2;

        while (Event::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
