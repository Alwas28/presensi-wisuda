<div class="mx-auto max-w-3xl">
    <a href="{{ $event ? route('events.show', $event) : route('events.index') }}" class="text-xs font-medium text-brand-600 hover:underline" wire:navigate>&larr; Kembali</a>
    <h1 class="mt-1 mb-6 text-2xl font-semibold text-slate-900">{{ $event ? 'Ubah Event' : 'Event Baru' }}</h1>

    <form wire:submit="save" class="card space-y-5 p-6">
        <div>
            <label class="label" for="name">Nama event</label>
            <input id="name" wire:model="name" class="input" placeholder="Wisuda Periode I Tahun 2026">
            @error('name') <p class="error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="label" for="type">Jenis event</label>
                <select id="type" wire:model="event_type_id" class="input">
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->name }}</option>
                    @endforeach
                </select>
                @if (! $event)
                    <p class="mt-1 text-xs text-slate-500">Field tambahan dan kategori tamu dari template jenis ini akan disalin otomatis.</p>
                @endif
                @error('event_type_id') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="venue">Lokasi</label>
                <input id="venue" wire:model="venue" class="input" placeholder="Auditorium Kampus">
                @error('venue') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="starts_at">Mulai</label>
                <input id="starts_at" type="datetime-local" wire:model="starts_at" class="input">
                @error('starts_at') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label" for="ends_at">Selesai</label>
                <input id="ends_at" type="datetime-local" wire:model="ends_at" class="input">
                @error('ends_at') <p class="error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label class="label" for="description">Deskripsi</label>
            <textarea id="description" wire:model="description" rows="3" class="input" placeholder="Informasi acara yang tampil di halaman undangan tamu"></textarea>
            @error('description') <p class="error">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="label" for="status">Status</label>
                <select id="status" wire:model="status" class="input">
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Scanner hanya menerima check-in saat status <strong>Aktif</strong>.</p>
            </div>
            <div>
                <span class="label">Aturan masuk ulang</span>
                <label class="mt-2 flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="allow_reentry" class="mt-0.5 rounded border-slate-300">
                    <span>Izinkan tamu yang izin keluar untuk masuk kembali</span>
                </label>
            </div>
            <div>
                <label class="label" for="max_attendees">Maksimal orang per undangan</label>
                <input id="max_attendees" type="number" min="1" max="50" wire:model="max_attendees_per_invitation" class="input">
                <p class="mt-1 text-xs text-slate-500">Juga menjadi batas paket konsumsi per undangan (1 orang = 1 paket).</p>
                @error('max_attendees_per_invitation') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <span class="label">Nama orang dalam undangan</span>
                <label class="mt-2 flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="named_attendees" class="mt-0.5 rounded border-slate-300">
                    <span>Catat nama setiap orang (mis. anggota keluarga)</span>
                </label>
                <p class="mt-1 text-xs text-slate-500">Matikan untuk wisuda: cukup nama peserta wisuda dan jumlah orang. Petugas memilih "1 orang" atau "2 orang" saat scan.</p>
            </div>
        </div>

        <div class="flex items-center justify-between border-t border-slate-100 pt-5">
            <div>
                @if ($event)
                    @can('admin')
                        <button type="button" wire:click="delete" wire:confirm="Hapus event ini beserta seluruh tamu, undangan, dan data kehadirannya? Tindakan ini tidak dapat dibatalkan." class="btn btn-ghost text-rose-600">Hapus event</button>
                    @endcan
                @endif
            </div>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Simpan</button>
        </div>
    </form>
</div>
