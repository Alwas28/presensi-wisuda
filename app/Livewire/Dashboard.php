<?php

namespace App\Livewire;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Services\EventStatistics;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Beranda')]
class Dashboard extends Component
{
    public function render(EventStatistics $statistics): View
    {
        $user = auth()->user();

        $events = $user->accessibleEvents()
            ->with('eventType')
            ->where('status', '!=', EventStatus::Closed)
            ->orderBy('starts_at')
            ->limit(12)
            ->get();

        $cards = $events->map(fn (Event $event): array => ['event' => $event, 'stats' => $statistics->summary($event)]);

        return view('livewire.dashboard', [
            'cards' => $cards,
            'counts' => [
                'active' => $user->accessibleEvents()->where('status', EventStatus::Active)->count(),
                'draft' => $user->accessibleEvents()->where('status', EventStatus::Draft)->count(),
                'closed' => $user->accessibleEvents()->where('status', EventStatus::Closed)->count(),
            ],
        ]);
    }
}
