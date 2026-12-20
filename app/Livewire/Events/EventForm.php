<?php

namespace App\Livewire\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\EventType;
use App\Services\AuditLogger;
use App\Services\EventService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class EventForm extends Component
{
    public ?Event $event = null;

    public string $name = '';

    public ?int $event_type_id = null;

    public string $description = '';

    public string $venue = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $status = 'draft';

    public bool $allow_reentry = true;

    public int $max_attendees_per_invitation = 2;

    public bool $named_attendees = false;

    public function mount(?Event $event = null): void
    {
        if ($event?->exists) {
            Gate::authorize('manage-event', $event);

            $this->event = $event;
            $this->fill([
                'name' => $event->name,
                'event_type_id' => $event->event_type_id,
                'description' => (string) $event->description,
                'venue' => (string) $event->venue,
                'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
                'status' => $event->status->value,
                'allow_reentry' => $event->allow_reentry,
                'max_attendees_per_invitation' => $event->max_attendees_per_invitation,
                'named_attendees' => $event->named_attendees,
            ]);

            return;
        }

        Gate::authorize('admin');

        $this->event = null;
        $this->event_type_id = EventType::query()->orderBy('name')->value('id');
        $this->starts_at = now()->addWeek()->setTime(8, 0)->format('Y-m-d\TH:i');
        $this->ends_at = now()->addWeek()->setTime(12, 0)->format('Y-m-d\TH:i');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'event_type_id' => ['required', Rule::exists('event_types', 'id')],
            'description' => ['nullable', 'string', 'max:2000'],
            'venue' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'status' => ['required', Rule::enum(EventStatus::class)],
            'allow_reentry' => ['boolean'],
            'max_attendees_per_invitation' => ['required', 'integer', 'between:1,50'],
            'named_attendees' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nama event',
            'event_type_id' => 'jenis event',
            'starts_at' => 'waktu mulai',
            'ends_at' => 'waktu selesai',
            'venue' => 'lokasi',
            'max_attendees_per_invitation' => 'maksimal orang per undangan',
        ];
    }

    public function save(EventService $events): void
    {
        $data = $this->validate();

        if ($this->event === null) {
            $event = $events->create($data, auth()->user());

            session()->flash('status', 'Event berhasil dibuat. Field dan kategori dari template jenis event sudah ditambahkan.');
            $this->redirectRoute('events.show', $event, navigate: true);

            return;
        }

        Gate::authorize('manage-event', $this->event);

        $previousStatus = $this->event->status;
        $this->event->update($data);

        AuditLogger::log('event.updated', "Event {$this->event->name} diperbarui", $this->event, properties: [
            'status' => ['from' => $previousStatus->value, 'to' => $this->event->status->value],
        ]);

        session()->flash('status', 'Perubahan event disimpan.');
        $this->redirectRoute('events.show', $this->event, navigate: true);
    }

    public function delete(): void
    {
        Gate::authorize('admin');

        $name = $this->event->name;
        AuditLogger::log('event.deleted', "Event {$name} dihapus", properties: ['event_id' => $this->event->id]);
        $this->event->delete();

        session()->flash('status', "Event {$name} dihapus.");
        $this->redirectRoute('events.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.events.event-form', [
            'types' => EventType::query()->orderBy('name')->get(),
            'statuses' => EventStatus::cases(),
        ])->title($this->event ? 'Ubah Event' : 'Event Baru');
    }
}
