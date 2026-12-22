<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak QR · {{ $event->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 10mm; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
        }
        .ticket { break-inside: avoid; page-break-inside: avoid; }
        .ticket svg { width: 100%; height: auto; }
    </style>
</head>
<body class="bg-slate-100 font-sans text-slate-800">
<div class="no-print sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-6 py-3">
    <div>
        <p class="font-semibold">{{ $event->name }}</p>
        <p class="text-xs text-slate-500">{{ $invitations->count() }} kartu undangan · gunakan kertas A4, skala 100%</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('events.guests', $event) }}" class="btn btn-secondary">Kembali</a>
        <button onclick="window.print()" class="btn btn-primary">Cetak</button>
    </div>
</div>

<div class="mx-auto grid max-w-[190mm] grid-cols-2 gap-[6mm] p-[6mm] print:p-0">
    @forelse ($invitations as $invitation)
        @if (str_contains(mb_strtolower((string) $invitation->guest->category?->name), 'vip'))
            {{-- VIP invitations already carry the event details, so the card only names the guest. --}}
            <div class="ticket flex items-center gap-3 rounded-lg border border-slate-300 bg-white p-3">
                <div class="w-[38mm] shrink-0">{!! $qr->svg($invitation->publicUrl(), 200) !!}</div>
                <div class="min-w-0 flex-1 text-center">
                    <p class="text-base font-semibold leading-tight break-words text-slate-900">{{ $invitation->guest->name }}</p>
                    <p class="mt-1 text-xs font-medium text-slate-500">{{ $invitation->guest->category->name }}</p>
                </div>
            </div>
            @continue
        @endif
        <div class="ticket flex gap-3 rounded-lg border border-slate-300 bg-white p-3">
            <div class="w-[38mm] shrink-0">
                {!! $qr->svg($invitation->publicUrl(), 200) !!}
                <p class="mt-1 text-center font-mono text-xs font-semibold tracking-widest">{{ $invitation->code }}</p>
            </div>
            <div class="flex min-w-0 flex-1 flex-col text-xs">
                <p class="text-[9px] font-semibold tracking-wide text-slate-500 uppercase">{{ $organization }}</p>
                <p class="font-semibold leading-tight text-slate-900">{{ $event->name }}</p>
                <p class="text-[10px] text-slate-500">{{ $event->starts_at->translatedFormat('l, d F Y · H:i') }}</p>
                @if ($event->venue)<p class="text-[10px] text-slate-500">{{ $event->venue }}</p>@endif
                <div class="mt-2 border-t border-dashed border-slate-300 pt-2">
                    <p class="text-sm font-semibold leading-tight">{{ $invitation->guest->name }}</p>
                    @if ($invitation->guest->category)<p class="text-[10px] text-slate-500">{{ $invitation->guest->category->name }}</p>@endif
                    @if ($invitation->attendees->count() > 1)
                        <p class="mt-1 text-[10px] font-medium">Berlaku untuk {{ $invitation->attendees->count() }} orang:</p>
                        <p class="text-[10px] leading-snug text-slate-600">{{ $invitation->attendees->pluck('name')->implode(', ') }}</p>
                    @endif
                </div>
                <p class="mt-auto pt-1 text-[9px] text-slate-400">Tunjukkan QR ini kepada petugas saat kedatangan.</p>
            </div>
        </div>
    @empty
        <p class="col-span-2 py-20 text-center text-slate-500">Tidak ada undangan aktif untuk dicetak.</p>
    @endforelse
</div>
</body>
</html>
