<div>
    <h1 class="text-2xl font-semibold text-slate-900">Audit Log</h1>
    <p class="mt-1 mb-6 text-sm text-slate-500">Jejak aktivitas penting: login, perubahan event, tamu, undangan, petugas, dan ekspor laporan. Riwayat scan tercatat terpisah di laporan tiap event.</p>

    <div class="card mb-4 p-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari aktivitas…" class="input sm:max-w-sm">
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Event</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr wire:key="log-{{ $log->id }}">
                    <td class="whitespace-nowrap">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                    <td>
                        <p>{{ $log->description }}</p>
                        <p class="font-mono text-xs text-slate-400">{{ $log->action }}</p>
                    </td>
                    <td>{{ $log->event?->name ?? '—' }}</td>
                    <td class="font-mono text-xs">{{ $log->ip_address }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada aktivitas.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
