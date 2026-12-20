<div class="mx-auto max-w-2xl">
    <h1 class="mb-6 text-2xl font-semibold text-slate-900">Pengaturan Organisasi</h1>

    <form wire:submit="save" class="card space-y-4 p-6">
        <div>
            <label class="label">Nama organisasi</label>
            <input wire:model="organization_name" class="input">
            @error('organization_name') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">Nama singkat</label>
            <input wire:model="organization_short_name" class="input">
            @error('organization_short_name') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label">Alamat</label>
            <textarea wire:model="organization_address" rows="2" class="input"></textarea>
        </div>
        <p class="text-xs text-slate-500">Nama organisasi tampil di halaman login, kartu undangan cetak, dan halaman undangan tamu.</p>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan</button></div>
    </form>
</div>
