<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * The agency emails' own frame (Figma "Email template frame", 13:221): a navy band with the white logo, the white
 * card on a light blue page, one yellow button, data in a grey box, a footer with the phone and, when
 * portal.brand.mailing_address is set, the postal address. Template resources/views/mail/agency-message.blade.php, layout
 * vendor/mail/{html,text}/agency.blade.php, theme vendor/mail/html/themes/agency.css. Members' other emails keep
 * the portal's frame. Bodies follow the email rules: no names but the reader's own first name, counts instead of
 * lists of people, subjects without personal data.
 */
final class AgencyMail
{
    public const THEME = 'agency';

    public const TEMPLATE = 'mail.agency-message';

    public const DEFAULT_REASON = 'You’re receiving this because of your agency’s ProPerX Alliance membership.';

    /**
     * @param  string  $preheader  The line mail clients show after the subject; hidden in the body.
     * @param  bool  $replies  The message has a reply-to address that ProPerX reads.
     * @param  bool  $contact  "Questions? Call …" (not for staff's own notices).
     */
    public static function message(string $preheader, ?string $reason = null, bool $replies = false, bool $contact = true): MailMessage
    {
        return (new MailMessage)
            ->theme(self::THEME)
            ->markdown(self::TEMPLATE, [
                'preheader' => $preheader,
                'reason' => $reason ?? self::DEFAULT_REASON,
                'replies' => $replies,
                'contact' => $contact,
            ]);
    }

    /**
     * The grey data box (receipt, renewal, plan). One HTML block, so the markdown around it stays intact; the
     * text part reads it as "label value" lines.
     *
     * @param  list<array{0: string, 1: string}>  $rows
     * @param  array{0: string, 1: string}|null  $total
     */
    public static function box(?string $title, array $rows, ?array $total = null, ?string $note = null): HtmlString
    {
        $html = '<table class="data-box" width="100%" cellpadding="0" cellspacing="0" role="presentation">'."\n";

        if ($title !== null) {
            $html .= '<tr><td class="data-box-title" colspan="2">'.e($title).'</td></tr>'."\n";
        }

        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td class="data-box-label">'.e($label).'</td> <td class="data-box-value">'.e($value).'</td></tr>'."\n";
        }

        if ($total !== null) {
            $html .= '<tr><td class="data-box-total">'.e($total[0]).'</td> <td class="data-box-total data-box-value">'.e($total[1]).'</td></tr>'."\n";
        }

        if ($note !== null) {
            $html .= '<tr><td class="data-box-note" colspan="2">'.e($note).'</td></tr>'."\n";
        }

        return new HtmlString($html.'</table>');
    }
}
