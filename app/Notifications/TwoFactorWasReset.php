<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Laravel\Nova\Nova;

/**
 * Tells someone that staff removed their two-factor methods (App\Auth\TwoFactorReset), so a reset
 * they did not ask for does not pass unnoticed. Nothing about the account beyond that.
 */
class TwoFactorWasReset extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct()
    {
        $this->afterCommit();
    }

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
            ->subject('Your ProPerX Alliance two-factor authentication was reset')
            ->greeting('Hello,')
            ->line('ProPerX Alliance staff reset the two-factor authentication on your account. Your passkeys, authenticator app, emailed codes and recovery codes no longer work, and you have been signed out everywhere.')
            ->line('Sign in with your password to set up two-factor authentication again. You will get new recovery codes.')
            ->action('Sign in', url(Nova::url('/login')))
            ->line('If you did not ask for this, change your password now with "Forgot your password?" on the sign-in page, then contact ProPerX Alliance.')
            ->salutation("Regards,\nProPerX Alliance");
    }
}
