<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-700 to-brand-800 px-4 font-sans antialiased">
<div class="w-full max-w-sm">
    <div class="mb-6 text-center text-white">
        <h1 class="text-2xl font-semibold">{{ config('app.name') }}</h1>
        <p class="mt-1 text-sm text-brand-100">{{ \App\Models\Setting::get('organization_name') }}</p>
    </div>

    <form method="POST" action="{{ route('login.store') }}" class="card space-y-4 p-6">
        @csrf
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input">
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password" class="label">Password</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
            @error('password') <p class="error">{{ $message }}</p> @enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" value="1" class="rounded border-slate-300"> Ingat saya
        </label>
        <button class="btn btn-primary w-full">Masuk</button>
        <p class="text-center text-xs text-slate-500">Lupa password? Hubungi administrator.</p>
    </form>
</div>
</body>
</html>
