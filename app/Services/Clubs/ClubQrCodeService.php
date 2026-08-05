<?php

namespace App\Services\Clubs;

use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class ClubQrCodeService
{
    public function svg(string $payload, int $size = 360): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 1),
            new SvgImageBackEnd
        );

        return (new Writer($renderer))->writeString($payload);
    }

    /**
     * DomPDF-friendly image data URI (PNG when Imagick is available, else SVG).
     */
    public function dataUri(string $payload, int $size = 140): string
    {
        if (extension_loaded('imagick')) {
            $renderer = new ImageRenderer(
                new RendererStyle($size, 1),
                new ImagickImageBackEnd('png')
            );
            $png = (new Writer($renderer))->writeString($payload);

            return 'data:image/png;base64,'.base64_encode($png);
        }

        return 'data:image/svg+xml;base64,'.base64_encode($this->svg($payload, $size));
    }
}
