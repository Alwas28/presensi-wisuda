<x-layouts::app title="Scanner">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-semibold text-slate-900">Pilih Event untuk Dipindai</h1>
        <p class="mt-1 mb-6 text-sm text-slate-500">Hanya event yang ditugaskan kepada Anda yang tampil di sini.</p>

        <div class="space-y-3">
            @forelse ($events as $event)
                <a href="{{ route('scanner.show', $event) }}" class="card flex items-center justify-between gap-4 p-5 transition hover:border-brand-500">
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold text-slate-900">{{ $event->name }}</p>
                        <p class="text-sm text-slate-500">{{ $event->starts_at->translatedFormat('d M Y, H:i') }} @if ($event->venue) · {{ $event->venue }} @endif</p>
                    </div>
                    <span class="badge {{ $event->status->badgeClasses() }}">{{ $event->status->label() }}</span>
                </a>
            @empty
                <div class="card p-10 text-center text-sm text-slate-500">Tidak ada event aktif yang ditugaskan kepada Anda.</div>
            @endforelse
        </div>
    </div>
</x-layouts::app>
