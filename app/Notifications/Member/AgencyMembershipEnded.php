<?php

namespace App\Notifications\Member;

use App\Notifications\AgencyMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To each person of an agency (not its principal, who gets MembershipExpired) when the agency's
 * membership expires or ends (H2-H3). Email and the bell; nothing about the agency's payment.
 */
class AgencyMembershipEnded extends Notification implements ShouldQueue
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
        return ['database', 'mail'];
    }

    /**
     * @return array<string, never>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('portal.registration.individual_url');
        $mail = AgencyMail::message('Your membership through your agency is inactive.')
            ->subject('Your agency’s ProPerX Alliance membership has ended')
            ->greeting('Your agency’s membership has ended.')
            ->line("Your agency's ProPerX Alliance membership has ended, so your membership is inactive.")
            ->line('You can still sign in, but your certificate, the compliance library and documents are closed. If your agency renews, your access returns automatically.')
            ->line('Questions about it? Please ask your agency or contact ProPerX.'.($url ? ' To stay a member on your own, you can apply for an individual membership.' : ''));

        return $url
            ? $mail->action('Continue individually', (string) $url)
            : $mail->action('Open the member portal', route('member.dashboard'));
    }
}
