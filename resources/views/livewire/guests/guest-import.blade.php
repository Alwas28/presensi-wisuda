<div>
    <x-event-nav :event="$event" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card space-y-4 p-5">
            <h2 class="font-semibold text-slate-900">1. Unduh template</h2>
            <p class="text-sm text-slate-600">Template sudah memuat kolom field tambahan event ini. Isi satu baris per undangan.</p>
            <a href="{{ route('events.guests.template', $event) }}" class="btn btn-secondary w-full">Unduh template Excel</a>
            <div class="rounded-lg bg-slate-50 p-3 text-xs leading-relaxed text-slate-600">
                <p class="mb-1 font-semibold text-slate-700">Kolom:</p>
                <p><code>nama</code> (wajib), <code>telepon</code>, <code>email</code>, <code>kategori</code>, <code>{{ $event->named_attendees ? 'anggota' : 'jumlah' }}</code>@foreach ($fields as $field), <code>{{ $field->key }}</code>@if ($field->is_required)*@endif @endforeach, <code>catatan</code></p>
                @if ($event->named_attendees)
                    <p class="mt-2"><strong>anggota</strong>: nama setiap orang dalam satu QR, dipisah titik koma. Contoh: <em>Budi; Siti (istri); Rina (anak)</em>. Kosongkan untuk undangan 1 orang.</p>
                @else
                    <p class="mt-2"><strong>jumlah</strong>: jumlah orang dalam satu QR, 1 sampai {{ $event->max_attendees_per_invitation }}. Kosongkan untuk {{ $event->max_attendees_per_invitation }} orang. Nama pendamping tidak perlu.</p>
                @endif
            </div>
        </div>

        <div class="card space-y-4 p-5 lg:col-span-2">
            <h2 class="font-semibold text-slate-900">2. Unggah & periksa</h2>

            @if ($preview === null)
                <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 px-6 py-10 text-center hover:border-brand-500">
                    <span class="text-sm font-medium text-slate-700">Pilih file .xlsx / .xls / .csv</span>
                    <span class="mt-1 text-xs text-slate-500">Maksimal 10 MB</span>
                    <input type="file" wire:model="file" accept=".xlsx,.xls,.csv" class="sr-only">
                </label>
                <div wire:loading wire:target="file" class="text-sm text-slate-500">Membaca file…</div>
                @error('file') <p class="error">{{ $message }}</p> @enderror
            @else
                <div class="flex flex-wrap items-center gap-3">
                    <span class="badge bg-emerald-100 px-3 py-1 text-sm text-emerald-800">{{ $preview['valid'] }} baris valid</span>
                    <span class="badge bg-rose-100 px-3 py-1 text-sm text-rose-800">{{ $preview['invalid'] }} baris bermasalah</span>
                    <label class="ml-auto flex items-center gap-2 text-sm text-slate-600">
                        <input type="checkbox" wire:model.live="onlyErrors" class="rounded border-slate-300"> Tampilkan yang bermasalah saja
                    </label>
                </div>

                <div class="max-h-[28rem] overflow-auto rounded-lg border border-slate-200">
                    <table class="table">
                        <thead class="sticky top-0"><tr><th>Baris</th><th>Nama</th><th>Kategori</th><th>{{ $event->named_attendees ? 'Anggota' : 'Jumlah' }}</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($preview['rows'] as $row)
                            @continue($onlyErrors && $row['errors'] === [])
                            <tr class="{{ $row['errors'] ? 'bg-rose-50/60' : '' }}">
                                <td>{{ $row['line'] }}</td>
                                <td>{{ $row['data']['name'] }}</td>
                                <td>{{ $row['data']['category'] }}</td>
                                <td class="text-xs">{{ $event->named_attendees ? ($row['data']['attendees'] ?: '(1 orang)') : ($row['data']['count'] ?? null ?: $event->max_attendees_per_invitation).' orang' }}</td>
                                <td>
                                    @if ($row['errors'])
                                        <ul class="list-disc pl-4 text-xs text-rose-700">
                                            @foreach ($row['errors'] as $error)<li>{{ $error }}</li>@endforeach
                                        </ul>
                                    @else
                                        <span class="text-xs font-medium text-emerald-700">OK</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap justify-end gap-2">
                    <button wire:click="resetImport" class="btn btn-secondary">Pilih file lain</button>
                    <button wire:click="import" wire:loading.attr="disabled" class="btn btn-primary" @disabled($preview['valid'] === 0)>
                        Impor {{ $preview['valid'] }} baris valid
                    </button>
                </div>
                @if ($preview['invalid'] > 0)
                    <p class="text-right text-xs text-slate-500">Baris bermasalah dilewati. Perbaiki di Excel lalu impor ulang khusus baris tersebut.</p>
                @endif
            @endif
        </div>
    </div>
</div>
