<div>
    <x-event-nav :event="$event" />

    @php($guest = $invitation->guest)
    <a href="{{ route('events.guests', $event) }}" class="text-xs font-medium text-brand-600 hover:underline" wire:navigate>&larr; Daftar tamu</a>

    <div class="mt-3 grid gap-6 lg:grid-cols-3">
        <div class="card p-5 text-center">
            <div class="mx-auto w-fit rounded-lg border border-slate-200 bg-white p-2 {{ $invitation->status->value === 'revoked' ? 'opacity-30' : '' }}">{!! $qrSvg !!}</div>
            <p class="mt-3 font-mono text-lg font-semibold tracking-widest text-slate-900">{{ $invitation->code }}</p>
            <p class="text-xs text-slate-500">Kode manual bila QR tidak terbaca</p>
            @if ($invitation->status->value === 'revoked')
                <p class="mt-2 badge bg-rose-100 text-rose-800">Undangan dicabut</p>
            @endif

            <div class="mt-4 grid grid-cols-2 gap-2">
                <a href="{{ route('events.invitations.qr', [$event, $invitation, 'png']) }}" class="btn btn-secondary btn-sm">Unduh PNG</a>
                <a href="{{ route('events.invitations.qr', [$event, $invitation, 'svg']) }}" class="btn btn-secondary btn-sm">Unduh SVG</a>
                <a href="{{ route('events.invitations.print', ['event' => $event, 'ids' => $invitation->id]) }}" target="_blank" class="btn btn-secondary btn-sm">Cetak kartu</a>
                <a href="{{ route('events.invitations.labels', ['event' => $event, 'ids' => $invitation->id]) }}" target="_blank" class="btn btn-secondary btn-sm">Label undangan</a>
                <a href="{{ $publicUrl }}" target="_blank" class="btn btn-secondary btn-sm">Halaman tamu</a>
            </div>

            <div x-data="{ copied: false }" class="mt-3">
                <button type="button" class="btn btn-ghost btn-sm w-full"
                        @click="navigator.clipboard.writeText(@js($publicUrl)); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-show="!copied">Salin tautan undangan</span><span x-show="copied" x-cloak>Tersalin ✓</span>
                </button>
                @if ($guest->phone)
                    @php($waNumber = preg_replace('/^0/', '62', preg_replace('/\D/', '', $guest->phone)))
                    @php($waText = "Yth. {$guest->name},\nAnda diundang pada {$event->name} ({$event->starts_at->translatedFormat('d F Y, H:i')}".($event->venue ? ", {$event->venue}" : '')."). Tunjukkan QR pada tautan berikut saat kedatangan:\n{$publicUrl}")
                    <a href="https://wa.me/{{ $waNumber }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm w-full text-emerald-700">Bagikan via WhatsApp</a>
                @endif
            </div>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-semibold text-slate-900">{{ $guest->name }}</h2>
                        <p class="text-sm text-slate-500">
                            {{ $guest->category?->name ?? 'Tanpa kategori' }}
                            @if ($guest->phone) · {{ $guest->phone }} @endif
                            @if ($guest->email) · {{ $guest->email }} @endif
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <button wire:click="regenerate" wire:confirm="Terbitkan QR baru? QR lama yang sudah dibagikan tidak akan berlaku lagi." class="btn btn-secondary btn-sm">Terbitkan ulang QR</button>
                        <button wire:click="toggleRevoke" wire:confirm="{{ $invitation->status->value === 'active' ? 'Cabut undangan ini? QR akan ditolak scanner.' : 'Aktifkan kembali undangan ini?' }}" class="btn btn-sm {{ $invitation->status->value === 'active' ? 'btn-danger' : 'btn-primary' }}">
                            {{ $invitation->status->value === 'active' ? 'Cabut undangan' : 'Aktifkan' }}
                        </button>
                    </div>
                </div>

                @if ($fields->isNotEmpty())
                    <dl class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                        @foreach ($fields as $field)
                            <div class="flex justify-between gap-3 border-b border-slate-100 py-1">
                                <dt class="text-slate-500">{{ $field->label }}</dt>
                                <dd class="text-right font-medium text-slate-800">{{ $values[$field->id] ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                <form wire:submit="saveExpiry" class="mt-4 flex flex-wrap items-end gap-2">
                    <div>
                        <label class="label">Berlaku sampai (opsional)</label>
                        <input type="datetime-local" wire:model="expiresAt" class="input">
                    </div>
                    <button class="btn btn-secondary">Simpan</button>
                    @error('expiresAt') <p class="error w-full">{{ $message }}</p> @enderror
                </form>
            </div>

            <div class="card overflow-x-auto">
                <div class="px-5 pt-5 pb-3">
                    <h2 class="font-semibold text-slate-900">Anggota undangan ({{ $invitation->attendees->count() }} orang)</h2>
                    <p class="text-xs text-slate-500">Check-in manual dipakai bila tamu tidak membawa QR. Tercatat atas nama Anda.</p>
                </div>
                <table class="table">
                    <thead><tr><th>Nama</th><th>Status</th><th>Pertama hadir</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($invitation->attendees as $attendee)
                        <tr wire:key="att-{{ $attendee->id }}">
                            <td><span class="font-medium">{{ $attendee->name }}</span> @if ($attendee->relationship)<span class="text-xs text-slate-500">({{ $attendee->relationship }})</span>@endif</td>
                            <td><span class="badge {{ $attendee->presence_status->badgeClasses() }}">{{ $attendee->presence_status->label() }}</span></td>
                            <td>{{ $attendee->first_checked_in_at?->format('d/m H:i:s') ?? '—' }}</td>
                            <td class="text-right whitespace-nowrap">
                                @if ($attendee->presence_status->value === 'inside')
                                    <button wire:click="manualMovement({{ $attendee->id }}, 'out')" class="btn btn-secondary btn-sm">Izin keluar</button>
                                @else
                                    <button wire:click="manualMovement({{ $attendee->id }}, 'in')" class="btn btn-secondary btn-sm">Check-in manual</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="card overflow-x-auto">
                <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Riwayat keluar-masuk</h2>
                <table class="table">
                    <thead><tr><th>Waktu</th><th>Nama</th><th>Arah</th><th>Gate</th><th>Petugas</th></tr></thead>
                    <tbody>
                    @forelse ($movements as $movement)
                        <tr>
                            <td class="whitespace-nowrap">{{ $movement->occurred_at->format('d/m H:i:s') }}</td>
                            <td>{{ $movement->attendee?->name }}</td>
                            <td><span class="badge {{ $movement->direction->value === 'in' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $movement->direction->label() }}</span></td>
                            <td>{{ $movement->gate?->name ?? 'Manual' }}</td>
                            <td>{{ $movement->officer?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-slate-400">Belum ada pergerakan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
