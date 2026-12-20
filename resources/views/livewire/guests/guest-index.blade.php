<div>
    <x-event-nav :event="$event" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">{{ number_format($total) }} tamu terdaftar. Setiap tamu otomatis mendapat satu QR undangan.</p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('events.invitations.print', $event) }}" target="_blank" class="btn btn-secondary">Cetak Semua QR</a>
            <a href="{{ route('events.invitations.labels', $event) }}" target="_blank" class="btn btn-secondary">Cetak Label Undangan</a>
            <a href="{{ route('events.guests.import', $event) }}" class="btn btn-secondary" wire:navigate>Impor Excel</a>
            <button wire:click="create" class="btn btn-primary">+ Tambah Tamu</button>
        </div>
    </div>

    <div class="card mb-4 grid gap-3 p-4 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama, kode, telepon, anggota, NIM…" class="input">
        <select wire:model.live="category" class="input">
            <option value="">Semua kategori</option>
            @foreach ($categories as $item)
                <option value="{{ $item->id }}">{{ $item->name }}</option>
            @endforeach
            <option value="none">Tanpa kategori</option>
        </select>
        <select wire:model.live="presence" class="input">
            <option value="">Semua status kehadiran</option>
            <option value="present">Sudah hadir (minimal 1 orang)</option>
            <option value="partial">Hadir sebagian</option>
            <option value="absent">Belum hadir</option>
        </select>
    </div>

    @if (count($selected) > 0)
        <div class="mb-3 flex flex-wrap items-center gap-3 rounded-lg border border-brand-100 bg-brand-50 px-4 py-2 text-sm">
            <span class="font-medium text-brand-800">{{ count($selected) }} dipilih</span>
            <button wire:click="printSelected" class="btn btn-secondary btn-sm">Cetak QR terpilih</button>
            <button wire:click="printSelected('labels')" class="btn btn-secondary btn-sm">Label undangan terpilih</button>
            <button wire:click="deleteSelected" wire:confirm="Hapus {{ count($selected) }} tamu terpilih beserta undangan dan riwayat kehadirannya?" class="btn btn-danger btn-sm">Hapus terpilih</button>
            <button wire:click="$set('selected', [])" class="btn btn-ghost btn-sm">Batal</button>
        </div>
    @endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
            <tr>
                <th class="w-8"></th>
                <th>Nama / Kode</th>
                <th>Kategori</th>
                @foreach ($listFields as $field)
                    <th>{{ $field->label }}</th>
                @endforeach
                <th>Anggota undangan</th>
                <th>Hadir</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($guests as $guest)
                @php($attendees = $guest->invitation?->attendees ?? collect())
                @php($present = $attendees->whereNotNull('first_checked_in_at')->count())
                @php($values = $guest->fieldValueMap())
                <tr wire:key="guest-{{ $guest->id }}">
                    <td><input type="checkbox" value="{{ $guest->id }}" wire:model.live="selected" class="rounded border-slate-300"></td>
                    <td>
                        @if ($guest->invitation)
                            <a href="{{ route('events.invitations.show', [$event, $guest->invitation]) }}" class="font-medium text-slate-900 hover:text-brand-600" wire:navigate>{{ $guest->name }}</a>
                            <p class="font-mono text-xs text-slate-500">{{ $guest->invitation->code }}</p>
                        @else
                            <span class="font-medium">{{ $guest->name }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($guest->category)
                            <span class="badge text-white" style="background: {{ $guest->category->color }}">{{ $guest->category->name }}</span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    @foreach ($listFields as $field)
                        <td>{{ $values[$field->id] ?? '—' }}</td>
                    @endforeach
                    <td class="max-w-xs">
                        <div class="flex flex-wrap gap-1">
                            @if (! $event->named_attendees)
                                <span class="text-slate-600">{{ $attendees->count() }} orang</span>
                            @else
                            @foreach ($attendees as $attendee)
                                <span class="badge {{ $attendee->presence_status->badgeClasses() }}" title="{{ $attendee->presence_status->label() }}">{{ $attendee->name }}</span>
                            @endforeach
                            @endif
                        </div>
                    </td>
                    <td class="whitespace-nowrap font-medium {{ $present === 0 ? 'text-slate-400' : ($present === $attendees->count() ? 'text-emerald-700' : 'text-amber-700') }}">{{ $present }} / {{ $attendees->count() }}</td>
                    <td class="text-right whitespace-nowrap">
                        <button wire:click="edit({{ $guest->id }})" class="btn btn-secondary btn-sm">Ubah</button>
                        <button wire:click="delete({{ $guest->id }})" wire:confirm="Hapus tamu {{ $guest->name }} beserta undangan dan riwayat kehadirannya?" class="btn btn-ghost btn-sm text-rose-600">Hapus</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ 6 + $listFields->count() }}" class="py-10 text-center text-slate-500">Belum ada tamu. Tambahkan manual atau impor dari Excel.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $guests->links() }}</div>

    {{-- Guest form modal --}}
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-10" wire:keydown.escape.window="$set('showForm', false)">
            <form wire:submit="save" class="card w-full max-w-2xl p-6">
                <div class="mb-5 flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-slate-900">{{ $editingId ? 'Ubah Tamu' : 'Tambah Tamu' }}</h2>
                    <button type="button" wire:click="$set('showForm', false)" class="btn btn-ghost btn-sm" aria-label="Tutup">✕</button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label">Nama tamu / nama undangan</label>
                        <input wire:model="form.name" class="input" placeholder="Keluarga Bapak Budi">
                        @error('form.name') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label">Telepon</label>
                        <input wire:model="form.phone" class="input" inputmode="tel">
                        @error('form.phone') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label">Email</label>
                        <input wire:model="form.email" type="email" class="input">
                        @error('form.email') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Kategori</label>
                        <select wire:model="form.guest_category_id" class="input">
                            <option value="">— tanpa kategori —</option>
                            @foreach ($categories as $item)
                                <option value="{{ $item->id }}">{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    @foreach ($fields as $field)
                        <div wire:key="field-input-{{ $field->id }}" class="{{ $field->field_type->value === 'textarea' ? 'sm:col-span-2' : '' }}">
                            <label class="label">{{ $field->label }} @if ($field->is_required)<span class="text-rose-600">*</span>@endif</label>
                            @switch($field->field_type->value)
                                @case('select')
                                    <select wire:model="fieldValues.{{ $field->id }}" class="input">
                                        <option value="">— pilih —</option>
                                        @foreach ($field->options ?? [] as $option)
                                            <option value="{{ $option }}">{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    @break
                                @case('textarea')
                                    <textarea wire:model="fieldValues.{{ $field->id }}" rows="2" class="input"></textarea>
                                    @break
                                @case('number')
                                    <input type="number" step="any" wire:model="fieldValues.{{ $field->id }}" class="input">
                                    @break
                                @case('date')
                                    <input type="date" wire:model="fieldValues.{{ $field->id }}" class="input">
                                    @break
                                @default
                                    <input wire:model="fieldValues.{{ $field->id }}" class="input">
                            @endswitch
                            @error('fieldValues.'.$field->id) <p class="error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>

                @if (! $event->named_attendees)
                <div class="mt-6 rounded-lg border border-slate-200 p-4">
                    <label class="label" for="attendee-count">Jumlah orang dalam undangan</label>
                    <input id="attendee-count" type="number" min="1" max="{{ $event->max_attendees_per_invitation }}" wire:model="attendeeCount" class="input w-32">
                    <p class="mt-1 text-xs text-slate-500">Nama pendamping tidak perlu dicatat. Petugas memilih jumlah yang hadir saat scan (maksimal {{ $event->max_attendees_per_invitation }} orang).</p>
                    @error('attendeeCount') <p class="error">{{ $message }}</p> @enderror
                    @error('attendees') <p class="error">{{ $message }}</p> @enderror
                </div>
                @else
                <div class="mt-6 rounded-lg border border-slate-200 p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <div>
                            <h3 class="font-medium text-slate-900">Anggota undangan ({{ count($attendees) }} orang)</h3>
                            <p class="text-xs text-slate-500">Satu QR berlaku untuk semua nama di bawah. Kosongkan untuk undangan 1 orang atas nama tamu.</p>
                        </div>
                        <button type="button" wire:click="addAttendee" class="btn btn-secondary btn-sm">+ Anggota</button>
                    </div>
                    @error('attendees') <p class="error mb-2">{{ $message }}</p> @enderror
                    <div class="space-y-2">
                        @foreach ($attendees as $index => $attendee)
                            <div wire:key="attendee-{{ $index }}-{{ $attendee['id'] ?? 'new' }}" class="flex items-center gap-2">
                                <span class="w-5 text-right text-xs text-slate-400">{{ $index + 1 }}.</span>
                                <input wire:model="attendees.{{ $index }}.name" class="input" placeholder="Nama lengkap">
                                <input wire:model="attendees.{{ $index }}.relationship" class="input w-40" placeholder="Hubungan">
                                @if ($attendee['locked'])
                                    <span class="badge bg-emerald-100 text-emerald-800" title="Sudah tercatat hadir, tidak dapat dihapus">hadir</span>
                                @else
                                    <button type="button" wire:click="removeAttendee({{ $index }})" class="btn btn-ghost btn-sm text-rose-600" aria-label="Hapus anggota">✕</button>
                                @endif
                            </div>
                            @error('attendees.'.$index.'.name') <p class="error ml-7">{{ $message }}</p> @enderror
                        @endforeach
                    </div>
                </div>
                @endif

                <div class="mt-4">
                    <label class="label">Catatan</label>
                    <textarea wire:model="form.notes" rows="2" class="input"></textarea>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="btn btn-secondary">Batal</button>
                    <button class="btn btn-primary" wire:loading.attr="disabled">Simpan</button>
                </div>
            </form>
        </div>
    @endif
</div>
