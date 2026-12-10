<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The 6-digit code of the "emailed code" two-factor method. Sent at once (notifyNow) by
 * App\Auth\EmailCodes, never queued: the code exists only in this email. Nothing about the
 * account beyond the code.
 */
class TwoFactorEmailCode extends Notification
{
    public function __construct(
        private readonly string $code,
        private readonly int $minutes,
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
            ->subject('Your ProPerX Alliance sign-in code')
            ->greeting('Hello,')
            ->line('Your ProPerX Alliance sign-in code is:')
            ->line('**'.substr($this->code, 0, 3).' '.substr($this->code, 3).'**')
            ->line("It works once and expires in {$this->minutes} minutes. Enter it on the page that asked for it.")
            ->line('Nobody at ProPerX Alliance will ever ask you for this code. If you did not just try to sign in, someone may know your password: change it from "Forgot your password?" on the sign-in page.')
            ->salutation("Regards,\nProPerX Alliance");
    }
}
