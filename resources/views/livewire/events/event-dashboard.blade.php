<div wire:poll.10s>
    <x-event-nav :event="$event">
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('events.edit', $event) }}" class="btn btn-secondary" wire:navigate>Ubah Event</a>
            </x-slot:actions>
        @endif
    </x-event-nav>

    @if (! $event->isActive())
        <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Event berstatus <strong>{{ $event->status->label() }}</strong>. Scanner akan menolak check-in sampai status diubah menjadi <strong>Aktif</strong>.
        </div>
    @endif

    {{-- Headline numbers --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Hadir</p>
            <p class="mt-1 text-3xl font-semibold text-slate-900">{{ number_format($summary['present']) }}<span class="text-base font-normal text-slate-400"> / {{ number_format($summary['quota']) }}</span></p>
            <p class="text-xs text-slate-500">orang ({{ $summary['percentage'] }}%)</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Belum hadir</p>
            <p class="mt-1 text-3xl font-semibold text-slate-900">{{ number_format($summary['absent']) }}</p>
            <p class="text-xs text-slate-500">orang dari {{ number_format($summary['invitations']) }} undangan</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Di dalam / izin keluar</p>
            <p class="mt-1 text-3xl font-semibold text-emerald-700">{{ number_format($summary['inside']) }}<span class="text-base font-normal text-amber-600"> / {{ number_format($summary['outside']) }}</span></p>
            <p class="text-xs text-slate-500">posisi saat ini</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Konsumsi diambil</p>
            <p class="mt-1 text-3xl font-semibold text-slate-900">{{ number_format($summary['consumption_taken']) }}<span class="text-base font-normal text-slate-400"> / {{ number_format($summary['consumption_quota']) }}</span></p>
            <p class="text-xs {{ $summary['consumption_duplicates'] > 0 ? 'text-rose-600' : 'text-slate-500' }}">paket · {{ number_format($summary['consumption_duplicates']) }} ganda</p>
        </div>
        <div class="card p-4">
            <p class="text-xs font-medium text-slate-500 uppercase">Scan</p>
            <p class="mt-1 text-3xl font-semibold text-slate-900">{{ number_format($summary['scans_success']) }}<span class="text-base font-normal text-rose-500"> / {{ number_format($summary['scans_failed']) }} gagal</span></p>
            <p class="text-xs text-slate-500">diperbarui otomatis tiap 10 detik</p>
        </div>
    </div>

    <div class="mt-4 h-3 overflow-hidden rounded-full bg-slate-200" title="{{ $summary['percentage'] }}% hadir">
        <div class="h-full rounded-full bg-brand-500 transition-all" style="width: {{ min(100, $summary['percentage']) }}%"></div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- Arrival timeline --}}
        <div class="card p-5 lg:col-span-2">
            <h2 class="font-semibold text-slate-900">Kedatangan per 15 menit</h2>
            <p class="mb-4 text-xs text-slate-500">Jumlah orang yang check-in pertama kali.</p>
            @if (count($timeline) === 0)
                <p class="py-10 text-center text-sm text-slate-400">Belum ada check-in.</p>
            @else
                @php($max = max(array_column($timeline, 'total')))
                <div class="flex h-48 items-end gap-1 overflow-x-auto pb-1">
                    @foreach ($timeline as $bucket)
                        <div class="flex min-w-8 flex-1 flex-col items-center justify-end gap-1" title="{{ $bucket['label'] }}: {{ $bucket['total'] }} orang">
                            <span class="text-[10px] font-medium text-slate-600">{{ $bucket['total'] }}</span>
                            <div class="w-full rounded-t bg-brand-500" style="height: {{ max(4, $bucket['total'] / $max * 150) }}px"></div>
                            <span class="text-[10px] text-slate-500">{{ $bucket['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Gates --}}
        <div class="card p-5">
            <h2 class="mb-4 font-semibold text-slate-900">Masuk per gate</h2>
            @forelse ($gates as $gate)
                <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                    <span>{{ $gate['name'] }}</span><span class="font-semibold">{{ $gate['total'] }}</span>
                </div>
            @empty
                <p class="text-sm text-slate-400">Belum ada data.</p>
            @endforelse
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <div class="card overflow-x-auto">
            <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Kehadiran per kategori</h2>
            <table class="table">
                <thead><tr><th>Kategori</th><th class="text-right">Hadir</th><th class="w-1/3">%</th></tr></thead>
                <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td>{{ $category['name'] }}</td>
                        <td class="text-right">{{ $category['present'] }} / {{ $category['quota'] }}</td>
                        <td>
                            <div class="flex items-center gap-2">
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full bg-brand-500" style="width: {{ $category['percentage'] }}%"></div></div>
                                <span class="w-12 text-right text-xs">{{ $category['percentage'] }}%</span>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-center text-slate-400">Belum ada tamu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="card overflow-x-auto">
            <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Aktivitas petugas</h2>
            <table class="table">
                <thead><tr><th>Petugas</th><th class="text-right">Sukses</th><th class="text-right">Gagal</th><th class="text-right">Orang</th><th class="text-right">Konsumsi</th></tr></thead>
                <tbody>
                @forelse ($officers as $officer)
                    <tr>
                        <td>{{ $officer['name'] }}</td>
                        <td class="text-right">{{ $officer['success'] }}</td>
                        <td class="text-right text-rose-600">{{ $officer['failed'] }}</td>
                        <td class="text-right">{{ $officer['people'] }}</td>
                        <td class="text-right">{{ $officer['packages'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-slate-400">Belum ada scan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-6 overflow-x-auto">
        <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Scan terbaru</h2>
        <table class="table">
            <thead><tr><th>Waktu</th><th>Hasil</th><th>Undangan</th><th>Mode</th><th>Orang</th><th>Gate</th><th>Petugas</th></tr></thead>
            <tbody>
            @forelse ($recentScans as $log)
                <tr wire:key="scan-{{ $log->id }}">
                    <td class="whitespace-nowrap">{{ $log->happenedAt()->format('H:i:s') }}</td>
                    <td><span class="badge {{ $log->result->isSuccess() ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $log->result->label() }}</span></td>
                    <td>{{ $log->invitation?->guest?->name ?? '—' }}</td>
                    <td>{{ $log->modeLabel() }}</td>
                    <td>{{ $log->attendee_count }}</td>
                    <td>{{ $log->gate?->name ?? '—' }}</td>
                    <td>{{ $log->user?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-slate-400">Belum ada scan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
