<div>
    <x-event-nav :event="$event" />

    <div class="mb-6 flex flex-wrap gap-2">
        @foreach (['fields' => 'Field Tamu', 'categories' => 'Kategori', 'gates' => 'Gate / Pintu', 'members' => 'Tim & Petugas', 'devices' => 'HP Petugas'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                    class="btn btn-sm {{ $tab === $key ? 'btn-primary' : 'btn-secondary' }}">{{ $label }}</button>
        @endforeach
    </div>

    {{-- Custom fields --}}
    @if ($tab === 'fields')
        <div class="grid gap-6 lg:grid-cols-5">
            <div class="card overflow-x-auto lg:col-span-3">
                <div class="px-5 pt-5 pb-3">
                    <h2 class="font-semibold text-slate-900">Field tambahan</h2>
                    <p class="text-xs text-slate-500">Data khusus tiap tamu, misalnya NIM, fakultas, atau instansi. Nama, telepon, email, dan kategori sudah tersedia.</p>
                </div>
                <table class="table">
                    <thead><tr><th>Label</th><th>Kunci impor</th><th>Tipe</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($fields as $field)
                        <tr wire:key="field-{{ $field->id }}">
                            <td>
                                <span class="font-medium text-slate-900">{{ $field->label }}</span>
                                @if ($field->is_required)<span class="badge ml-1 bg-rose-50 text-rose-700">wajib</span>@endif
                                @if ($field->options)<p class="text-xs text-slate-500">{{ implode(', ', $field->options) }}</p>@endif
                            </td>
                            <td><code class="text-xs">{{ $field->key }}</code></td>
                            <td>{{ $field->field_type->label() }}</td>
                            <td class="text-right whitespace-nowrap">
                                <button wire:click="moveField({{ $field->id }}, -1)" class="btn btn-ghost btn-sm" title="Naik">↑</button>
                                <button wire:click="moveField({{ $field->id }}, 1)" class="btn btn-ghost btn-sm" title="Turun">↓</button>
                                <button wire:click="editField({{ $field->id }})" class="btn btn-secondary btn-sm">Ubah</button>
                                <button wire:click="deleteField({{ $field->id }})" wire:confirm="Hapus field {{ $field->label }}? Nilai field ini pada semua tamu ikut terhapus." class="btn btn-ghost btn-sm text-rose-600">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-slate-400">Belum ada field tambahan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <form wire:submit="saveField" class="card space-y-4 p-5 lg:col-span-2">
                <h2 class="font-semibold text-slate-900">{{ $editingFieldId ? 'Ubah field' : 'Tambah field' }}</h2>
                <div>
                    <label class="label">Label</label>
                    <input wire:model.live.debounce.400ms="fieldLabel" class="input" placeholder="Program Studi">
                    @error('fieldLabel') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Kunci (nama kolom saat impor Excel)</label>
                    <input wire:model="fieldKey" class="input font-mono" placeholder="program_studi">
                    @error('fieldKey') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Tipe</label>
                    <select wire:model.live="fieldType" class="input">
                        @foreach ($fieldTypes as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($fieldType === 'select')
                    <div>
                        <label class="label">Pilihan (satu per baris)</label>
                        <textarea wire:model="fieldOptions" rows="4" class="input"></textarea>
                        @error('fieldOptions') <p class="error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="fieldRequired" class="rounded border-slate-300"> Wajib diisi
                </label>
                <div class="flex justify-end gap-2">
                    @if ($editingFieldId)
                        <button type="button" wire:click="cancelField" class="btn btn-secondary">Batal</button>
                    @endif
                    <button class="btn btn-primary">Simpan field</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Categories --}}
    @if ($tab === 'categories')
        <div class="grid gap-6 lg:grid-cols-5">
            <div class="card overflow-x-auto lg:col-span-3">
                <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Kategori tamu</h2>
                <table class="table">
                    <thead><tr><th>Nama</th><th>Tamu</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($categories as $category)
                        <tr wire:key="category-{{ $category->id }}">
                            <td>
                                <div class="flex items-center gap-2">
                                    <span class="size-3 shrink-0 rounded-full" style="background: {{ $category->color }}"></span>
                                    <input value="{{ $category->name }}" class="input py-1" wire:change="renameCategory({{ $category->id }}, $event.target.value)">
                                </div>
                            </td>
                            <td>{{ $category->guests_count }}</td>
                            <td class="text-right">
                                <button wire:click="deleteCategory({{ $category->id }})" wire:confirm="Hapus kategori {{ $category->name }}?" class="btn btn-ghost btn-sm text-rose-600">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-slate-400">Belum ada kategori.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <form wire:submit="addCategory" class="card space-y-4 p-5 lg:col-span-2">
                <h2 class="font-semibold text-slate-900">Tambah kategori</h2>
                <div>
                    <label class="label">Nama</label>
                    <input wire:model="categoryName" class="input" placeholder="VIP">
                    @error('categoryName') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Warna</label>
                    <input type="color" wire:model="categoryColor" class="h-10 w-20 rounded border border-slate-300">
                </div>
                <div class="flex justify-end"><button class="btn btn-primary">Tambah</button></div>
            </form>
        </div>
    @endif

    {{-- Gates --}}
    @if ($tab === 'gates')
        <div class="grid gap-6 lg:grid-cols-5">
            <div class="card overflow-x-auto lg:col-span-3">
                <h2 class="px-5 pt-5 pb-3 font-semibold text-slate-900">Gate / pintu check-in</h2>
                <table class="table">
                    <thead><tr><th>Nama</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($gates as $gate)
                        <tr wire:key="gate-{{ $gate->id }}">
                            <td class="font-medium">{{ $gate->name }}</td>
                            <td><span class="badge {{ $gate->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $gate->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="text-right whitespace-nowrap">
                                <button wire:click="toggleGate({{ $gate->id }})" class="btn btn-secondary btn-sm">{{ $gate->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                <button wire:click="deleteGate({{ $gate->id }})" wire:confirm="Hapus gate {{ $gate->name }}?" class="btn btn-ghost btn-sm text-rose-600">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-slate-400">Belum ada gate.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <form wire:submit="addGate" class="card space-y-4 p-5 lg:col-span-2">
                <h2 class="font-semibold text-slate-900">Tambah gate</h2>
                <div>
                    <label class="label">Nama</label>
                    <input wire:model="gateName" class="input" placeholder="Pintu Timur">
                    @error('gateName') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end"><button class="btn btn-primary">Tambah</button></div>
            </form>
        </div>
    @endif

    {{-- Members --}}
    @if ($tab === 'members')
        <div class="grid gap-6 lg:grid-cols-5">
            <div class="card overflow-x-auto lg:col-span-3">
                <div class="px-5 pt-5 pb-3">
                    <h2 class="font-semibold text-slate-900">Tim event</h2>
                    <p class="text-xs text-slate-500">Administrator selalu memiliki akses ke semua event.</p>
                </div>
                <table class="table">
                    <thead><tr><th>Nama</th><th>Peran di event</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($members as $member)
                        <tr wire:key="member-{{ $member->id }}">
                            <td><span class="font-medium">{{ $member->user->name }}</span><p class="text-xs text-slate-500">{{ $member->user->email }}</p></td>
                            <td>{{ $member->role->label() }}</td>
                            <td class="text-right">
                                <button wire:click="removeMember({{ $member->id }})" wire:confirm="Lepas {{ $member->user->name }} dari event ini?" class="btn btn-ghost btn-sm text-rose-600">Lepas</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-slate-400">Belum ada anggota tim.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <form wire:submit="addMember" class="card space-y-4 p-5 lg:col-span-2">
                <h2 class="font-semibold text-slate-900">Tugaskan pengguna</h2>
                <div>
                    <label class="label">Pengguna</label>
                    <select wire:model="memberUserId" class="input">
                        <option value="">— pilih —</option>
                        @foreach ($availableUsers as $user)
                            <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->role->label() }})</option>
                        @endforeach
                    </select>
                    @error('memberUserId') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Peran</label>
                    <select wire:model="memberRole" class="input">
                        @foreach ($memberRoles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    @error('memberRole') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end"><button class="btn btn-primary">Tugaskan</button></div>
                @can('admin')
                    <p class="text-xs text-slate-500">Akun baru dibuat di menu <a href="{{ route('admin.users') }}" class="text-brand-600 hover:underline" wire:navigate>Pengguna</a>.</p>
                @endcan
            </form>
        </div>
    @endif

    {{-- Phones --}}
    @if ($tab === 'devices')
        <div class="card mb-6 p-5 text-sm">
            <h2 class="font-semibold text-slate-900">Pasang aplikasi petugas (Android)</h2>
            <ol class="mt-2 list-decimal space-y-1 pl-5 text-slate-600">
                <li>Di HP petugas, buka <span class="font-mono text-slate-900">{{ url('/presensi-petugas.apk') }}</span> lalu pasang.</li>
                <li>Login memakai akun petugas. Alamat server: <span class="font-mono text-slate-900">{{ url('/') }}</span></li>
                <li>Pilih event dan tugas, lalu tunggu data tamu selesai diunduh sebelum acara.</li>
            </ol>
            @if (in_array(request()->getHost(), ['localhost', '127.0.0.1']))
                <p class="mt-2 text-xs text-amber-700">Anda membuka halaman ini lewat localhost. Di HP, ganti localhost dengan alamat IP laptop ini.</p>
            @endif
        </div>
        <div class="card overflow-x-auto">
            <div class="px-5 pt-5 pb-3">
                <h2 class="font-semibold text-slate-900">HP petugas</h2>
                <p class="text-xs text-slate-500">HP muncul di sini setelah petugas memilih tugas di aplikasi. Tugas konsumsi hanya boleh dipegang satu HP.</p>
            </div>
            <table class="table">
                <thead><tr><th>HP</th><th>Tugas</th><th>Unduh terakhir</th><th>Sinkron terakhir</th><th>Belum terkirim</th><th></th></tr></thead>
                <tbody>
                @forelse ($devices as $device)
                    <tr wire:key="device-{{ $device->id }}">
                        <td><span class="font-medium">{{ $device->name }}</span><p class="text-xs text-slate-500">{{ $device->user?->name }}</p></td>
                        <td>{{ $device->task?->label() }} @if ($device->gate) · {{ $device->gate->name }} @endif @if ($device->released_at)<span class="badge bg-slate-100 text-slate-600">Dilepas</span>@endif</td>
                        <td>{{ $device->last_downloaded_at?->format('d/m H:i:s') ?? '—' }}</td>
                        <td>{{ $device->last_synced_at?->format('d/m H:i:s') ?? '—' }}</td>
                        <td>{{ $device->pending_count }}</td>
                        <td class="text-right">
                            @unless ($device->released_at)
                                <button wire:click="releaseDevice({{ $device->id }})" wire:confirm="Lepas {{ $device->name }}? Pastikan HP ini tidak dipakai lagi. Bila tetap dipakai, konsumsi bisa diambil dua kali." class="btn btn-ghost btn-sm text-rose-600">Lepas</button>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-slate-400">Belum ada HP yang bertugas.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
