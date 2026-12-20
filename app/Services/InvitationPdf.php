<?php

namespace App\Services;

use App\Models\Invitation;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Writes a one-page A5 PDF of an invitation using the built-in PDF fonts, so no PDF package is needed.
 */
class InvitationPdf
{
    private const float Width = 419.53;

    private const float Height = 595.28;

    private const float Margin = 40;

    private const string Navy = '0.118 0.227 0.373';

    private const string Dark = '0.059 0.090 0.165';

    private const string Grey = '0.392 0.455 0.545';

    /**
     * Helvetica glyph widths for characters 32 to 126, in thousandths of the font size.
     */
    private const array Widths = [
        'F1' => [
            278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
            556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
            1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
            667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
            333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
            556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
        ],
        'F2' => [
            278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
            556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
            975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
            667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
            333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
            611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
        ],
    ];

    private string $content = '';

    private float $y = 0;

    /**
     * @param  array{nim: string|null, faculty: string|null, study_program: string|null}  $academic
     */
    public function render(Invitation $invitation, array $academic, string $organization): string
    {
        $event = $invitation->event;
        $guest = $invitation->guest;
        $isAlumni = $academic['nim'] !== null || $academic['study_program'] !== null;
        $schedule = $event->starts_at->translatedFormat('l, d F Y').' · '.$event->starts_at->format('H:i')
            .(config('app.timezone') === 'Asia/Makassar' ? ' WITA' : '');

        $this->content = '';
        $this->y = 42;

        $this->text(mb_strtoupper($organization), 'F2', 9, self::Navy);
        $this->text($event->name, 'F2', 16, self::Dark);
        $this->text($schedule, 'F1', 10, self::Grey);

        if ($event->venue) {
            $this->text($event->venue, 'F1', 10, self::Grey);
        }

        $this->y += 8;
        $this->rectangle(self::Margin, $this->y, self::Width - 2 * self::Margin, 1, '0.796 0.835 0.882');
        $this->y += 18;

        $this->text($isAlumni ? 'INFORMASI ALUMNI' : 'KEPADA YTH.', 'F2', 9, self::Navy);
        $this->text($guest->name, 'F2', 16, self::Dark);
        $this->y += 6;

        $rows = $isAlumni
            ? ['NIM' => $academic['nim'], 'Fakultas' => $academic['faculty'], 'Program Studi' => $academic['study_program']]
            : ['Kategori' => $guest->category?->name];

        foreach (array_filter($rows) as $label => $value) {
            $this->text($label, 'F1', 8.5, self::Grey);
            $this->text($value, 'F2', 11, self::Dark);
            $this->y += 3;
        }

        $this->y += 8;
        $this->qrCode($invitation->publicUrl(), max(110, min(190, self::Height - $this->y - 85)));
        $this->text($invitation->code, 'F2', 13, self::Dark);
        $this->text('Berlaku untuk '.$invitation->attendees->count().' orang. Tunjukkan QR ini kepada petugas saat kedatangan.', 'F1', 9, self::Grey);

        return $this->document('Undangan '.$guest->name);
    }

    /**
     * Centered text that wraps at the page margins and shrinks when it would need more than three lines.
     */
    private function text(string $text, string $font, float $size, string $color): void
    {
        $text = $this->encode($text);
        $lines = $this->wrap($text, $font, $size);

        while (count($lines) > 3 && $size > 6) {
            $size -= 0.5;
            $lines = $this->wrap($text, $font, $size);
        }

        foreach ($lines as $line) {
            $this->content .= sprintf(
                "BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n",
                $font, $size, $color,
                (self::Width - $this->textWidth($line, $font, $size)) / 2,
                self::Height - $this->y - $size,
                $this->escape($line),
            );
            $this->y += $size * 1.3;
        }

        $this->y += 2;
    }

    /**
     * @return array<int, string>
     */
    private function wrap(string $text, string $font, float $size): array
    {
        $limit = self::Width - 2 * self::Margin;
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($this->textWidth($candidate, $font, $size) <= $limit) {
                $line = $candidate;

                continue;
            }

            if ($line !== '') {
                $lines[] = $line;
            }

            while ($this->textWidth($word, $font, $size) > $limit) {
                $length = strlen($word) - 1;

                while ($this->textWidth(substr($word, 0, $length), $font, $size) > $limit) {
                    $length--;
                }

                $lines[] = substr($word, 0, $length);
                $word = substr($word, $length);
            }

            $line = $word;
        }

        return [...$lines, $line];
    }

    private function textWidth(string $text, string $font, float $size): float
    {
        $width = 0;

        foreach (str_split($text) as $character) {
            $width += self::Widths[$font][ord($character) - 32] ?? 611;
        }

        return $width * $size / 1000;
    }

    private function qrCode(string $url, float $size): void
    {
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::M())->getMatrix();
        $module = $size / $matrix->getWidth();
        $left = (self::Width - $size) / 2;
        $this->content .= "0 0 0 rg\n";

        for ($row = 0; $row < $matrix->getHeight(); $row++) {
            for ($column = 0; $column < $matrix->getWidth(); $column++) {
                if ($matrix->get($column, $row) === 1) {
                    $this->content .= sprintf(
                        "%.3F %.3F %.3F %.3F re\n",
                        $left + $column * $module,
                        self::Height - $this->y - ($row + 1) * $module,
                        $module, $module,
                    );
                }
            }
        }

        $this->content .= "f\n";
        $this->y += $size + 14;
    }

    private function rectangle(float $x, float $y, float $width, float $height, string $color): void
    {
        $this->content .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $color, $x, self::Height - $y - $height, $width, $height);
    }

    private function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    private function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }

    private function document(string $title): string
    {
        $stream = (string) gzcompress($this->content);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>', self::Width, self::Height),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Filter /FlateDecode /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Title ('.$this->escape($this->encode($title)).') >>',
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = '';

        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $count = count($objects) + 1;

        return $pdf."xref\n0 {$count}\n0000000000 65535 f \n{$offsets}trailer\n<< /Size {$count} /Root 1 0 R /Info 7 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
