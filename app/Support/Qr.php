<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Generates QR codes locally (bacon/bacon-qr-code) so tracking tokens, UPI links etc.
 * are never sent to a third-party QR image service.
 */
class Qr
{
    /** Inline SVG markup. Safe to print with {!! !!}: the payload is encoded into modules, never echoed. */
    public static function svg($data, int $size = 150): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));
        $svg = $writer->writeString((string) $data);

        // Drop the XML prolog so the markup can be embedded directly in HTML.
        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg);
    }

    /** data: URI for use in an <img src="…">. */
    public static function dataUri($data, int $size = 150): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString((string) $data));
    }
}
