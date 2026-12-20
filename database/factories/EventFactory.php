<?php

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\EventType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Event '.fake()->unique()->words(3, true);
        $start = now()->addDays(7)->setTime(8, 0);

        return [
            'event_type_id' => EventType::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'venue' => 'Auditorium',
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHours(4),
            'status' => EventStatus::Draft,
            'allow_reentry' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EventStatus::Active]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => EventStatus::Closed]);
    }

    public function withoutReentry(): static
    {
        return $this->state(fn (array $attributes) => ['allow_reentry' => false]);
    }
}
