@php
    $scale = $height / 36;
    $padding = round(2 * $scale, 2);
    $codeHeight = round(3.2 * $scale, 2);
    $qrSize = round(min($height - 2 * $padding - $codeHeight, $width * 0.45), 2);
    $nameSize = fn (string $name): float => round((mb_strlen($name) > 40 ? 8 : (mb_strlen($name) > 26 ? 9 : 10.5)) * $scale, 2);
    $columns = (int) $layout['kolom'];
    $perPage = $columns * (int) $layout['baris'];
    $usedWidth = $layout['margin_kiri'] + $columns * $width + ($columns - 1) * $layout['jarak_kolom'];
    $usedHeight = $layout['margin_atas'] + $layout['baris'] * $height + ($layout['baris'] - 1) * $layout['jarak_baris'];
    $overflow = $usedWidth > $layout['kertas_lebar'] + 0.05 || $usedHeight > $layout['kertas_tinggi'] + 0.05;
    $fields = [
        'kertas_lebar' => 'Lebar kertas', 'kertas_tinggi' => 'Tinggi kertas', 'kolom' => 'Kolom', 'baris' => 'Baris',
        'lebar' => 'Lebar stiker', 'tinggi' => 'Tinggi stiker', 'margin_kiri' => 'Margin kiri', 'margin_atas' => 'Margin atas',
        'jarak_kolom' => 'Jarak antar kolom', 'jarak_baris' => 'Jarak antar baris',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label Undangan · {{ $event->name }}</title>
    <style>
        @page { size: {{ $layout['kertas_lebar'] }}mm {{ $layout['kertas_tinggi'] }}mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #0f172a; font-family: Arial, Helvetica, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 20px; background: #fff; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
        .toolbar.local-warning { position: static; background: #fef3c7; color: #78350f; }
        .toolbar p { margin: 0; }
        .toolbar .muted { color: #64748b; font-size: 12px; }
        .toolbar form { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; width: 100%; }
        .toolbar input[type=number], .toolbar select { padding: 5px 6px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; }
        .toolbar input[type=number] { width: 64px; }
        .toolbar .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 6px 18px; width: 100%; }
        .toolbar .grid label span { white-space: nowrap; }
        .toolbar .grid label { display: flex; align-items: center; justify-content: space-between; gap: 6px; color: #334155; }
        .toolbar .row-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; width: 100%; }
        .toolbar.overflow { position: static; background: #fee2e2; color: #7f1d1d; }
        .toolbar .btn { padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #0f172a; text-decoration: none; cursor: pointer; font-size: 13px; }
        .toolbar .btn-primary { background: #0b6b35; border-color: #0b6b35; color: #fff; }
        .page { position: relative; width: {{ $layout['kertas_lebar'] }}mm; height: {{ $layout['kertas_tinggi'] }}mm; margin: 8mm auto; background: #f8fafc; box-shadow: 0 1px 6px rgba(15, 23, 42, .2); overflow: hidden; break-after: page; page-break-after: always; }
        .page:last-of-type { break-after: auto; page-break-after: auto; }
        .page .label { position: absolute; }
        .label {
            width: {{ $width }}mm; height: {{ $height }}mm; padding: {{ $padding }}mm;
            display: flex; gap: {{ $padding }}mm; align-items: center;
            background: #fff; border-radius: {{ round(3 * $scale, 2) }}mm; overflow: hidden;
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
            .page { margin: 0; box-shadow: none; background: transparent; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <div>
        <p><strong>{{ $event->name }}</strong></p>
        <p class="muted">{{ $labels->count() }} stiker · {{ $width }} × {{ $height }} mm · {{ $perPage }} per lembar ({{ $layout['kertas_lebar'] }} × {{ $layout['kertas_tinggi'] }} mm) · {{ max(1, (int) ceil($labels->count() / $perPage)) }} lembar</p>
    </div>
    <form method="get" action="{{ route('events.invitations.labels', $event) }}">
        @foreach (['ids', 'category'] as $keep)
            @if (request()->filled($keep))
                <input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">
            @endif
        @endforeach
        <div class="row-actions">
            <label>Kertas
                <select name="kertas" onchange="this.form.querySelectorAll('.custom').forEach((input) => input.value = ''); this.form.submit()">
                    @foreach ($sheets as $key => $preset)
                        <option value="{{ $key }}" @selected($sheet === $key)>{{ $preset['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="garis" value="0">
            <label><input type="checkbox" name="garis" value="1" @checked($showCutLines)> Garis bantu</label>
            <button type="submit" class="btn">Terapkan</button>
            <a href="{{ route('events.invitations.labels', array_filter(['event' => $event->id, 'kertas' => $sheet, 'ids' => request('ids'), 'category' => request('category')])) }}" class="btn">Ukuran awal</a>
            <a href="{{ route('events.guests', $event) }}" class="btn">Kembali</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Cetak</button>
        </div>
        <div class="grid">
            @foreach ($fields as $key => $label)
                <label>{{ $label }}
                    <span><input type="number" class="custom" name="{{ $key }}" value="{{ $layout[$key] + 0 }}" step="{{ in_array($key, ['kolom', 'baris']) ? 1 : 0.1 }}" min="0">{{ in_array($key, ['kolom', 'baris']) ? '' : ' mm' }}</span>
                </label>
            @endforeach
        </div>
        <p class="muted">Saat mencetak: ukuran kertas sesuai di atas, Margin "None", Skala 100% (jangan "Fit to page"), matikan "Headers and footers". Garis bantu dimatikan saat mencetak di kertas stiker.</p>
    </form>
</div>

@if ($overflow)
    <div class="toolbar overflow">Susunan stiker ({{ round($usedWidth, 1) }} × {{ round($usedHeight, 1) }} mm) lebih besar dari kertas. Kurangi ukuran stiker, margin, atau jarak.</div>
@endif

@if ($hostIsLocal)
    <div class="toolbar local-warning">Alamat {{ request()->getHost() }} hanya bisa dibuka di jaringan ini. Untuk stiker yang akan dibagikan, cetak dari alamat server publik supaya QR bisa dibuka tamu dari HP mereka.</div>
@endif

@forelse ($labels->chunk($perPage) as $page)
    <div class="page">
        @foreach ($page->values() as $index => $label)
            <div class="label" style="left: {{ $layout['margin_kiri'] + ($index % $columns) * ($width + $layout['jarak_kolom']) }}mm; top: {{ $layout['margin_atas'] + intdiv($index, $columns) * ($height + $layout['jarak_baris']) }}mm">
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
        @endforeach
    </div>
@empty
    <p class="empty">Tidak ada undangan aktif untuk dicetak.</p>
@endforelse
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
