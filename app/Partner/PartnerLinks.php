<?php

namespace App\Partner;

use App\Models\PartnerCode;
use Illuminate\Support\Str;

/**
 * A partner's addresses on properx.org, the same ones the ProPerX Partner Pages plugin publishes
 * (PPX_Links): the co-branded page, the short link and one tracking link per channel, so
 * analytics there show where each agent came from. The site is portal.partner_area.site_url.
 */
final class PartnerLinks
{
    /** Channel (utm_medium) => label. "qr" is what the QR code and the flyer carry. */
    public const CHANNELS = [
        'email' => 'Email',
        'linkedin' => 'LinkedIn',
        'social' => 'Social media',
        'sms' => 'Text message',
        'qr' => 'QR code',
    ];

    public static function slug(PartnerCode $partner): string
    {
        return Str::lower((string) $partner->code);
    }

    /** https://properx.org/partners/boost/ */
    public static function pageUrl(PartnerCode $partner): string
    {
        return self::site().'/partners/'.rawurlencode(self::slug($partner)).'/';
    }

    /** https://properx.org/boost */
    public static function shortUrl(PartnerCode $partner): string
    {
        return self::site().'/'.rawurlencode(self::slug($partner));
    }

    public static function trackingUrl(PartnerCode $partner, string $channel): string
    {
        return self::pageUrl($partner).'?'.http_build_query([
            'utm_source' => self::slug($partner),
            'utm_medium' => $channel,
            'utm_campaign' => config('portal.partner_area.utm_campaign'),
        ]);
    }

    /** "https://properx.org/boost" → "properx.org/boost", for display and print. */
    public static function pretty(string $url): string
    {
        return rtrim((string) preg_replace('#^https?://(www\.)?#', '', $url), '/');
    }

    private static function site(): string
    {
        return rtrim((string) config('portal.partner_area.site_url'), '/');
    }
}
