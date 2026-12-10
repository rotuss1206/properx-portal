<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Staff's "Send set-up link" to an individual member who has never signed in. Sent at once
 * (notifyNow) by App\Services\Members\MemberSetupLinks, never queued: the token exists only in
 * this email. No member data beyond the first name.
 */
class MemberSetupLinkEmail extends Notification
{
    public function __construct(
        private readonly string $token,
        private readonly CarbonInterface $expiresAt,
        private readonly string $firstName = '',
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
        return (new MailMessage)
            ->subject('Set up your ProPerX Alliance member account')
            ->greeting($this->firstName !== '' ? "Hello {$this->firstName}," : 'Hello,')
            ->line('Your ProPerX Alliance membership is in the member portal, and your account is waiting to be set up.')
            ->line('Choose a password, then turn on two-factor sign-in (a passkey or an authenticator app).')
            ->action('Set up my account', route('join.setup', $this->token))
            ->line('This link works once and expires on '.$this->expiresAt->timezone(config('portal.schedule_timezone'))->format('F j, Y').'. If it has expired, use "Forgot your password?" on the sign-in page or ask ProPerX Alliance for a new link.')
            ->line('If you were not expecting this email, you can ignore it.')
            ->salutation("Regards,\nProPerX Alliance");
    }
}
