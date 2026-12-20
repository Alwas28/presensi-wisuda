<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ScannerController extends Controller
{
    public function index(Request $request): View
    {
        $events = $request->user()->accessibleEvents()
            ->whereIn('status', [EventStatus::Active, EventStatus::Draft])
            ->orderByDesc('starts_at')
            ->get();

        return view('scanner.index', ['events' => $events]);
    }

    public function show(Event $event): View
    {
        Gate::authorize('scan-event', $event);

        return view('scanner.show', [
            'event' => $event,
            'gates' => $event->gates()->where('is_active', true)->get(),
        ]);
    }
}
