<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Undangan · {{ $event->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-gradient-to-b from-brand-700 to-brand-800 px-4 py-8 font-sans text-slate-800 antialiased">
<div class="mx-auto max-w-sm overflow-hidden rounded-2xl bg-white shadow-xl">
    <div class="bg-brand-50 px-6 py-5 text-center">
        <p class="text-xs font-semibold tracking-wide text-brand-600 uppercase">{{ $organization }}</p>
        <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $event->name }}</h1>
        <p class="mt-1 text-sm text-slate-600">{{ $event->starts_at->translatedFormat('l, d F Y') }}<br>{{ $event->starts_at->format('H:i') }} – {{ $event->ends_at->format('H:i') }} {{ config('app.timezone') === 'Asia/Makassar' ? 'WITA' : '' }}</p>
        @if ($event->venue)<p class="mt-1 text-sm text-slate-600">{{ $event->venue }}</p>@endif
    </div>

    <div class="px-6 py-6 text-center">
        @if ($alumni)
            <p class="text-xs font-semibold tracking-wide text-brand-600 uppercase">Informasi Alumni</p>
            <p class="mt-1 text-xl font-semibold text-slate-900">{{ $invitation->guest->name }}</p>
            <dl class="mt-4 space-y-3 rounded-lg bg-slate-50 p-4 text-left text-sm">
                @foreach (['NIM' => $alumni['nim'], 'Fakultas' => $alumni['faculty'], 'Program Studi' => $alumni['study_program']] as $label => $value)
                    @if ($value)
                        <div>
                            <dt class="text-xs text-slate-500">{{ $label }}</dt>
                            <dd class="font-semibold text-slate-900">{{ $value }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        @else
            <p class="text-sm text-slate-500">Kepada Yth.</p>
            <p class="text-lg font-semibold text-slate-900">{{ $invitation->guest->name }}</p>
            @if ($invitation->guest->category)<p class="text-xs text-slate-500">{{ $invitation->guest->category->name }}</p>@endif
        @endif

        @if ($invitation->status->value === 'revoked')
            <p class="mt-6 rounded-lg bg-rose-50 px-4 py-6 text-sm font-medium text-rose-700">Undangan ini sudah tidak berlaku. Silakan hubungi panitia.</p>
        @else
            <div class="mx-auto mt-5 w-64 rounded-xl border border-slate-200 p-3">{!! $qrSvg !!}</div>
            <p class="mt-2 font-mono text-lg font-semibold tracking-[0.3em] text-slate-900">{{ $invitation->code }}</p>
            <p class="mt-1 text-xs text-slate-500">Tunjukkan QR ini kepada petugas saat kedatangan.</p>
        @endif

        @if ($pdfUrl)
            <a href="{{ $pdfUrl }}" class="btn btn-primary mt-5 w-full">Simpan sebagai PDF</a>
        @endif

        @if ($invitation->attendees->count() > 1)
            <div class="mt-5 rounded-lg bg-slate-50 p-4 text-left">
                <p class="mb-2 text-xs font-semibold text-slate-600 uppercase">Berlaku untuk {{ $invitation->attendees->count() }} orang</p>
                <ul class="space-y-1 text-sm">
                    @foreach ($invitation->attendees as $attendee)
                        <li class="flex justify-between gap-2">
                            <span>{{ $attendee->name }}</span>
                            @if ($attendee->first_checked_in_at)<span class="text-xs text-emerald-700">✓ hadir</span>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($event->description)
            <p class="mt-5 text-left text-sm whitespace-pre-line text-slate-600">{{ $event->description }}</p>
        @endif
    </div>
</div>
<p class="mt-4 text-center text-xs text-brand-100/80">Jangan bagikan QR ini kepada orang lain.</p>
</body>
</html>
