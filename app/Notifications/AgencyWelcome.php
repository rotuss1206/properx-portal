<?php

namespace App\Notifications;

use App\Enums\AgencyTier;
use App\Enums\RateType;
use App\Support\Money;
use App\Support\RenewalDays;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * To the principal once the agency is enrolled (Agency spec 7), right after the client's welcome
 * (AgencyOwnerWelcome): the receipt (dues, the credit card surcharge on its own line, tier, people,
 * renewal date) and their own one-time link to set a password and two-factor sign-in. Sent at once (notifyNow), never queued: the token
 * exists only in this email. Greets the principal by first name (client-approved); no other names or agency details. Wording: docs/agency-emails.md.
 * Without a token (an agency staff created, activated by a principal who already has an account,
 * AgencyInvitations::welcomeActivatedPrincipal) it is the receipt with a link to sign in instead.
 */
class AgencyWelcome extends Notification
{
    /**
     * @param  array{subtotal: int, surcharge: int, total: int, tier: string, rate_type: string, headcount: int, seats?: int, rate?: int, partner_rate_applied?: bool}  $receipt
     */
    public function __construct(
        private readonly ?string $token,
        private readonly ?CarbonInterface $expiresAt,
        private readonly array $receipt,
        private readonly ?CarbonInterface $renewsAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = trim((string) ($notifiable->memberProfile->first_name ?? ''));
        // The principal is on the roster too; the others get invitations.
        $others = max(0, (int) $this->receipt['headcount'] - 1);

        if ($this->token === null || $this->expiresAt === null) {
            return AgencyMail::message('Your agency is active. Your receipt is inside.', 'You’re receiving this because you activated your agency’s ProPerX Alliance membership.')
                ->subject('Your ProPerX Alliance agency receipt')
                ->greeting('Your agency is active'.($first !== '' ? ', '.$first : '').'.')
                ->line('Thank you: your agency membership is active and your payment has been received.')
                ->line($this->receiptBox())
                ->line('Everyone you added gets their own email invitation to set up their member account. We remind those who have not done so after 3 and 7 days, and copy you on the second reminder.')
                ->action('Open my agency', route('member.agency'));
        }

        return AgencyMail::message('Your receipt and account setup are inside.', 'You’re receiving this because you enrolled your agency in ProPerX Alliance.')
            ->subject('Your ProPerX Alliance receipt and account setup')
            ->greeting('Your agency is enrolled'.($first !== '' ? ', '.$first : '').'.')
            ->line($others === 0
                ? 'Welcome to ProPerX Alliance. Your payment has been received. You can add your people from your agency page at any time.'
                : 'Welcome to ProPerX Alliance. Your payment has been received, and we’ve emailed '.($others === 1 ? 'the other person' : 'each of the other '.$others.' people').' on your roster an invitation to set up their member account. We remind anyone who hasn’t after 3 and 7 days, and copy you on the second reminder.')
            ->line($this->receiptBox())
            ->line('Your own account is ready too. Choose your password, then turn on two-factor sign-in (a passkey or an authenticator app).')
            ->action('Set up my account', route('join.invitation', $this->token))
            ->line('This link works once and expires on '.$this->expiresAt->timezone(config('portal.schedule_timezone'))->format('F j, Y').'. After that, use "Forgot your password?" on the sign-in page.');
    }

    /**
     * The receipt in the frame's grey box. Amounts and plan only.
     */
    private function receiptBox(): HtmlString
    {
        $tier = AgencyTier::tryFrom($this->receipt['tier'])?->label() ?? 'Agency';
        $headcount = (int) $this->receipt['headcount'];
        $rate = (int) ($this->receipt['rate'] ?? 0);
        $kind = ($this->receipt['partner_rate_applied'] ?? false)
            ? 'Partner rate'
            : (RateType::tryFrom($this->receipt['rate_type'])?->label() ?? 'Standard').' rate';

        // The two-member minimum: a principal alone pays for two (AgencyPricingService::billableSeats).
        $seats = (int) ($this->receipt['seats'] ?? $headcount);
        $people = $headcount.' '.($headcount === 1 ? 'person' : 'people');
        $dues = match (true) {
            $rate > 0 && $seats > $headcount => "{$tier} · {$people} · minimum {$seats} members × ".Money::format($rate),
            $rate > 0 && $seats < $headcount => "{$tier} · {$people} · {$seats} billed × ".Money::format($rate),
            $rate > 0 => "{$tier} · {$people} × ".Money::format($rate),
            default => "{$tier} · {$people}",
        };
        $rows = [[$dues, Money::exact($this->receipt['subtotal'])]];

        if ($this->receipt['surcharge'] > 0) {
            $rows[] = ['Credit card surcharge ('.rtrim(rtrim(number_format(config('agency.credit_card_surcharge_basis_points') / 100, 2), '0'), '.').'%)', Money::exact($this->receipt['surcharge'])];
        }

        $renews = $this->renewsAt !== null
            ? ' Renews '.$this->renewsAt->timezone(config('portal.schedule_timezone'))->format('F j, Y').'; we’ll email you '.RenewalDays::phrase().' before.'
            : '';

        return AgencyMail::box('Receipt', $rows, ['Total paid', Money::exact($this->receipt['total'])], $kind.'.'.$renews.' Dues are non-refundable.');
    }
}
