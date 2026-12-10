<?php

namespace App\Services\Stripe;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\StripeEvent;
use App\Models\User;
use App\Services\Memberships\MembershipRenewals;
use App\Services\StaffAlerts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\Event;

/**
 * Applies Stripe membership payment events to member profiles (Spec 7).
 *
 * Runs as the API Service account. Each event id is processed once; events older
 * than the profile's current status are ignored, as Stripe does not guarantee order.
 */
class StripeWebhookHandler
{
    public const HANDLED_EVENTS = [
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.paid',
        'invoice.payment_failed',
    ];

    public function __construct(private AgencyStripeEvents $agencies) {}

    public static function handles(Event $event): bool
    {
        return in_array($event->type, self::HANDLED_EVENTS, true);
    }

    /**
     * @return string Outcome: duplicate, ignored, unmatched, stale, unchanged or updated; for agencies
     *                (AgencyStripeEvents) agency_enrolled, agency_activated, agency_paid, agency_payment_failed, agency_unmatched or agency_ignored.
     */
    public function handle(Event $event, User $serviceAccount): string
    {
        if (! self::handles($event)) {
            return 'ignored';
        }

        try {
            return DB::transaction(function () use ($event, $serviceAccount) {
                // Claim the event id first: a redelivery hits the primary key and stops here.
                $record = StripeEvent::create(['id' => $event->id, 'type' => $event->type, 'outcome' => 'processing']);

                [$outcome, $profile] = $this->apply($event, $serviceAccount);

                $record->update(['outcome' => $outcome, 'member_profile_id' => $profile?->getKey()] + $this->paymentDetails($event) + ($outcome === 'unmatched' ? $this->pendingFacts($event) : []));
                AuditLog::record('stripe_event_processed', $profile, $serviceAccount);

                return $outcome;
            });
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }
    }

    /**
     * @return array{0: string, 1: MemberProfile|null}
     */
    private function apply(Event $event, User $serviceAccount): array
    {
        // Agencies first: their events never reach an individual member (Agency spec 6).
        $agencyOutcome = $this->agencies->handle($event);

        if ($agencyOutcome !== null) {
            return [$agencyOutcome, null];
        }

        $object = $event->data->object;
        $customerId = is_string($object->customer ?? null) ? $object->customer : null;
        $email = $object->customer_email ?? null;

        $profile = $this->findProfile($customerId, $email);

        if ($profile === null) {
            // IDs only: no email or other member data in logs.
            Log::warning('Stripe event could not be matched to a member', [
                'event' => $event->id,
                'type' => $event->type,
                'customer' => $customerId,
            ]);

            return ['unmatched', null];
        }

        if ($customerId !== null && $profile->stripe_customer_id === null) {
            $profile->stripe_customer_id = $customerId;
        }

        return $this->applyFacts($profile, $this->statusFor($event), $this->paidThroughFor($event), Carbon::createFromTimestamp($event->created), $serviceAccount);
    }

    /**
     * Applies what an event (or the Stripe API) says about a member's payment.
     *
     * @return array{0: string, 1: MemberProfile}
     */
    public function applyFacts(MemberProfile $profile, ?PaymentStatus $status, ?Carbon $paidThrough, Carbon $occurredAt, User $serviceAccount): array
    {
        // The paid period only moves forward, whatever order the events arrive in.
        $extended = $paidThrough !== null && ($profile->paid_through_at === null || $paidThrough->gt($profile->paid_through_at));

        if ($extended) {
            $profile->paid_through_at = $paidThrough;
        }

        if ($profile->payment_event_at !== null && $occurredAt->lt($profile->payment_event_at)) {
            $profile->save(); // keep a newly linked customer id and a later paid period

            return ['stale', $profile];
        }

        $profile->payment_event_at = $occurredAt;

        if ($status === null || $status === $profile->payment_status) {
            $profile->save();

            return [$extended ? 'updated' : 'unchanged', $profile];
        }

        $from = $profile->payment_status;
        $profile->payment_status = $status;
        $profile->payment_status_updated_at = $occurredAt; // grace period counts from the change
        $profile->save();

        AuditLog::record('payment_status_changed', $profile, $serviceAccount, ['from' => $from?->value, 'to' => $status->value]);

        if ($status === PaymentStatus::PastDue) {
            StaffAlerts::raise('payment_failed', $profile, "An individual member's membership payment failed (member profile #{$profile->getKey()}). It is past due.", '/resources/member-profiles/'.$profile->getKey());
        }

        // The membership is over: the subscription ended, or a failed renewal with no grace period
        // (portal.payments.grace_days = 0). Past due with grace: app:expire-memberships, later.
        if ($status === PaymentStatus::Canceled || ($status === PaymentStatus::PastDue && (int) config('portal.payments.grace_days') === 0)) {
            app(MembershipRenewals::class)->expireIndividual($profile);
        }

        return ['updated', $profile];
    }

