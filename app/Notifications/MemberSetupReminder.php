<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Laravel\Nova\Nova;

/**
 * Reminds an individual member to finish setting up their portal account
 * (app:send-setup-reminders). Never signed in: with a new one-time set-up link. Signed in but
 * without two-factor: with the sign-in page, which leads to the two-factor setup. Sent at once,
 * never queued: the token exists only in this email. No member data beyond the first name.
 */
class MemberSetupReminder extends Notification
{
    public function __construct(
        private readonly string $firstName = '',
        private readonly ?string $token = null,
        private readonly ?CarbonInterface $expiresAt = null,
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
        $mail = (new MailMessage)
            ->subject('Reminder: finish setting up your ProPerX Alliance account')
            ->greeting($this->firstName !== '' ? "Hello {$this->firstName}," : 'Hello,');

        if ($this->token !== null && $this->expiresAt !== null) {
            $mail->line('Your ProPerX Alliance member portal account is waiting for you. Set it up to access your alliance benefits and manage your membership.')
                ->line('It takes two steps: choose a password, then turn on two-factor sign-in, which keeps your account safe.')
                ->action('Set up my account', route('join.setup', $this->token))
                ->line('This link works once, replaces any earlier one and expires on '.$this->expiresAt->timezone(config('portal.schedule_timezone'))->format('F j, Y').'. If it has expired, use "Forgot your password?" on the sign-in page or ask ProPerX Alliance for a new link.');
        } else {
            $mail->line('You have signed in to the ProPerX Alliance member portal, but two-factor sign-in is not set up yet. It is the last step before you can access your alliance benefits and manage your membership.')
                ->line('Sign in with your password and follow the steps on the screen.')
                ->action('Finish setting up', url(Nova::url('/login')));
        }

        return $mail
            ->line('If you were not expecting this email, you can ignore it.')
            ->salutation("Regards,\nProPerX Alliance");
    }
}
