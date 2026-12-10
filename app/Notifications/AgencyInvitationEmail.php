<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation of a person on an enrolled agency, and its reminders (Agency spec 7). Sent at
 * once (notifyNow) by App\Services\Agencies\AgencyInvitations, never queued: the token exists
 * only in this email. No names, agency details or other member data. Wording: docs/agency-emails.md.
 */
class AgencyInvitationEmail extends Notification
{
    public function __construct(
        private readonly string $token,
        private readonly CarbonInterface $expiresAt,
        private readonly bool $reminder = false,
        /** The reminder's day (3 or 7, ReminderType); day 7 also tells the principal. */
        private readonly ?int $day = null,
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
        $expires = 'This link works once and expires on '.$this->expiresAt->timezone(config('portal.schedule_timezone'))->format('F j, Y').'. If it has expired, open it anyway and ask for a new invitation.';
        $reason = 'You’re receiving this because your agency enrolled you in ProPerX Alliance.';

        if ($this->reminder) {
            $message = AgencyMail::message('It takes a few minutes to set up your account.', $reason)
                ->subject('Reminder: set up your ProPerX Alliance member account')
                ->greeting('Your ProPerX membership is waiting.')
                ->line('Your agency enrolled you in ProPerX Alliance'.($this->day !== null ? ' '.$this->day.' days ago' : '').', and your membership is paid for. It takes a few minutes to set up your account.');

            if ($this->day === 7) {
                $message->line('We’ve let your agency’s principal know.');
            }
        } else {
            $message = AgencyMail::message('Your membership is paid. Set up your account.', $reason)
                ->subject('Your agency has enrolled you in ProPerX Alliance')
                ->greeting('Your agency added you to ProPerX Alliance.')
                ->line('Your membership is already paid by your agency. Set up your account to see your benefits: choose a password, turn on two-factor sign-in (a passkey or an authenticator app), then check your profile and accept the terms.');
        }

        return $message
            ->action('Set up my account', route('join.invitation', $this->token))
            ->line($expires)
            ->line('If you were not expecting this email, you can ignore it.');
    }
}
