<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Event</h1>
            <p class="mt-1 text-sm text-slate-500">Semua event yang dapat Anda kelola atau pindai.</p>
        </div>
        @can('admin')
            <a href="{{ route('events.create') }}" class="btn btn-primary" wire:navigate>+ Event Baru</a>
        @endcan
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama atau lokasi…" class="input">
        <select wire:model.live="status" class="input">
            <option value="">Semua status</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}">{{ $status->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="type" class="input">
            <option value="">Semua jenis</option>
            @foreach ($types as $type)
                <option value="{{ $type->id }}">{{ $type->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
            <tr>
                <th>Event</th>
                <th>Jenis</th>
                <th>Waktu</th>
                <th>Undangan</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($events as $event)
                <tr wire:key="event-{{ $event->id }}">
                    <td>
                        <a href="{{ route('events.show', $event) }}" class="font-medium text-slate-900 hover:text-brand-600" wire:navigate>{{ $event->name }}</a>
                        <p class="text-xs text-slate-500">{{ $event->venue }}</p>
                    </td>
                    <td>{{ $event->eventType->name }}</td>
                    <td class="whitespace-nowrap">{{ $event->starts_at->translatedFormat('d M Y, H:i') }}</td>
                    <td>{{ $event->invitations_count }}</td>
                    <td><span class="badge {{ $event->status->badgeClasses() }}">{{ $event->status->label() }}</span></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('events.show', $event) }}" class="btn btn-secondary btn-sm" wire:navigate>Buka</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-slate-500">Tidak ada event.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $events->links() }}</div>
</div>
