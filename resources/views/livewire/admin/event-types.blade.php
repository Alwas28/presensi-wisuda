<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Jenis Event</h1>
            <p class="mt-1 text-sm text-slate-500">Template field dan kategori yang disalin saat event baru dibuat. Setiap event tetap bisa disesuaikan.</p>
        </div>
        <button wire:click="create" class="btn btn-primary">+ Jenis Event</button>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($types as $type)
            <div class="card p-5" wire:key="type-{{ $type->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="font-semibold text-slate-900">{{ $type->name }}</h2>
                        <p class="font-mono text-xs text-slate-400">{{ $type->code }} · {{ $type->events_count }} event</p>
                    </div>
                    <div class="flex gap-1">
                        <button wire:click="edit({{ $type->id }})" class="btn btn-secondary btn-sm">Ubah</button>
                        @if ($type->events_count === 0)
                            <button wire:click="delete({{ $type->id }})" wire:confirm="Hapus jenis event {{ $type->name }}?" class="btn btn-ghost btn-sm text-rose-600">Hapus</button>
                        @endif
                    </div>
                </div>
                @if ($type->description)<p class="mt-2 text-sm text-slate-600">{{ $type->description }}</p>@endif
                <div class="mt-3 flex flex-wrap gap-1">
                    @foreach ($type->field_template ?? [] as $field)
                        <span class="badge bg-brand-50 text-brand-700">{{ $field['label'] }}</span>
                    @endforeach
                </div>
                @if ($type->category_template)
                    <p class="mt-2 text-xs text-slate-500">Kategori: {{ implode(', ', $type->category_template) }}</p>
                @endif
            </div>
        @endforeach
    </div>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-10">
            <form wire:submit="save" class="card w-full max-w-3xl space-y-4 p-6">
                <h2 class="text-lg font-semibold">{{ $editingId ? 'Ubah Jenis Event' : 'Jenis Event Baru' }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Nama</label>
                        <input wire:model="name" class="input" placeholder="Wisuda">
                        @error('name') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label">Kode</label>
                        <input wire:model="code" class="input font-mono" placeholder="wisuda">
                        @error('code') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="label">Deskripsi</label>
                    <input wire:model="description" class="input">
                </div>
                <div>
                    <label class="label">Kategori tamu default (pisahkan dengan koma)</label>
                    <input wire:model="categories" class="input" placeholder="Wisudawan, Pendamping, VIP">
                </div>

                <div class="rounded-lg border border-slate-200 p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <h3 class="font-medium">Field tambahan</h3>
                        <button type="button" wire:click="addField" class="btn btn-secondary btn-sm">+ Field</button>
                    </div>
                    <div class="space-y-3">
                        @forelse ($fields as $index => $field)
                            <div wire:key="tf-{{ $index }}" class="grid items-start gap-2 sm:grid-cols-12">
                                <div class="sm:col-span-3">
                                    <input wire:model="fields.{{ $index }}.label" class="input" placeholder="Label">
                                    @error('fields.'.$index.'.label') <p class="error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-3">
                                    <input wire:model="fields.{{ $index }}.key" class="input font-mono" placeholder="kunci (otomatis)">
                                    @error('fields.'.$index.'.key') <p class="error">{{ $message }}</p> @enderror
                                </div>
                                <select wire:model.live="fields.{{ $index }}.field_type" class="input sm:col-span-2">
                                    @foreach ($fieldTypes as $type)
                                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                    @endforeach
                                </select>
                                <input wire:model="fields.{{ $index }}.options" class="input sm:col-span-2 {{ $field['field_type'] === 'select' ? '' : 'invisible' }}" placeholder="Pilihan, koma">
                                <label class="flex items-center gap-1 pt-2 text-xs sm:col-span-1"><input type="checkbox" wire:model="fields.{{ $index }}.is_required" class="rounded border-slate-300"> Wajib</label>
                                <button type="button" wire:click="removeField({{ $index }})" class="btn btn-ghost btn-sm text-rose-600 sm:col-span-1">✕</button>
                            </div>
                        @empty
                            <p class="text-sm text-slate-400">Belum ada field.</p>
                        @endforelse
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="btn btn-secondary">Batal</button>
                    <button class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    @endif
</div>
