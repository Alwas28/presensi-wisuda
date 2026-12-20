<div>
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Pengguna</h1>
            <p class="mt-1 text-sm text-slate-500">Administrator mengelola semua event. Admin Event dan Petugas hanya mengakses event yang ditugaskan.</p>
        </div>
        <button wire:click="create" class="btn btn-primary">+ Pengguna</button>
    </div>

    <div class="card mb-4 p-4">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama atau email…" class="input sm:max-w-sm">
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Nama</th><th>Peran</th><th>Event ditugaskan</th><th>Status</th><th>Login terakhir</th><th></th></tr></thead>
            <tbody>
            @foreach ($users as $user)
                <tr wire:key="user-{{ $user->id }}">
                    <td><span class="font-medium text-slate-900">{{ $user->name }}</span><p class="text-xs text-slate-500">{{ $user->email }}</p></td>
                    <td>{{ $user->role->label() }}</td>
                    <td>{{ $user->isAdmin() ? 'Semua' : $user->events_count }}</td>
                    <td><span class="badge {{ $user->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                    <td class="text-xs">{{ $user->last_login_at?->diffForHumans() ?? '—' }}</td>
                    <td class="text-right"><button wire:click="edit({{ $user->id }})" class="btn btn-secondary btn-sm">Ubah</button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-10">
            <form wire:submit="save" class="card w-full max-w-lg space-y-4 p-6">
                <h2 class="text-lg font-semibold">{{ $editingId ? 'Ubah Pengguna' : 'Pengguna Baru' }}</h2>
                <div>
                    <label class="label">Nama</label>
                    <input wire:model="name" class="input">
                    @error('name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Email (untuk login)</label>
                    <input wire:model="email" type="email" class="input">
                    @error('email') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Peran</label>
                    <select wire:model="role" class="input">
                        @foreach ($roles as $item)
                            <option value="{{ $item->value }}">{{ $item->label() }}</option>
                        @endforeach
                    </select>
                    @error('role') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Password {{ $editingId ? '(kosongkan bila tidak diubah)' : '' }}</label>
                    <input wire:model="password" type="password" class="input" autocomplete="new-password">
                    @error('password') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300"> Akun aktif
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showForm', false)" class="btn btn-secondary">Batal</button>
                    <button class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    @endif
</div>
