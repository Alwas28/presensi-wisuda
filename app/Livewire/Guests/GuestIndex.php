<?php

namespace App\Livewire\Guests;

use App\Enums\PresenceStatus;
use App\Models\Event;
use App\Models\Guest;
use App\Services\AuditLogger;
use App\Services\GuestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class GuestIndex extends Component
{
    use WithPagination;

    public Event $event;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $presence = '';

    /** @var array<int, string> */
    public array $selected = [];

    public bool $showForm = false;

    public ?int $editingId = null;

    /** @var array{name: string, phone: string, email: string, guest_category_id: string, notes: string} */
    public array $form = ['name' => '', 'phone' => '', 'email' => '', 'guest_category_id' => '', 'notes' => ''];

    /** @var array<int|string, string|null> */
    public array $fieldValues = [];

    /** @var array<int, array{id: int|null, name: string, relationship: string, locked: bool}> */
    public array $attendees = [];

    /**
     * Number of people for events that do not record each person's name.
     */
    public int $attendeeCount = 1;

    public function mount(Event $event): void
    {
        Gate::authorize('manage-event', $event);

        $this->event = $event->load('eventType');
    }

    public function hydrate(): void
    {
        Gate::authorize('manage-event', $this->event);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'presence'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function create(): void
    {
        $this->resetForm();
        $this->attendees = [['id' => null, 'name' => '', 'relationship' => '', 'locked' => false]];
        $this->attendeeCount = $this->event->max_attendees_per_invitation;
        $this->showForm = true;
    }

    public function edit(int $guestId): void
    {
        $guest = $this->event->guests()->with(['fieldValues', 'invitation.attendees'])->findOrFail($guestId);

        $this->resetForm();
        $this->editingId = $guest->id;
        $this->form = [
            'name' => $guest->name,
            'phone' => (string) $guest->phone,
            'email' => (string) $guest->email,
            'guest_category_id' => (string) $guest->guest_category_id,
            'notes' => (string) $guest->notes,
        ];
        $this->fieldValues = collect($guest->fieldValueMap())->mapWithKeys(fn ($value, $key): array => [(string) $key => $value])->all();
        $this->attendees = ($guest->invitation?->attendees ?? collect())->map(fn ($attendee): array => [
            'id' => $attendee->id,
            'name' => $attendee->name,
            'relationship' => (string) $attendee->relationship,
            'locked' => $attendee->presence_status !== PresenceStatus::NotArrived || $attendee->consumption_taken_at !== null,
        ])->all();
        $this->attendeeCount = max(1, count($this->attendees));
        $this->showForm = true;
    }

    public function addAttendee(): void
    {
        $this->attendees[] = ['id' => null, 'name' => '', 'relationship' => '', 'locked' => false];
    }

    public function removeAttendee(int $index): void
    {
        if (! ($this->attendees[$index]['locked'] ?? false)) {
            unset($this->attendees[$index]);
            $this->attendees = array_values($this->attendees);
        }
    }

    public function save(GuestService $guests): void
    {
        $fields = $this->event->fields()->get();
        $guest = $this->editingId ? $this->event->guests()->with('invitation.attendees')->findOrFail($this->editingId) : null;
        $maxAttendees = max($this->event->max_attendees_per_invitation, $guest?->invitation?->attendees->count() ?? 0);
        $this->attendees = array_values(array_filter($this->attendees, fn (array $attendee): bool => $attendee['locked'] || trim((string) $attendee['name']) !== ''));

        $rules = [
            'form.name' => ['required', 'string', 'max:255'],
            'form.phone' => ['nullable', 'string', 'max:30'],
            'form.email' => ['nullable', 'email', 'max:255'],
            'form.guest_category_id' => ['nullable', Rule::exists('guest_categories', 'id')->where('event_id', $this->event->id)],
            'form.notes' => ['nullable', 'string', 'max:2000'],
            'attendees' => ['array', 'max:'.$maxAttendees],
            'attendees.*.name' => ['nullable', 'string', 'max:255'],
            'attendees.*.relationship' => ['nullable', 'string', 'max:60'],
        ];
        $attributes = ['form.name' => 'nama', 'form.phone' => 'telepon', 'form.email' => 'email', 'attendees.*.name' => 'nama anggota', 'attendeeCount' => 'jumlah orang'];

        if (! $this->event->named_attendees) {
            $locked = collect($this->attendees)->where('locked', true)->keys()->max();
            $rules['attendeeCount'] = ['required', 'integer', 'min:'.($locked === null ? 1 : $locked + 1), 'max:'.$maxAttendees];
            $rules['attendees'] = ['array'];
        }

        foreach ($fields as $field) {
            $rules['fieldValues.'.$field->id] = $field->validationRules();
            $attributes['fieldValues.'.$field->id] = $field->label;
        }

        $this->validate($rules, [
            'attendees.max' => "Maksimal {$maxAttendees} orang per undangan.",
            'attendeeCount.min' => 'Orang yang sudah tercatat hadir atau mengambil konsumsi tidak dapat dikurangi.',
        ], $attributes);

        $attendees = $this->event->named_attendees
            ? collect($this->attendees)->map(fn (array $attendee): array => [
                'id' => $attendee['id'],
                'name' => (string) $attendee['name'],
                'relationship' => $attendee['relationship'] ?: null,
            ])->all()
            : GuestService::unnamedSeats($guest, $this->form['name'], $this->attendeeCount);

        $saved = $guests->save(
            $this->event,
            $guest,
            $this->form,
            $this->fieldValues,
            $attendees,
        );

        AuditLogger::log($guest ? 'guest.updated' : 'guest.created', "Tamu {$saved->name} ".($guest ? 'diperbarui' : 'ditambahkan'), $saved, $this->event);

        $this->showForm = false;
        $this->resetForm();
        $this->dispatch('notify', message: 'Data tamu disimpan.');
    }

    public function delete(int $guestId): void
    {
        $guest = $this->event->guests()->findOrFail($guestId);

        AuditLogger::log('guest.deleted', "Tamu {$guest->name} dihapus", $guest, $this->event);
        $guest->delete();

        $this->dispatch('notify', message: 'Tamu dihapus.');
    }

    public function deleteSelected(): void
    {
        $guests = $this->event->guests()->whereIn('id', array_map('intval', $this->selected))->get();

        foreach ($guests as $guest) {
            $guest->delete();
        }

        AuditLogger::log('guest.bulk_deleted', $guests->count().' tamu dihapus', $this->event);
        $this->selected = [];
        $this->dispatch('notify', message: $guests->count().' tamu dihapus.');
    }

    public function printSelected(string $layout = 'cards'): void
    {
        $ids = Guest::query()
            ->where('event_id', $this->event->id)
            ->whereIn('id', array_map('intval', $this->selected))
            ->with('invitation')
            ->get()
            ->pluck('invitation.id')
            ->filter()
            ->implode(',');

        $routeName = $layout === 'labels' ? 'events.invitations.labels' : 'events.invitations.print';

        $this->redirect(route($routeName, ['event' => $this->event, 'ids' => $ids]));
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->form = ['name' => '', 'phone' => '', 'email' => '', 'guest_category_id' => '', 'notes' => ''];
        $this->fieldValues = [];
        $this->attendees = [];
        $this->resetValidation();
    }

    /**
     * @return Builder<Guest>
     */
    private function query(): Builder
    {
        return Guest::query()
            ->where('event_id', $this->event->id)
            ->when($this->search !== '', function (Builder $query): void {
                $term = $this->search;
                $query->where(fn (Builder $inner) => $inner
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhereHas('invitation', fn (Builder $invitation) => $invitation->where('code', strtoupper($term)))
                    ->orWhereHas('invitation.attendees', fn (Builder $attendees) => $attendees->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('fieldValues', fn (Builder $values) => $values->where('value', 'like', "%{$term}%")));
            })
            ->when($this->category !== '', fn (Builder $query) => $this->category === 'none'
                ? $query->whereNull('guest_category_id')
                : $query->where('guest_category_id', $this->category))
            ->when($this->presence === 'present', fn (Builder $query) => $query->whereHas('invitation.attendees', fn (Builder $attendees) => $attendees->whereNotNull('first_checked_in_at')))
            ->when($this->presence === 'absent', fn (Builder $query) => $query->whereDoesntHave('invitation.attendees', fn (Builder $attendees) => $attendees->whereNotNull('first_checked_in_at')))
            ->when($this->presence === 'partial', fn (Builder $query) => $query
                ->whereHas('invitation.attendees', fn (Builder $attendees) => $attendees->whereNotNull('first_checked_in_at'))
                ->whereHas('invitation.attendees', fn (Builder $attendees) => $attendees->whereNull('first_checked_in_at')));
    }

    public function render(): View
    {
        $fields = $this->event->fields()->get();

        return view('livewire.guests.guest-index', [
            'guests' => $this->query()
                ->with(['category', 'invitation.attendees', 'fieldValues'])
                ->orderBy('name')
                ->paginate(25),
            'total' => $this->event->guests()->count(),
            'categories' => $this->event->categories()->get(),
            'fields' => $fields,
            'listFields' => $fields->take(2),
        ])->title('Tamu · '.$this->event->name);
    }
}