    /**
     * Applies the events that arrived for this customer before the member existed (or before the
     * customer id was known), oldest first. Called when a paid application links the customer.
     */
    public function applyPendingEvents(MemberProfile $profile, User $serviceAccount): void
    {
        if (blank($profile->stripe_customer_id)) {
            return;
        }

        $events = StripeEvent::query()
            ->where('outcome', 'unmatched')
            ->where('stripe_customer_id', $profile->stripe_customer_id)
            ->orderBy('event_created_at')
            ->get();

        foreach ($events as $event) {
            $this->applyFacts(
                $profile,
                $event->pending_status === null ? null : PaymentStatus::from($event->pending_status),
                $event->pending_paid_through_at === null ? null : Carbon::parse($event->pending_paid_through_at),
                Carbon::parse($event->event_created_at),
                $serviceAccount,
            );

            $event->update(['outcome' => 'replayed', 'member_profile_id' => $profile->getKey()]);
            AuditLog::record('stripe_event_processed', $profile, $serviceAccount);
        }
    }

    /**
     * What an unmatched event says, kept for applyPendingEvents(). Ids, enum values and dates only.
     *
     * @return array<string, mixed>
     */
    private function pendingFacts(Event $event): array
    {
        $customerId = $event->data->object->customer ?? null;

        return [
            'stripe_customer_id' => is_string($customerId) ? $customerId : null,
            'pending_status' => $this->statusFor($event)?->value,
            'pending_paid_through_at' => $this->paidThroughFor($event),
            'event_created_at' => Carbon::createFromTimestamp($event->created),
        ];
    }

    private function statusFor(Event $event): ?PaymentStatus
    {
        $object = $event->data->object;

        return match ($event->type) {
            'customer.subscription.created',
            'customer.subscription.updated' => PaymentStatus::fromSubscriptionStatus((string) ($object->status ?? '')),
            'customer.subscription.deleted' => PaymentStatus::Canceled,
            'invoice.paid' => PaymentStatus::Active,
            'invoice.payment_failed' => PaymentStatus::PastDue,
            default => null,
        };
    }

    /**
     * Amount (cents), currency and plan name of a paid invoice, for the member's activity.
     * The plan is the first line's price nickname, else the line description. Not PHI.
     *
     * @return array{amount?: int, currency?: string, plan_name?: string|null}
     */
    private function paymentDetails(Event $event): array
    {
        if ($event->type !== 'invoice.paid') {
            return [];
        }

        $object = $event->data->object;
        $amount = $object->amount_paid ?? $object->total ?? null;
        $line = ($object->lines->data ?? [])[0] ?? null;
        $plan = $line?->price?->nickname ?? $line?->description ?? null;

        return array_filter([
            'amount' => is_int($amount) ? $amount : null,
            'currency' => is_string($object->currency ?? null) ? strtoupper($object->currency) : null,
            'plan_name' => is_string($plan) && $plan !== '' ? Str::limit($plan, 117) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * End of the paid period: the subscription items' current_period_end (newer API
     * versions moved it off the subscription itself) or the paid invoice lines' period end.
     */
    private function paidThroughFor(Event $event): ?Carbon
    {
        $object = $event->data->object;

        $ends = match ($event->type) {
            'customer.subscription.created',
            'customer.subscription.updated' => array_merge(
                array_map(fn ($item) => $item->current_period_end ?? null, $object->items->data ?? []),
                [$object->current_period_end ?? null],
            ),
            'invoice.paid' => array_map(fn ($line) => $line->period->end ?? null, $object->lines->data ?? []),
            default => [],
        };

        $ends = array_filter($ends, fn ($end) => is_int($end) && $end > 0);

        return $ends === [] ? null : Carbon::createFromTimestamp(max($ends));
    }

    /**
     * Match by Stripe customer id first, then by the member's login email.
     */
    private function findProfile(?string $customerId, ?string $email): ?MemberProfile
    {
        if ($customerId !== null) {
            $profile = MemberProfile::where('stripe_customer_id', $customerId)->first();

            if ($profile !== null) {
                return $profile;
            }
        }

        if (blank($email)) {
            return null;
        }

        return MemberProfile::query()
            ->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [strtolower($email)]))
            ->first();
    }
}
