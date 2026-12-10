<?php

namespace App\Notifications;

use App\Models\Agency;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Laravel\Nova\Nova;

/**
 * "New agency enrolled" by email to portal.invitations.staff_email, when it is set (staff always
 * get it in Nova). The agency's id, tier and number of people only: no names or identifiers.
 * $activated: an agency staff created, paid by its principal (AgencyEnrollment::activate); staff
 * are reminded of the principal's individual membership, which the portal does not cancel.
 */
class AgencyEnrolledStaff extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $agencyId, public readonly bool $activated = false)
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
        $agency = Agency::query()->find($this->agencyId);
        $headcount = (int) $agency?->headcount;
        $rate = $agency?->currentRate();
        $rows = [
            ['Agency', '#'.$this->agencyId],
            ['Tier', $agency?->tier?->label() ?? 'Unknown'],
            ['People', (string) $headcount],
        ];

        if ($rate !== null) {
            $rows[] = ['Annual dues', Money::exact($rate * $agency->billingHeadcount())];
        }

        if ($this->activated) {
            $profile = $agency?->principal?->memberProfile;
            $individual = $profile !== null && (filled($profile->stripe_subscription_id) || filled($profile->stripe_customer_id));

            return AgencyMail::message('An agency created in the portal was paid by its principal.', 'You’re receiving this because this address gets ProPerX’s new agency notices.', contact: false)
                ->subject('Agency activated')
                ->greeting('An agency was activated.')
                ->line('An agency created in the portal has been activated and paid by its principal. The people added have been invited. Licensed producers are waiting for their NPN and state to be checked.')
                ->line(AgencyMail::box(null, $rows, note: 'No NPNs or license details in this email.'))
                ->line($individual
                    ? 'The principal also has an individual membership. The portal does not cancel it: if they pay for it on properx.org, cancel it there (WordPress / Stripe). Nothing is refunded or credited.'
                    : 'If the principal pays for an individual membership on properx.org, cancel it there. The portal does not.')
                ->action('Open the agency', url(Nova::url('/resources/agencies/'.$this->agencyId)));
        }

        return AgencyMail::message('A new agency membership was paid.', 'You’re receiving this because this address gets ProPerX’s new agency notices.', contact: false)
            ->subject('New agency enrolled')
            ->greeting('A new agency just enrolled.')
            ->line('A new agency membership was paid and the invitations went out. Licensed producers are waiting for their NPN and state to be checked.')
            ->line(AgencyMail::box(null, $rows, note: 'No NPNs or license details in this email.'))
            ->action('View agency', url(Nova::url('/resources/agencies/'.$this->agencyId)));
    }
}
