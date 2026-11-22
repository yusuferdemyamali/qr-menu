<?php

namespace App\Modules\QrCode;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Local QR code generation (Phase 07).
 *
 * Pure function of the payload string: no files, no persistent cache, no
 * network requests, no tracking, no user-supplied target URLs. High error
 * correction (H) keeps printed codes readable; a 4-module quiet zone margin
 * keeps phone readers happy.
 */
final class QrCodeGenerator
{
    public const SIZE = 1024;

    public const MARGIN = 4;

    public static function png(string $payload): string
    {
        $writer = new Writer(new GDLibRenderer(self::SIZE, self::MARGIN));

        return $writer->writeString($payload, 'UTF-8', ErrorCorrectionLevel::H());
    }

    public static function svg(string $payload): string
    {
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(self::SIZE, self::MARGIN),
            new SvgImageBackEnd
        ));

        return $writer->writeString($payload, 'UTF-8', ErrorCorrectionLevel::H());
    }
}
