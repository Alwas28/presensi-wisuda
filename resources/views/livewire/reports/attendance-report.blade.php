<div>
    <x-event-nav :event="$event">
        <x-slot:actions>
            <a href="{{ route('events.reports.export', $event) }}" class="btn btn-secondary">Ekspor Excel</a>
        </x-slot:actions>
    </x-event-nav>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-6">
        @foreach ([
            ['Undangan', $summary['invitations']],
            ['Total orang', $summary['quota']],
            ['Hadir', $summary['present'].' ('.$summary['percentage'].'%)'],
            ['Belum hadir', $summary['absent']],
            ['Izin keluar', $summary['outside']],
            ['Konsumsi diambil', $summary['consumption_taken'].' / '.$summary['consumption_quota']],
        ] as [$label, $value])
            <div class="card p-4">
                <p class="text-xs font-medium text-slate-500 uppercase">{{ $label }}</p>
                <p class="mt-1 text-xl font-semibold text-slate-900">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['present' => 'Hadir', 'absent' => 'Belum hadir', 'outside' => 'Sedang izin keluar', 'movements' => 'Pergerakan keluar-masuk', 'consumption' => 'Konsumsi', 'scans' => 'Riwayat scan', 'recap' => 'Rekap kategori & petugas'] as $key => $label)
            <button type="button" wire:click="$set('view', '{{ $key }}')" class="btn btn-sm {{ $view === $key ? 'btn-primary' : 'btn-secondary' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($view !== 'recap')
        <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama…" class="input">
            @if (in_array($view, ['present', 'absent', 'outside']))
                <select wire:model.live="category" class="input">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            @endif
            @if ($view === 'scans')
                <select wire:model.live="result" class="input">
                    <option value="">Semua hasil</option>
                    <option value="failed">Semua yang gagal</option>
                    @foreach ($results as $item)
                        <option value="{{ $item->value }}">{{ $item->label() }}</option>
                    @endforeach
                </select>
            @endif
        </div>
    @endif

    <div class="card overflow-x-auto">
        @if (in_array($view, ['present', 'absent', 'outside']))
            <table class="table">
                <thead>
                <tr>
                    <th>Nama</th><th>Undangan</th><th>Kategori</th>
                    @if ($view === 'present')<th>Pertama hadir</th><th>Gate</th><th>Petugas</th><th>Posisi</th>@endif
                    @if ($view === 'outside')<th>Keluar sejak</th>@endif
                    @if ($view === 'absent')<th>Telepon</th>@endif
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $attendee)
                    @php($guest = $attendee->invitation->guest)
                    <tr wire:key="row-{{ $attendee->id }}">
                        <td class="font-medium">{{ $attendee->name }} @if ($attendee->relationship)<span class="text-xs font-normal text-slate-500">({{ $attendee->relationship }})</span>@endif</td>
                        <td><a href="{{ route('events.invitations.show', [$event, $attendee->invitation_id]) }}" class="hover:text-brand-600" wire:navigate>{{ $guest->name }}</a> <span class="font-mono text-xs text-slate-400">{{ $attendee->invitation->code }}</span></td>
                        <td>{{ $guest->category?->name ?? '—' }}</td>
                        @if ($view === 'present')
                            @php($first = $firstGates[$attendee->id] ?? null)
                            <td class="whitespace-nowrap">{{ $attendee->first_checked_in_at->format('d/m H:i:s') }}</td>
                            <td>{{ $first?->gate?->name ?? 'Manual' }}</td>
                            <td>{{ $first?->officer?->name }}</td>
                            <td><span class="badge {{ $attendee->presence_status->badgeClasses() }}">{{ $attendee->presence_status->label() }}</span></td>
                        @endif
                        @if ($view === 'outside')<td>{{ $attendee->last_movement_at?->format('d/m H:i:s') }}</td>@endif
                        @if ($view === 'absent')<td>{{ $guest->phone ?? '—' }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>
                @endforelse
                </tbody>
            </table>
        @elseif ($view === 'movements')
            <table class="table">
                <thead><tr><th>Waktu</th><th>Nama</th><th>Undangan</th><th>Arah</th><th>Gate</th><th>Petugas</th></tr></thead>
                <tbody>
                @forelse ($rows as $movement)
                    <tr wire:key="mv-{{ $movement->id }}">
                        <td class="whitespace-nowrap">{{ $movement->occurred_at->format('d/m H:i:s') }}</td>
                        <td>{{ $movement->attendee?->name }}</td>
                        <td>{{ $movement->invitation?->guest?->name }}</td>
                        <td><span class="badge {{ $movement->direction->value === 'in' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $movement->direction->label() }}{{ $movement->is_duplicate ? ' (ganda)' : '' }}</span></td>
                        <td>{{ $movement->gate?->name ?? 'Manual' }}</td>
                        <td>{{ $movement->officer?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>
                @endforelse
                </tbody>
            </table>
        @elseif ($view === 'consumption')
            <table class="table">
                <thead><tr><th>Waktu</th><th>Nama</th><th>Undangan</th><th>Status</th><th>Petugas</th></tr></thead>
                <tbody>
                @forelse ($rows as $claim)
                    <tr wire:key="claim-{{ $claim->id }}">
                        <td class="whitespace-nowrap">{{ $claim->claimed_at->format('d/m H:i:s') }}</td>
                        <td>{{ $claim->attendee?->name }}</td>
                        <td>{{ $claim->invitation?->guest?->name }}</td>
                        <td><span class="badge {{ $claim->is_duplicate ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $claim->is_duplicate ? 'Ganda / melebihi jatah' : 'Diambil' }}</span></td>
                        <td>{{ $claim->officer?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada konsumsi yang diambil.</td></tr>
                @endforelse
                </tbody>
            </table>
        @elseif ($view === 'scans')
            <table class="table">
                <thead><tr><th>Waktu</th><th>Hasil</th><th>Keterangan</th><th>Undangan</th><th>Mode</th><th>Orang</th><th>Gate</th><th>Petugas</th><th></th></tr></thead>
                <tbody>
                @forelse ($rows as $log)
                    <tr wire:key="log-{{ $log->id }}">
                        <td class="whitespace-nowrap">{{ $log->happenedAt()->format('d/m H:i:s') }}</td>
                        <td><span class="badge {{ $log->result->isSuccess() ? 'bg-emerald-100 text-emerald-800' : ($log->reverted_at ? 'bg-slate-200 text-slate-700' : 'bg-rose-100 text-rose-800') }}">{{ $log->result->label() }}</span></td>
                        <td class="max-w-xs text-xs">
                            {{ $log->message }}
                            @if ($log->reverted_at)
                                <span class="mt-1 block text-slate-500">Dibatalkan {{ $log->revertedBy?->name }} pukul {{ $log->reverted_at->format('d/m H:i') }}: {{ $log->revert_reason }}</span>
                            @endif
                        </td>
                        <td>{{ $log->invitation?->guest?->name ?? '—' }}</td>
                        <td>{{ $log->modeLabel() }}</td>
                        <td>{{ $log->attendee_count }}</td>
                        <td>{{ $log->gate?->name ?? '—' }}</td>
                        <td>{{ $log->user?->name }}</td>
                        <td class="text-right">
                            @if ($log->canBeReverted())
                                <button type="button" wire:click="startRevert({{ $log->id }})" class="btn btn-ghost btn-sm text-rose-700">Batalkan</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>
                @endforelse
                </tbody>
            </table>
        @else
            <div class="grid gap-6 p-5 lg:grid-cols-2">
                <div>
                    <h3 class="mb-2 font-semibold">Rekap kategori</h3>
                    <table class="table">
                        <thead><tr><th>Kategori</th><th class="text-right">Total</th><th class="text-right">Hadir</th><th class="text-right">%</th></tr></thead>
                        <tbody>
                        @foreach ($byCategory as $row)
                            <tr><td>{{ $row['name'] }}</td><td class="text-right">{{ $row['quota'] }}</td><td class="text-right">{{ $row['present'] }}</td><td class="text-right">{{ $row['percentage'] }}%</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3 class="mb-2 font-semibold">Rekap petugas</h3>
                    <table class="table">
                        <thead><tr><th>Petugas</th><th class="text-right">Sukses</th><th class="text-right">Gagal</th><th>Aktivitas</th></tr></thead>
                        <tbody>
                        @forelse ($byOfficer as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td><td class="text-right">{{ $row['success'] }}</td><td class="text-right">{{ $row['failed'] }}</td>
                                <td class="text-xs whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($row['first_at'])->format('H:i') }} – {{ \Illuminate\Support\Carbon::parse($row['last_at'])->format('H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-slate-400">Belum ada scan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    @if ($rows)
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif

    @if ($reverting)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-10" wire:keydown.escape.window="$set('revertingId', null)">
            <form wire:submit="revert" class="card w-full max-w-lg p-6">
                <h2 class="text-lg font-semibold text-slate-900">Batalkan scan?</h2>
                <dl class="mt-4 grid grid-cols-3 gap-x-3 gap-y-1 rounded-lg bg-slate-50 p-4 text-sm">
                    <dt class="text-slate-500">Undangan</dt><dd class="col-span-2 font-medium">{{ $reverting->invitation?->guest?->name }}</dd>
                    <dt class="text-slate-500">Scan</dt><dd class="col-span-2">{{ $reverting->modeLabel() }} · {{ $reverting->attendee_count }} orang</dd>
                    <dt class="text-slate-500">Waktu</dt><dd class="col-span-2">{{ $reverting->happenedAt()->format('d/m H:i:s') }}</dd>
                    <dt class="text-slate-500">Petugas</dt><dd class="col-span-2">{{ $reverting->user?->name }}</dd>
                </dl>
                <p class="mt-4 text-sm text-slate-600">
                    {{ $reverting->task->value === 'consumption' ? 'Paket konsumsi dari scan ini dikembalikan, sehingga tamu dapat mengambil lagi.' : 'Kehadiran dari scan ini dihapus, sehingga tamu dapat dipindai ulang.' }}
                    Riwayat scan tetap disimpan dengan tanda "Dibatalkan admin". HP petugas menerima perubahan ini saat sinkronisasi berikutnya.
                </p>
                <label class="label mt-4">Alasan pembatalan</label>
                <input wire:model="revertReason" class="input" placeholder="Mis. salah pilih tamu" autofocus>
                @error('revertReason') <p class="error">{{ $message }}</p> @enderror
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('revertingId', null)" class="btn btn-secondary">Tidak</button>
                    <button type="submit" class="btn btn-danger">Batalkan scan</button>
                </div>
            </form>
        </div>
    @endif
</div>
