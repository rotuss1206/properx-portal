<?php

namespace App\Partner;

use App\Models\PartnerCode;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The partner's QR code: its page on properx.org with the "qr" tracking tag. PNG for screens and
 * slides, SVG for print at any size. Drawn here from the partner's code, never from an upload.
 */
final class PartnerQr
{
    public const PNG_SIZE = 1200;

    public static function url(PartnerCode $partner): string
    {
        return PartnerLinks::trackingUrl($partner, 'qr');
    }

    public static function png(PartnerCode $partner, int $size = self::PNG_SIZE): string
    {
        return (new Writer(new GDLibRenderer($size, margin: 2)))->writeString(self::url($partner));
    }

    public static function svg(PartnerCode $partner): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(self::PNG_SIZE, 2), new SvgImageBackEnd)))->writeString(self::url($partner));
    }

    /** For an <img> on the page or in a PDF. */
    public static function dataUri(PartnerCode $partner, int $size = 480): string
    {
        return 'data:image/png;base64,'.base64_encode(self::png($partner, $size));
    }

    public static function filename(PartnerCode $partner, string $extension): string
    {
        return 'ProPerX-'.PartnerLinks::slug($partner).'-qr.'.$extension;
    }
}
