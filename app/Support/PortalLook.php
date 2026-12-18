<?php

namespace App\Support;

/**
 * The portal's new look (AGENCY_WIZARD_V2, config portal.registration.wizard_v2): the agency pages, the member area,
 * the partner area, the 2FA set-up pages and the certificate check. Layouts set html.ppx-type-v2 and load
 * public/portal/fonts-v2.css and type-v2.css (partials/type-v2) only while it is on; off, the pages are exactly as before.
 */
final class PortalLook
{
    /** The class on <html> that turns the new type on. */
    public const HTML_CLASS = 'ppx-type-v2';

    public static function v2(): bool
    {
        return (bool) config('portal.registration.wizard_v2');
    }

    /**
     * Layout of the invitation and set-up link pages ("Set up your account", "Confirm your details" and their
     * unavailable states): the enrollment's new look with the switch on, else the current one. Same views inside.
     */
    public static function joinLayout(): string
    {
        return self::v2() ? 'join.layout-v2' : 'join.layout';
    }

    /** The class attribute's value for <html>, empty while the switch is off. */
    public static function htmlClass(): string
    {
        return self::v2() ? self::HTML_CLASS : '';
    }
}
