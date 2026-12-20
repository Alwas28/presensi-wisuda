@props(['event'])
@php
    $canManage = auth()->user()->canManageEvent($event);
    $tabs = array_filter([
        ['route' => 'events.show', 'label' => 'Dashboard', 'show' => true],
        ['route' => 'events.guests', 'label' => 'Tamu & Undangan', 'show' => $canManage],
        ['route' => 'events.reports', 'label' => 'Laporan', 'show' => $canManage],
        ['route' => 'events.settings', 'label' => 'Pengaturan', 'show' => $canManage],
    ], fn ($tab) => $tab['show']);
@endphp
<div class="mb-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('events.index') }}" class="text-xs font-medium text-brand-600 hover:underline" wire:navigate>&larr; Semua event</a>
            <h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $event->name }}</h1>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
                <span class="badge {{ $event->status->badgeClasses() }}">{{ $event->status->label() }}</span>
                <span>{{ $event->eventType?->name }}</span>
                <span>{{ $event->starts_at->translatedFormat('d M Y, H:i') }} – {{ $event->ends_at->translatedFormat($event->starts_at->isSameDay($event->ends_at) ? 'H:i' : 'd M Y, H:i') }}</span>
                @if ($event->venue)<span>{{ $event->venue }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            {{ $actions ?? '' }}
            <a href="{{ route('scanner.show', $event) }}" class="btn btn-primary">Buka Scanner</a>
        </div>
    </div>
    <nav class="mt-5 flex gap-1 overflow-x-auto border-b border-slate-200">
        @foreach ($tabs as $tab)
            @php($active = request()->routeIs($tab['route']) || ($tab['route'] === 'events.guests' && request()->routeIs('events.guests.*', 'events.invitations.*')))
            <a href="{{ route($tab['route'], $event) }}" wire:navigate
               class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap {{ $active ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
