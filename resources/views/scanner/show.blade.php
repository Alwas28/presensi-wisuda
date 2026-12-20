<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1e3a5f">
    <title>Scanner · {{ $event->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/scanner.js'])
    @livewireStyles
    <style>
        #qr-reader video { object-fit: cover; border-radius: 0.75rem; }
        #qr-reader { border: none !important; }
    </style>
</head>
<body class="min-h-screen bg-slate-900 font-sans text-slate-100 antialiased">
<div x-data="scannerApp(@js([
        'eventId' => $event->id,
        'gates' => $gates->map(fn ($gate) => ['id' => $gate->id, 'name' => $gate->name])->values(),
        'scanUrl' => route('api.check-ins.scan'),
        'searchUrl' => route('api.invitations.search', $event),
        'csrf' => csrf_token(),
    ]))" class="mx-auto flex min-h-screen max-w-lg flex-col">

    {{-- Event header: the event name is deliberately prominent so officers notice a wrong event. --}}
    <header class="bg-brand-700 px-4 pt-4 pb-3">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('scanner.index') }}" class="text-xs text-brand-100 hover:text-white">&larr; Ganti event</a>
            <div class="flex items-center gap-2 text-xs">
                <span class="flex items-center gap-1">
                    <span class="size-2 rounded-full" :class="online ? 'bg-emerald-400' : 'bg-rose-400 animate-pulse'"></span>
                    <span x-text="online ? 'Terhubung' : 'Offline'"></span>
                </span>
                <span x-show="queue.length > 0" x-cloak class="rounded-full bg-amber-400 px-2 py-0.5 font-semibold text-slate-900" x-text="queue.length + ' antre'"></span>
            </div>
        </div>
        <h1 class="mt-1 text-lg leading-tight font-bold text-white">{{ $event->name }}</h1>
        @unless ($event->isActive())
            <p class="mt-1 rounded bg-rose-500/90 px-2 py-1 text-xs font-medium text-white">Event berstatus {{ $event->status->label() }} — scan akan ditolak.</p>
        @endunless

        <div class="mt-3 grid grid-cols-2 gap-2">
            <select x-model="gateId" class="rounded-lg border-0 bg-white/10 px-3 py-2 text-sm text-white focus:ring-2 focus:ring-white/40">
                @forelse ($gates as $gate)
                    <option value="{{ $gate->id }}" class="text-slate-900">{{ $gate->name }}</option>
                @empty
                    <option value="" class="text-slate-900">Tanpa gate</option>
                @endforelse
            </select>
            <div class="grid grid-cols-2 rounded-lg bg-white/10 p-0.5 text-sm font-semibold">
                <button type="button" @click="direction = 'in'" :class="direction === 'in' ? 'bg-emerald-500 text-white' : 'text-brand-100'" class="rounded-md py-1.5">Masuk</button>
                <button type="button" @click="direction = 'out'" :class="direction === 'out' ? 'bg-amber-400 text-slate-900' : 'text-brand-100'" class="rounded-md py-1.5">Keluar</button>
            </div>
        </div>
    </header>

    <main class="flex-1 space-y-4 p-4">
        {{-- Camera --}}
        <div class="relative overflow-hidden rounded-xl bg-black" :class="direction === 'out' ? 'ring-4 ring-amber-400' : 'ring-4 ring-emerald-500'">
            <div id="qr-reader" class="aspect-square w-full"></div>
            <div x-show="!cameraOn" class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center">
                <p class="text-sm text-slate-300">Mode: <strong x-text="direction === 'in' ? 'MASUK' : 'IZIN KELUAR'"></strong> · <span x-text="gateName"></span></p>
                <button type="button" @click="startCamera()" class="btn btn-primary px-6 py-3 text-base">Mulai Kamera</button>
                <p x-show="cameraError" x-cloak x-text="cameraError" class="text-xs text-rose-300"></p>
            </div>
            <div x-show="busy" x-cloak class="absolute inset-0 flex items-center justify-center bg-black/60 text-lg font-semibold">Memvalidasi…</div>
        </div>

        <div class="flex gap-2">
            <button type="button" x-show="cameraOn" x-cloak @click="stopCamera()" class="btn flex-1 bg-white/10 text-white hover:bg-white/20">Hentikan Kamera</button>
            <button type="button" @click="manualOpen = !manualOpen" class="btn flex-1 bg-white/10 text-white hover:bg-white/20">Cari Manual</button>
        </div>

        {{-- Manual search --}}
        <div x-show="manualOpen" x-cloak class="rounded-xl bg-white p-3 text-slate-800">
            <input type="search" x-model="manualQuery" @input.debounce.400ms="searchManual()" placeholder="Nama tamu, NIM, anggota, atau kode 8 huruf" class="input">
            <ul class="mt-2 max-h-72 divide-y divide-slate-100 overflow-y-auto">
                <template x-for="item in manualResults" :key="item.code">
                    <li>
                        <button type="button" @click="pickManual(item.code)" class="flex w-full items-center justify-between gap-2 px-1 py-2 text-left hover:bg-slate-50">
                            <span class="min-w-0">
                                <span class="block truncate font-medium" x-text="item.name"></span>
                                <span class="block truncate text-xs text-slate-500" x-text="item.attendees.join(', ')"></span>
                            </span>
                            <span class="shrink-0 text-right text-xs">
                                <span class="block font-mono" x-text="item.code"></span>
                                <span class="text-slate-500" x-text="item.present + '/' + item.quota + ' hadir'"></span>
                            </span>
                        </button>
                    </li>
                </template>
                <li x-show="manualQuery.length >= 2 && manualResults.length === 0" class="py-3 text-center text-sm text-slate-400">Tidak ditemukan.</li>
            </ul>
        </div>

        {{-- Pending items that need attendee selection after reconnect --}}
        <template x-if="needsAction.length > 0">
            <div class="rounded-xl bg-amber-100 p-3 text-sm text-amber-900">
                <p class="mb-2 font-semibold">Scan tertunda perlu dipilih anggotanya:</p>
                <template x-for="(item, index) in needsAction" :key="index">
                    <button type="button" @click="resolveNeedsAction(index)" class="mb-1 block w-full rounded-lg bg-white px-3 py-2 text-left font-medium" x-text="item.name"></button>
                </template>
            </div>
        </template>

        {{-- Recent history --}}
        <div class="rounded-xl bg-white/5 p-3">
            <p class="mb-2 text-xs font-semibold tracking-wide text-slate-400 uppercase">Riwayat scan perangkat ini</p>
            <ul class="space-y-1 text-sm">
                <template x-for="(item, index) in history" :key="index">
                    <li class="flex items-center justify-between gap-2">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="size-2 shrink-0 rounded-full" :class="item.status === 'valid' ? 'bg-emerald-400' : (item.status === 'queued' ? 'bg-amber-400' : 'bg-rose-400')"></span>
                            <span class="truncate" x-text="(item.name || item.label)"></span>
                        </span>
                        <span class="shrink-0 text-xs text-slate-400" x-text="item.time"></span>
                    </li>
                </template>
                <li x-show="history.length === 0" class="text-slate-500">Belum ada scan.</li>
            </ul>
        </div>
    </main>

    {{-- Result overlay --}}
    <div x-show="result" x-cloak x-transition.opacity @click="dismissResult()" class="fixed inset-0 z-40 flex items-end justify-center bg-black/50 p-4 sm:items-center">
        <div class="w-full max-w-lg overflow-hidden rounded-2xl text-white shadow-2xl" :class="resultClasses()" @click.stop>
            <div class="p-6 text-center">
                <p class="text-3xl font-extrabold tracking-tight" x-text="result?.label"></p>
                <p class="mt-2 text-xl font-semibold" x-show="result?.guest?.name" x-text="result?.guest?.name"></p>
                <p class="text-sm opacity-90" x-show="result?.guest?.category" x-text="result?.guest?.category"></p>
                <p class="mt-3 text-base" x-text="result?.message"></p>
                <template x-if="result?.attendees && result.attendees.length > 1">
                    <ul class="mt-3 space-y-1 rounded-lg bg-black/15 p-3 text-left text-sm">
                        <template x-for="person in result.attendees" :key="person.id">
                            <li class="flex justify-between gap-2"><span x-text="person.name"></span><span class="opacity-80" x-text="person.status_label"></span></li>
                        </template>
                    </ul>
                </template>
            </div>
            <div x-show="autoCloseSeconds > 0" class="h-1 bg-black/20">
                <div class="h-full bg-white/70 transition-all duration-1000 ease-linear" :style="`width: ${autoCloseSeconds * 10}%`"></div>
            </div>
            <button type="button" @click="dismissResult()" class="block w-full bg-black/20 py-4 text-lg font-semibold">
                Scan berikutnya<span x-show="autoCloseSeconds > 0" x-text="` (${autoCloseSeconds})`"></span>
            </button>
        </div>
    </div>

    {{-- Attendee selection for family invitations --}}
    <div x-show="selection" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-4 sm:items-center">
        <div class="w-full max-w-lg rounded-2xl bg-white p-5 text-slate-800 shadow-2xl">
            <p class="text-xs font-semibold tracking-wide uppercase" :class="direction === 'in' ? 'text-emerald-700' : 'text-amber-700'" x-text="direction === 'in' ? 'Check-in undangan keluarga' : 'Izin keluar'"></p>
            <p class="mt-1 text-xl font-bold" x-text="selection?.data.guest?.name"></p>
            <p class="text-sm text-slate-500" x-text="selection?.data.message"></p>
            <ul class="mt-4 space-y-2">
                <template x-for="person in (selection?.data.attendees ?? [])" :key="person.id">
                    <li>
                        <label class="flex items-center gap-3 rounded-lg border px-3 py-3"
                               :class="isEligible(person.id) ? 'border-slate-200' : 'border-slate-100 bg-slate-50 text-slate-400'">
                            <input type="checkbox" class="size-5 rounded border-slate-300" :disabled="!isEligible(person.id)"
                                   :checked="selectedIds.includes(person.id)" @change="toggleAttendee(person.id)">
                            <span class="flex-1">
                                <span class="block font-medium" x-text="person.name"></span>
                                <span class="block text-xs" x-text="person.relationship ?? ''"></span>
                            </span>
                            <span class="text-xs" x-text="person.status_label"></span>
                        </label>
                    </li>
                </template>
            </ul>
            <div class="mt-5 grid grid-cols-2 gap-2">
                <button type="button" @click="cancelSelection()" class="btn btn-secondary py-3">Batal</button>
                <button type="button" @click="confirmSelection()" :disabled="selectedIds.length === 0" class="btn py-3 text-white" :class="direction === 'in' ? 'bg-emerald-600' : 'bg-amber-500'">
                    <span x-text="(direction === 'in' ? 'Masukkan ' : 'Keluarkan ') + selectedIds.length + ' orang'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@livewireScripts
</body>
</html>
