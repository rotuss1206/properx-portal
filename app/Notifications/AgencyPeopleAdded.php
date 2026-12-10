<?php

namespace App\Notifications;

use App\Enums\AgencyTier;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The principal's receipt after adding people (G3): how many, the tier and rate, the prorated
 * amount, the surcharge on its own line, the total and how it was paid. No names (each person
 * gets their own invitation).
 */
class AgencyPeopleAdded extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $people,
        public readonly string $tier,
        public readonly bool $tierChanged,
        public readonly int $rate,
        /** @var list<array{description: string, amount: int}> Stripe's proration lines */
        public readonly array $lines,
        public readonly int $subtotal,
        public readonly int $surcharge,
        public readonly int $total,
        public readonly string $periodEnds,
        public readonly string $paymentMethod,
        /** An existing member moved in by ProPerX staff: no invitation, they already have an account. */
        public readonly bool $moved = false,
    ) {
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
        $ends = CarbonImmutable::parse($this->periodEnds)->format('F j, Y');
        $rows = [];

        foreach ($this->lines as $line) {
            $rows[] = [$line['description'], Money::exact($line['amount'])];
        }

        if ($this->surcharge > 0) {
            $rows[] = ['Credit card surcharge', Money::exact($this->surcharge)];
        }

        $tier = AgencyTier::tryFrom($this->tier)?->label() ?? $this->tier;
        $count = $this->people === 1 ? '1 person' : "{$this->people} people";

        $mail = AgencyMail::message('Your receipt for the change to your roster.')
            ->subject($this->moved ? 'A member was moved to your agency’s ProPerX Alliance membership' : 'People added to your agency’s ProPerX Alliance membership')
            ->greeting('Your roster changed.')
            ->line($this->moved
                ? "{$count} moved to your agency by ProPerX. The prorated payment has been received with your saved payment method. They keep their account, so no invitation is sent; you can see them under My agency."
                : "{$count} added, and the payment has been received. Each of them gets an email invitation to set up their account.")
            ->line(AgencyMail::box('Receipt', $rows, ['Paid · '.$this->paymentMethod, Money::exact($this->total)], "Prorated until your renewal on {$ends}. Dues are non-refundable."));

        if ($this->tierChanged) {
            $mail->line("Your agency has moved up to {$tier}: everyone's rate is now ".Money::format($this->rate).' a year, prorated above for the rest of the year.');
        }

        return $mail->action('View roster', route('member.agency'));
    }
}
