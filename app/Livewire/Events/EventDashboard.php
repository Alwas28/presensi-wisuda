<?php

namespace App\Livewire\Events;

use App\Models\Event;
use App\Models\ScanLog;
use App\Services\EventStatistics;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

class EventDashboard extends Component
{
    public Event $event;

    public function mount(Event $event): void
    {
        Gate::authorize('scan-event', $event);

        $this->event = $event->load('eventType');
    }

    public function render(EventStatistics $statistics): View
    {
        $this->event->refresh();

        return view('livewire.events.event-dashboard', [
            'summary' => $statistics->summary($this->event),
            'timeline' => $statistics->arrivalTimeline($this->event),
            'categories' => $statistics->byCategory($this->event),
            'gates' => $statistics->byGate($this->event),
            'officers' => $statistics->byOfficer($this->event),
            'recentScans' => ScanLog::query()
                ->where('event_id', $this->event->id)
                ->with(['invitation.guest', 'user', 'gate'])
                ->latest('id')
                ->limit(10)
                ->get(),
            'canManage' => auth()->user()->canManageEvent($this->event),
        ])->title($this->event->name);
    }
}
