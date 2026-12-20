<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Halo, {{ auth()->user()->name }}</h1>
            <p class="mt-1 text-sm text-slate-500">Ringkasan event yang sedang berjalan dan akan datang.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('scanner.index') }}" class="btn btn-secondary">Buka Scanner</a>
            @can('admin')
                <a href="{{ route('events.create') }}" class="btn btn-primary" wire:navigate>+ Event Baru</a>
            @endcan
        </div>
    </div>

    <div class="mb-8 grid grid-cols-3 gap-4">
        @foreach (['active' => ['Aktif', 'text-emerald-700'], 'draft' => ['Draft', 'text-slate-700'], 'closed' => ['Ditutup', 'text-rose-700']] as $key => [$label, $color])
            <div class="card p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">Event {{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold {{ $color }}">{{ $counts[$key] }}</p>
            </div>
        @endforeach
    </div>

    <h2 class="mb-3 text-sm font-semibold tracking-wide text-slate-500 uppercase">Event aktif & draft</h2>
    @if ($cards->isEmpty())
        <div class="card p-10 text-center text-sm text-slate-500">
            Belum ada event yang dapat Anda akses.
            @can('admin') <a href="{{ route('events.create') }}" class="font-medium text-brand-600 hover:underline" wire:navigate>Buat event pertama</a>. @endcan
        </div>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($cards as $card)
                @php($event = $card['event'])
                @php($stats = $card['stats'])
                <a href="{{ route('events.show', $event) }}" wire:navigate class="card block p-5 transition hover:border-brand-500 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-slate-900">{{ $event->name }}</p>
                            <p class="text-xs text-slate-500">{{ $event->eventType->name }} · {{ $event->starts_at->translatedFormat('d M Y, H:i') }}</p>
                        </div>
                        <span class="badge {{ $event->status->badgeClasses() }}">{{ $event->status->label() }}</span>
                    </div>
                    <div class="mt-4 flex items-end justify-between">
                        <div>
                            <p class="text-3xl font-semibold text-slate-900">{{ $stats['present'] }}<span class="text-base font-normal text-slate-400"> / {{ $stats['quota'] }}</span></p>
                            <p class="text-xs text-slate-500">orang hadir · {{ $stats['invitations'] }} undangan</p>
                        </div>
                        <p class="text-lg font-semibold text-brand-600">{{ $stats['percentage'] }}%</p>
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-brand-500" style="width: {{ min(100, $stats['percentage']) }}%"></div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
