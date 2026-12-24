<?php

namespace App\Dukungan;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class Qr
{
    public static function svg(string $isi, int $ukuran = 220): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($ukuran, 1), new SvgImageBackEnd)))->writeString($isi);

        return preg_replace('/^<\?xml.*?\?>\s*/', '', $svg);
    }
}
