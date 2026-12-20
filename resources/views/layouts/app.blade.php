@props(['title' => null])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{ $head ?? '' }}
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
@php($user = auth()->user())
<div x-data="{ sidebarOpen: false }" class="flex min-h-screen">
    {{-- Sidebar --}}
    <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="sidebarOpen = false"></div>
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-brand-700 text-brand-50 transition-transform lg:static lg:translate-x-0">
        <div class="flex items-center gap-3 px-5 py-5">
            <div class="flex size-9 items-center justify-center rounded-lg bg-white/15">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM14 18h2"/></svg>
            </div>
            <div>
                <p class="text-sm leading-tight font-semibold text-white">{{ config('app.name') }}</p>
                <p class="text-xs text-brand-100/80">{{ \App\Models\Setting::get('organization_short_name') }}</p>
            </div>
        </div>

        @php($navLink = fn (bool $active) => 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition '.($active ? 'bg-white/15 text-white' : 'text-brand-100 hover:bg-white/10 hover:text-white'))
        <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-6">
            <a href="{{ route('dashboard') }}" class="{{ $navLink(request()->routeIs('dashboard')) }}" wire:navigate>Beranda</a>
            <a href="{{ route('events.index') }}" class="{{ $navLink(request()->routeIs('events.*')) }}" wire:navigate>Event</a>
            @if ($user->isAdmin() || $user->manageableEvents()->exists())
                <a href="{{ route('labels.index') }}" class="{{ $navLink(request()->routeIs('labels.*')) }}" wire:navigate>Cetak Stiker QR</a>
            @endif
            <a href="{{ route('scanner.index') }}" class="{{ $navLink(request()->routeIs('scanner.*')) }}">Scanner</a>

            @can('admin')
                <p class="px-3 pt-5 pb-1 text-xs font-semibold tracking-wider text-brand-100/60 uppercase">Administrasi</p>
                <a href="{{ route('admin.users') }}" class="{{ $navLink(request()->routeIs('admin.users')) }}" wire:navigate>Pengguna</a>
                <a href="{{ route('admin.event-types') }}" class="{{ $navLink(request()->routeIs('admin.event-types')) }}" wire:navigate>Jenis Event</a>
                <a href="{{ route('admin.audit-logs') }}" class="{{ $navLink(request()->routeIs('admin.audit-logs')) }}" wire:navigate>Audit Log</a>
                <a href="{{ route('admin.settings') }}" class="{{ $navLink(request()->routeIs('admin.settings')) }}" wire:navigate>Pengaturan</a>
            @endcan
        </nav>

        <div class="border-t border-white/10 px-5 py-4">
            <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
            <p class="truncate text-xs text-brand-100/80">{{ $user->role->label() }}</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button class="text-xs font-medium text-brand-100 underline-offset-2 hover:text-white hover:underline">Keluar</button>
            </form>
        </div>
    </aside>

    {{-- Main --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur lg:hidden">
            <button type="button" class="btn btn-ghost btn-sm" @click="sidebarOpen = true" aria-label="Buka menu">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <span class="font-semibold">{{ config('app.name') }}</span>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Toast for Livewire "notify" events --}}
<div x-data="{ toasts: [] }"
     @notify.window="let id = Date.now(); toasts.push({ id, message: $event.detail.message ?? $event.detail[0]?.message, type: $event.detail.type ?? $event.detail[0]?.type ?? 'success' }); setTimeout(() => toasts = toasts.filter(t => t.id !== id), 3500)"
     class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-80 flex-col gap-2">
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition class="pointer-events-auto rounded-lg px-4 py-3 text-sm font-medium text-white shadow-lg"
             :class="toast.type === 'error' ? 'bg-rose-600' : 'bg-slate-900'" x-text="toast.message"></div>
    </template>
</div>

@livewireScripts
{{ $scripts ?? '' }}
</body>
</html>
