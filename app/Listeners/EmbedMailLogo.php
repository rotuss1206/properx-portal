<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;

/**
 * Puts the logo inside every email whose header asks for it (resources/views/vendor/mail/html/
 * header.blade.php: the colour logo; html/agency.blade.php, the agency emails: the white logo on the navy
 * band): nothing is fetched from outside when the message is opened.
 */
class EmbedMailLogo
{
    public const CONTENT_ID = 'properx-logo';

    /** Not a prefix of CONTENT_ID's reference, so each is found on its own. */
    public const CONTENT_ID_WHITE = 'properx-white-logo';

    public function handle(MessageSending $event): void
    {
        $html = $event->message->getHtmlBody();

        if (! is_string($html)) {
            return;
        }

        if (str_contains($html, 'cid:'.self::CONTENT_ID.'"')) {
            $event->message->embedFromPath(public_path('portal/img/logo-color@2x.png'), self::CONTENT_ID, 'image/png');
        }

        if (str_contains($html, 'cid:'.self::CONTENT_ID_WHITE.'"')) {
            $event->message->embedFromPath(public_path('portal/img/logo-white@2x.png'), self::CONTENT_ID_WHITE, 'image/png');
        }
    }
}
