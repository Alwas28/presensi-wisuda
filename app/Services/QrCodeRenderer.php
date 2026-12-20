<?php

namespace App\Services;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCodeRenderer
{
    public function svg(string $content, int $size = 280): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));

        $svg = $writer->writeString($content);

        return trim((string) preg_replace('/<\?xml.*?\?>/', '', $svg));
    }

    public function png(string $content, int $size = 600): string
    {
        $writer = new Writer(new GDLibRenderer($size, 2));

        return $writer->writeString($content);
    }
}
