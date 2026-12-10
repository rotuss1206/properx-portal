<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the principal when the bank (ACH) payment of an agency enrollment fails: the enrollment is
 * open again and a one-time link leads back to it. Sent at once rather than queued, like the
 * "continue" email, so the link's token never waits in the jobs table. No member data.
 * $activation: the first payment of an agency staff created; the link is the principal's
 * activation page (they sign in), not a one-time link.
 */
class AgencyBankPaymentFailed extends Notification
{
    public function __construct(public readonly string $url, public readonly bool $activation = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->activation) {
            return AgencyMail::message('Your list of people is saved. Choose another way to pay.')
                ->subject('Your ProPerX Alliance agency membership needs another payment')
                ->greeting('Your bank payment didn’t go through.')
                ->line("Your bank didn't complete the payment for your agency membership, so nothing was charged and your agency is not active yet.")
                ->line('Your list of people is saved. Sign in and choose another bank account or a card.')
                ->action('Activate my agency', $this->url);
        }

        return AgencyMail::message('Your answers are saved. Choose another way to pay.', 'You’re receiving this because you started an agency enrollment with ProPerX Alliance.')
            ->subject('Your ProPerX Alliance agency enrollment needs another payment')
            ->greeting('Your bank payment didn’t go through.')
            ->line("Your bank didn't complete the payment for your agency enrollment, so nothing was charged and your agency is not enrolled yet.")
            ->line('Your answers are saved. Use the button below to choose another bank account or a card.')
            ->action('Continue enrollment', $this->url)
            ->line('The link works once.');
    }
}
