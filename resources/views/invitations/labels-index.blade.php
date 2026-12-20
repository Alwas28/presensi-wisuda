<x-layouts::app title="Cetak Stiker QR">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-semibold text-slate-900">Cetak Stiker QR</h1>
        <p class="mt-1 mb-6 text-sm text-slate-500">Stiker berisi QR, nama, NIM, dan program studi untuk ditempel pada kertas undangan.</p>

        <div class="space-y-3">
            @forelse ($events as $event)
                <form method="get" action="{{ route('events.invitations.labels', $event) }}" target="_blank" class="card p-5">
                    <div class="mb-4 flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="truncate text-lg font-semibold text-slate-900">{{ $event->name }}</p>
                            <p class="text-sm text-slate-500">{{ $event->starts_at->translatedFormat('d M Y, H:i') }} · {{ number_format($event->active_invitations_count) }} undangan aktif</p>
                        </div>
                        <span class="badge {{ $event->status->badgeClasses() }}">{{ $event->status->label() }}</span>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <select name="category" class="input" aria-label="Kategori tamu">
                            <option value="">Semua kategori</option>
                            @foreach ($event->categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-primary" @disabled($event->active_invitations_count === 0)>Buka Stiker</button>
                        <a href="{{ route('events.guests', $event) }}" class="btn btn-secondary" wire:navigate>Pilih Peserta</a>
                    </div>
                </form>
            @empty
                <div class="card p-10 text-center text-sm text-slate-500">Belum ada event yang Anda kelola.</div>
            @endforelse
        </div>
    </div>
</x-layouts::app>
