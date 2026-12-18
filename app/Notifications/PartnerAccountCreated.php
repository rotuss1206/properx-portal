<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Sent to a new partner login (Nova, Partner Logins): nobody chooses the password for them, they
 * set it through the password reset page, then set up two-factor authentication and land in the
 * partner area. The link is created when the email is sent (single use, auth.passwords expiry);
 * "Forgot your password?" issues a new one. No agent or member data in the body.
 */
class PartnerAccountCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct()
    {
        // Only once the account is committed (Nova creates it inside a transaction).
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
        $url = route('nova.pages.password.reset', ['token' => Password::broker()->createToken($notifiable)]);
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');
        $partner = $notifiable->partnerCode?->partner_name;

        return (new MailMessage)
            ->subject('Your ProPerX Alliance partner account')
            ->greeting('Hello,')
            ->line('A partner account has been created for you'.($partner ? " for {$partner}" : '').' in the ProPerX Alliance portal. There you see how many of your agents '.(config('portal.partner_area.opt_ins') ? 'opted in and joined' : 'joined').', and find your share kit.')
            ->line('Choose your password to sign in. You will then set up two-factor authentication.')
            ->action('Set your password', $url)
            ->line("The link works once and expires in {$minutes} minutes. After that, use \"Forgot your password?\" on the sign-in page.")
            ->salutation("Regards,\nProPerX Alliance");
    }
}
