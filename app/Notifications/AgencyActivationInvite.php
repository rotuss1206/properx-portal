<?php

namespace App\Notifications;

use App\Enums\PersonType;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the principal of an agency staff created in Nova (Nova action "Send activation email"): their
 * agency is set up; they sign in to add their people and pay the first year
 * (/member/agency/activate). No link token: the principal already has an account and signs in.
 * Personal data: the first name and the agency's name. Wording: docs/agency-emails.md. Agency frame (AgencyMail).
 */
class AgencyActivationInvite extends Notification
{
    public function __construct(
        private readonly string $firstName,
        private readonly string $agencyName,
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
        $first = trim($this->firstName);

        return AgencyMail::message('Add your people and pay the first year to make your agency active.')
            ->subject('Activate your agency membership with ProPerX Alliance')
            ->greeting('Your agency is ready to activate'.($first !== '' ? ', '.$first : '').'.')
            ->line("ProPerX Alliance has set up {$this->agencyName} in the member portal, with you as its principal.")
            ->line('To make the agency membership active, sign in, add the people joining with you ('.(PersonType::employeesEnabled() ? 'licensed producers and agency employees' : 'licensed producers').'; at least one more person) and pay the first year\'s dues by card or bank account.')
            ->line('Everyone you add then gets their own email invitation to set up their member account.')
            ->action('Activate my agency', route('member.agency.activate'))
            ->line('If you pay for an individual membership on properx.org, ProPerX will take care of it once your agency is active.');
    }
}
