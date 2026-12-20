@php
    $scale = $height / 36;
    $padding = round(2 * $scale, 2);
    $codeHeight = round(3.2 * $scale, 2);
    $qrSize = round(min($height - 2 * $padding - $codeHeight, $width * 0.45), 2);
    $nameSize = fn (string $name): float => round((mb_strlen($name) > 40 ? 8 : (mb_strlen($name) > 26 ? 9 : 10.5)) * $scale, 2);
    $perPage = max(1, (int) floor((194 + 3) / ($width + 3))) * max(1, (int) floor((281 + 3) / ($height + 3)));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label Undangan · {{ $event->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #0f172a; font-family: Arial, Helvetica, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 20px; background: #fff; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
        .toolbar.local-warning { position: static; background: #fef3c7; color: #78350f; }
        .toolbar p { margin: 0; }
        .toolbar .muted { color: #64748b; font-size: 12px; }
        .toolbar form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .toolbar input[type=number] { width: 64px; padding: 5px 6px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .toolbar .btn { padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; font-size: 13px; }
        .toolbar .btn-primary { background: #0b6b35; border-color: #0b6b35; color: #fff; }
        .sheet { width: 194mm; margin: 6mm auto; display: flex; flex-wrap: wrap; align-content: flex-start; gap: 3mm; }
        .label {
            width: {{ $width }}mm; height: {{ $height }}mm; padding: {{ $padding }}mm;
            display: flex; gap: {{ $padding }}mm; align-items: center;
            background: #fff; border-radius: {{ round(3 * $scale, 2) }}mm; overflow: hidden;
            break-inside: avoid; page-break-inside: avoid;
            border: 0.2mm {{ $showCutLines ? 'dashed #94a3b8' : 'solid transparent' }};
        }
        .qr { width: {{ $qrSize }}mm; flex-shrink: 0; text-align: center; }
        .qr svg { display: block; width: {{ $qrSize }}mm; height: {{ $qrSize }}mm; }
        .code { margin-top: {{ round(0.4 * $scale, 2) }}mm; font-family: 'Courier New', monospace; font-weight: 700; font-size: {{ round(6.5 * $scale, 2) }}pt; letter-spacing: 0.04em; line-height: 1; white-space: nowrap; }
        .info { min-width: 0; flex: 1; display: flex; flex-direction: column; justify-content: center; gap: calc({{ round(1.1 * $scale, 2) }}mm * var(--fit, 1)); }
        .info.break-words { overflow-wrap: anywhere; }
        .caption { font-size: calc({{ round(5.8 * $scale, 2) }}pt * var(--fit, 1)); font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #0b6b35; line-height: 1.2; white-space: pre-line; }
        .name { font-weight: 700; line-height: 1.12; text-transform: uppercase; display: block; }
        .row { font-size: calc({{ round(7.5 * $scale, 2) }}pt * var(--fit, 1)); line-height: 1.2; }
        .row span { display: block; font-size: calc({{ round(5.6 * $scale, 2) }}pt * var(--fit, 1)); color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; }
        .row strong { display: block; }
        .empty { width: 100%; padding: 80px 0; text-align: center; color: #64748b; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0 auto; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div>
        <p><strong>{{ $event->name }}</strong></p>
        <p class="muted">{{ $labels->count() }} label · {{ $width }} × {{ $height }} mm · ±{{ $perPage }} label per A4 · cetak skala 100% (jangan "Fit to page")</p>
    </div>
    <form method="get" action="{{ route('events.invitations.labels', $event) }}">
        @foreach (['ids', 'category'] as $keep)
            @if (request()->filled($keep))
                <input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">
            @endif
        @endforeach
        <label>Lebar <input type="number" name="lebar" value="{{ $width }}" min="50" max="150" step="0.5"> mm</label>
        <label>Tinggi <input type="number" name="tinggi" value="{{ $height }}" min="25" max="100" step="0.5"> mm</label>
        <input type="hidden" name="garis" value="0">
        <label><input type="checkbox" name="garis" value="1" @checked($showCutLines)> Garis potong</label>
        <button type="submit" class="btn">Terapkan</button>
        <a href="{{ route('events.guests', $event) }}" class="btn">Kembali</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Cetak</button>
    </form>
</div>

@if ($hostIsLocal)
    <div class="toolbar local-warning">Alamat {{ request()->getHost() }} hanya bisa dibuka di jaringan ini. Untuk stiker yang akan dibagikan, cetak dari alamat server publik supaya QR bisa dibuka tamu dari HP mereka.</div>
@endif

<div class="sheet">
    @forelse ($labels as $label)
        <div class="label">
            <div class="qr">
                {!! $qr->svg($label['invitation']->publicUrl(), 240) !!}
                <div class="code">{{ $label['nim'] ? 'NIM '.$label['nim'] : $label['invitation']->code }}</div>
            </div>
            <div class="info">
                <div class="caption">{{ $label['caption'] }}</div>
                <div class="name" style="font-size: calc({{ $nameSize($label['name']) }}pt * var(--fit, 1))">{{ $label['name'] }}</div>
                @if ($label['study_program'])
                    <div class="row"><span>Program Studi</span><strong>{{ $label['study_program'] }}</strong></div>
                @endif
            </div>
        </div>
    @empty
        <p class="empty">Tidak ada undangan aktif untuk dicetak.</p>
    @endforelse
</div>
<script>
    // Shrink the text of each sticker until the full name and study program fit inside the card.
    document.querySelectorAll('.label').forEach((label) => {
        const info = label.querySelector('.info');
        const style = getComputedStyle(label);
        const available = label.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
        const overflows = () => info.offsetHeight > available
            || info.scrollWidth > info.clientWidth
            || [...info.children].some((child) => child.scrollWidth > child.clientWidth);
        const shrink = (minimum) => {
            for (let fit = 1; fit >= minimum; fit -= 0.04) {
                info.style.setProperty('--fit', fit.toFixed(2));
                if (! overflows()) {
                    return true;
                }
            }

            return false;
        };

        if (! shrink(0.65)) {
            info.classList.add('break-words');
            shrink(0.3);
        }
    });
</script>
</body>
</html>
