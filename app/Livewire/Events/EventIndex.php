<?php

namespace App\Livewire\Events;

use App\Enums\EventStatus;
use App\Models\EventType;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Event')]
class EventIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $type = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $events = auth()->user()->accessibleEvents()
            ->with('eventType')
            ->withCount('invitations')
            ->when($this->search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$this->search}%")->orWhere('venue', 'like', "%{$this->search}%")))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->type !== '', fn ($query) => $query->where('event_type_id', $this->type))
            ->orderByDesc('starts_at')
            ->paginate(15);

        return view('livewire.events.event-index', [
            'events' => $events,
            'statuses' => EventStatus::cases(),
            'types' => EventType::query()->orderBy('name')->get(),
        ]);
    }
}
