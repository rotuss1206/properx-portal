<?php

namespace App\Services\Stripe;

use App\Enums\AgencyStatus;
use App\Enums\AgencyTier;
use App\Enums\RateType;
use App\Models\Agency;
use App\Models\AgencyRegistrationDraft;
use App\Models\AuditLog;
use App\Notifications\AgencyBankPaymentFailed;
use App\Notifications\AgencyPaymentFailed;
use App\Services\Agencies\AgencyCheckout;
use App\Services\Agencies\AgencyEnrollment;
use App\Services\Agencies\AgencyRosterChanges;
use App\Services\Memberships\MembershipRenewals;
use App\Services\StaffAlerts;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Stripe\Event;
use Stripe\StripeObject;
use Stripe\Subscription;
use Throwable;

/**
 * Stripe events of agencies, picked out before any individual member is looked for, so an
 * agency's event never changes the principal's own profile (and the email fallback for
 * individuals never applies to an agency's customer). An agency is recognized by
 * agencies.stripe_customer_id or, before it exists, by the enrollment's metadata on the
 * subscription (properx_kind = agency_enrollment). Before the agency exists: the first payment
 * (invoice.paid enrolls it if the browser has not yet) and a failed bank payment of the enrollment
 * (it is open again). Once it exists (Agency spec 6, 7): invoice.paid renews it (paid_through_at,
 * active), invoice.payment_failed makes it past due (email to the principal, Nova notification to
 * staff), customer.subscription.updated brings the status, billed headcount, price and
 * cancel_at_period_end, customer.subscription.deleted makes it inactive. People follow: inactive
 * closes their access (MemberProfile::hasRestrictedMembership), past due keeps it. Repeated events
 * stop at stripe_events' id; an event older than agencies.payment_event_at changes no status, and a
 * failure older than the last payment (paid_event_at) changes nothing. The paid period moves only with
 * paid invoices, never with the subscription's own period (Stripe starts it before it is paid). The
 * reminder schedule (dunning) waits for the client.
 */
class AgencyStripeEvents
{
    public function __construct(private AgencyEnrollment $enrollment) {}

    /**
     * @return string|null the outcome, or null when the event is not an agency's
     */
    public function handle(Event $event): ?string
    {
        $object = $event->data->object;
        $customerId = is_string($object->customer ?? null) ? $object->customer : null;
        $metadata = self::subscriptionMetadata($event);
        $agency = $customerId === null ? null : Agency::query()->where('stripe_customer_id', $customerId)->first();

        $kind = $metadata['properx_kind'] ?? null;

        if ($agency === null && $kind !== AgencyCheckout::METADATA_KIND && $kind !== AgencyCheckout::ACTIVATION_KIND) {
            return null;
        }

        // A staff-created agency's first year (AgencyCheckout::startActivation): it has no customer id
        // until it is activated, so it is found by the id in the subscription's metadata.
        if ($agency === null && $kind === AgencyCheckout::ACTIVATION_KIND) {
            return match ($event->type) {
                'invoice.paid' => $this->activationPaid($event, $metadata, $customerId),
                'invoice.payment_failed' => $this->activationFailed($metadata),
                default => 'agency_ignored',
            };
        }

        if ($agency === null) {
            return match ($event->type) {
                'invoice.paid' => $this->paid($event, null, $metadata, $customerId),
                'invoice.payment_failed' => $this->failed($metadata),
                // Before the agency exists (its subscription is created before it is paid).
                default => 'agency_ignored',
            };
        }

        $at = Carbon::createFromTimestamp($event->created);

        // The paid period only moves forward, whatever the order; the status follows the newest event.
        if ($event->type === 'invoice.paid') {
            $this->extend($agency, self::paidThrough($object));

            if ($agency->paid_event_at === null || $at->gt($agency->paid_event_at)) {
                $agency->forceFill(['paid_event_at' => $at])->saveQuietly();
            }
        }

        // A failure is told about unless a later payment settled it. Stripe sends the failure and the
        // subscription's own update within the same second or two, in either order.
        if ($event->type === 'invoice.payment_failed') {
            return $agency->paid_event_at !== null && $agency->paid_event_at->gt($at)
                ? 'agency_stale'
                : $this->overdue($agency, $object, $at);
        }

        if ($agency->payment_event_at !== null && $at->lt($agency->payment_event_at)) {
            return 'agency_stale';
        }

        return match ($event->type) {
            'invoice.paid' => $this->renewed($agency, $at),
            'customer.subscription.created', 'customer.subscription.updated' => $this->subscriptionChanged($agency, $object, $at),
            'customer.subscription.deleted' => $this->ended($agency, $at),
            default => 'agency_ignored',
        };
    }

    /**
     * invoice.paid of an enrolled agency (a renewal, or the first invoice after the page enrolled it).
     */
    private function renewed(Agency $agency, Carbon $at): string
    {
        $agency->forceFill(['payment_event_at' => $at, 'payment_url' => null])->saveQuietly();
        $this->setStatus($agency, AgencyStatus::Active);

        return 'agency_paid';
    }

    /**
     * invoice.payment_failed: past due. Everyone keeps access for now (the reminder schedule and the
     * 14 days of Agency spec 6 wait for the client); the principal is asked to pay, staff are told.
     */
    private function overdue(Agency $agency, StripeObject $invoice, Carbon $at): string
    {
        $payUrl = is_string($invoice->hosted_invoice_url ?? null) ? $invoice->hosted_invoice_url : null;
        // Told once per overdue invoice: Stripe's retries of the same invoice repeat its link.
        $told = $agency->status === AgencyStatus::PastDue && $agency->payment_url !== null && $agency->payment_url === $payUrl;

        $agency->forceFill(['payment_url' => $payUrl ?? $agency->payment_url])->saveQuietly();
        AuditLog::record('agency_payment_failed', $agency, details: array_filter(['invoice' => is_string($invoice->id ?? null) ? $invoice->id : null]));

        // A newer event (the subscription's update, or its end) already set the status.
        if ($agency->payment_event_at === null || $at->gte($agency->payment_event_at)) {
            $agency->forceFill(['payment_event_at' => $at])->saveQuietly();
            $this->setStatus($agency, AgencyStatus::PastDue);
        }

        if ($agency->status === AgencyStatus::PastDue && ! $told) {
            $this->tellAboutOverdue($agency);
        }

        // No grace period configured (portal.payments.grace_days = 0): the membership expires now.
        if ($agency->status === AgencyStatus::PastDue && (int) config('portal.payments.grace_days') === 0) {
            app(MembershipRenewals::class)->expireAgency($agency);

            return 'agency_inactive';
        }

        return 'agency_past_due';
    }

    /**
     * customer.subscription.created / .updated: the status, how many people are billed, the price
     * (tier and rate type, by lookup key) and whether it ends at the period's end.
     */
    private function subscriptionChanged(Agency $agency, StripeObject $subscription, Carbon $at): string
    {
        $item = ($subscription->items->data ?? [])[0] ?? null;
        $lookupKey = is_string($item?->price?->lookup_key ?? null) ? $item->price->lookup_key : null;
        $priced = $lookupKey === null ? null : self::tierFor($lookupKey);

        $changes = array_filter([
            'billed_headcount' => is_int($item?->quantity ?? null) ? $item->quantity : null,
            'cancel_at_period_end' => (bool) ($subscription->cancel_at_period_end ?? false),
            'payment_event_at' => $at,
        ], fn ($value) => $value !== null);

        if ($priced !== null && ($agency->tier !== $priced['tier'] || $agency->rate_type !== $priced['rate_type'])) {
            AuditLog::record('agency_price_changed_in_stripe', $agency, details: [
                'from' => [$agency->tier?->value, $agency->rate_type?->value],
                'to' => [$priced['tier']->value, $priced['rate_type']->value],
            ]);
            $changes += ['tier' => $priced['tier'], 'rate_type' => $priced['rate_type']];
        }

        $agency->forceFill($changes)->saveQuietly();

        $status = match ((string) ($subscription->status ?? '')) {
            'active', 'trialing' => AgencyStatus::Active,
            'past_due', 'unpaid' => AgencyStatus::PastDue,
            'canceled', 'incomplete_expired' => AgencyStatus::Inactive,
            default => null, // incomplete, paused: no change
        };

        // No paid period from here: Stripe starts the next period (still "active") before its invoice
        // is paid. invoice.paid and the enrollment set paid_through_at.

        // Stripe keeps a subscription "past_due" after the grace period made the agency inactive:
        // only a payment (invoice.paid, or "active") opens access again.
        if ($status === AgencyStatus::PastDue && $agency->status === AgencyStatus::Inactive) {
            $status = null;
        }

        // The principal and staff hear about it from invoice.payment_failed, which brings the invoice's link.
        if ($status !== null) {
            $this->setStatus($agency, $status);
        }

        return 'agency_updated';
    }

    /**
     * customer.subscription.deleted: the membership has ended; everyone becomes inactive.
     */
    private function ended(Agency $agency, Carbon $at): string
    {
        $agency->forceFill(['payment_event_at' => $at, 'cancel_at_period_end' => false, 'payment_url' => null])->saveQuietly();
        // Inactive with its people, and the "expired" emails (each once; a staff cancellation
        // that already wrote to the principal is not repeated).
        app(MembershipRenewals::class)->expireAgency($agency);

        return 'agency_inactive';
    }

    /**
     * The agency's status, and its people's (Agency spec 7, D2): inactive makes everyone inactive;
     * leaving inactive makes them active again. Audited with from / to.
     */
    private function setStatus(Agency $agency, AgencyStatus $to): bool
    {
        $from = $agency->status;
        $changed = $agency->changeStatus($to);

        // Paid again after a break: the founding rate ends with this period.
        if ($changed && $from === AgencyStatus::Inactive && $to === AgencyStatus::Active) {
            app(AgencyRosterChanges::class)->endFoundingAfterLapse($agency);
        }

        return $changed;
    }

    private function extend(Agency $agency, ?CarbonInterface $paidThrough): void
    {
        if ($paidThrough !== null && ($agency->paid_through_at === null || $paidThrough->gt($agency->paid_through_at))) {
            $agency->forceFill(['paid_through_at' => $paidThrough])->saveQuietly();
        }
    }

    /**
     * The principal by email (a link to pay: Stripe's page of the invoice, else PAYMENT_PORTAL_URL),
     * and staff who see agencies by a Nova notification. No names or amounts.
     */
    private function tellAboutOverdue(Agency $agency): void
    {
        $email = $agency->principal?->email;
        $payUrl = $agency->payment_url ?: (config('portal.payments.payment_url') ?: null);

        if (is_string($email) && $email !== '') {
            try {
                // At once rather than queued: the invoice link would otherwise wait in the jobs table.
                $agency->principal->notifyNow(new AgencyPaymentFailed($payUrl));
            } catch (Throwable $e) {
                Log::warning('Agency payment failed email could not be sent', ['agency' => $agency->getKey(), 'error' => $e::class]);
            }
        }

        StaffAlerts::raise('payment_failed', $agency, "An agency's membership payment failed (agency #{$agency->getKey()}). It is past due.", '/resources/agencies/'.$agency->getKey());
    }

    /**
     * The tier and rate type of an agency price's lookup key (config/agency.php).
     *
     * @return array{tier: AgencyTier, rate_type: RateType}|null
     */
    private static function tierFor(string $lookupKey): ?array
    {
        foreach (AgencyPriceCatalog::expected() as $expected) {
            if ($expected['lookupKey'] === $lookupKey) {
                return ['tier' => $expected['tier'], 'rate_type' => $expected['rateType']];
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $metadata
     */
    private function paid(Event $event, ?Agency $agency, array $metadata, ?string $customerId): string
    {
        $object = $event->data->object;
        $paidThrough = self::paidThrough($object);

        $subscriptionId = self::subscriptionId($object);
        $draft = AgencyRegistrationDraft::query()->find((int) ($metadata['properx_draft_id'] ?? 0));

        if ($subscriptionId === null || $customerId === null || ! is_array($draft?->data['payment']['snapshot'] ?? null)) {
            Log::warning('Agency enrollment paid but its draft is gone', ['event' => $event->id, 'subscription' => $subscriptionId]);

            return 'agency_unmatched';
        }

        // Also a bank payment that cleared after the page was left on "processing": the principal's
        // welcome email (AgencyEnrollment::complete) tells them.
        $result = $this->enrollment->complete($draft, $subscriptionId, $customerId, $paidThrough, Carbon::createFromTimestamp((int) $event->created));

        return $result['created'] ? 'agency_enrolled' : 'agency_paid';
    }

    /**
     * The first invoice of a staff-created agency's activation: activates it if the principal's page
     * has not (also a bank payment that cleared after the page was left).
     *
     * @param  array<string, string>  $metadata
     */
    private function activationPaid(Event $event, array $metadata, ?string $customerId): string
    {
        $object = $event->data->object;
        $subscriptionId = self::subscriptionId($object);
        $agency = Agency::query()->find((int) ($metadata['properx_agency_id'] ?? 0));

        if ($subscriptionId === null || $customerId === null || $agency === null) {
            Log::warning('Agency activation paid but its agency is gone', ['event' => $event->id, 'subscription' => $subscriptionId]);

            return 'agency_unmatched';
        }

        if ($agency->stripe_subscription_id !== $subscriptionId && ($agency->activation['subscription'] ?? null) !== $subscriptionId) {
            Log::warning('Agency activation paid for a subscription the agency is not waiting for', ['event' => $event->id, 'agency' => $agency->getKey(), 'subscription' => $subscriptionId]);

            return 'agency_unmatched';
        }

        $result = $this->enrollment->activate($agency, $subscriptionId, $customerId, self::paidThrough($object), Carbon::createFromTimestamp((int) $event->created));

        return $result['created'] ? 'agency_activated' : 'agency_paid';
    }

    /**
     * A bank payment of an activation that was processing failed: the principal can pay again on
     * /member/agency/activate, and gets an email saying so.
     *
     * @param  array<string, string>  $metadata
     */
    private function activationFailed(array $metadata): string
    {
        $agency = Agency::query()->find((int) ($metadata['properx_agency_id'] ?? 0));
        $activation = $agency?->activation;

        if ($agency === null || ! $agency->needsActivation() || ($activation['status'] ?? null) !== 'processing') {
            return 'agency_ignored';
        }

        $agency->forceFill(['activation' => [
            'status' => 'failed',
            'message' => "Your bank didn't complete the payment, so nothing was charged. Please choose another bank account or a card.",
            'snapshot' => null,
            // The activation page puts these back on the list (the email says the list is saved).
            'people' => $activation['snapshot']['people']['rows'] ?? [],
        ] + $activation])->saveQuietly();

        try {
            $agency->principal?->notifyNow(new AgencyBankPaymentFailed(route('member.agency.activate'), activation: true));
        } catch (Throwable $e) {
            Log::warning('Agency activation: the failed bank payment email could not be sent', ['agency' => $agency->getKey(), 'error' => $e::class]);
        }

        return 'agency_payment_failed';
    }

    /**
     * A bank payment that was processing failed: the enrollment opens again, and the principal
     * gets a link back to it. A card declined while the person is on the page also fails an
     * invoice; that one is left to the page.
     *
     * @param  array<string, string>  $metadata
     */
    private function failed(array $metadata): string
    {
        $draft = AgencyRegistrationDraft::query()->find((int) ($metadata['properx_draft_id'] ?? 0));
        $payment = $draft?->data['payment'] ?? null;

        if ($draft === null || ($payment['status'] ?? null) !== 'processing') {
            return 'agency_ignored';
        }

        $email = (string) ($payment['snapshot']['principal']['email'] ?? '');
        $token = $draft->issueToken();
        $draft->data = ['payment' => [
            'status' => 'failed',
            'message' => "Your bank didn't complete the payment, so nothing was charged. Please choose another bank account or a card.",
            'snapshot' => null,
        ] + $payment] + $draft->data;
        $draft->extend();
        $draft->save();

        if ($email !== '') {
            try {
                Notification::route('mail', $email)->notifyNow(new AgencyBankPaymentFailed(route('join.agency.continue', $token)));
            } catch (Throwable $e) {
                Log::warning('Agency enrollment: the failed bank payment email could not be sent', ['draft' => $draft->getKey(), 'error' => $e::class]);
            }
        }

        return 'agency_payment_failed';
    }

    /**
     * The subscription's metadata: on the subscription itself, or copied onto its invoices
     * (parent.subscription_details in newer API versions, subscription_details before).
     *
     * @return array<string, string>
     */
    public static function subscriptionMetadata(Event $event): array
    {
        $object = $event->data->object;

        $metadata = str_starts_with($event->type, 'customer.subscription.')
            ? ($object->metadata ?? null)
            : ($object->parent->subscription_details->metadata ?? $object->subscription_details->metadata ?? null);

        return $metadata instanceof StripeObject ? array_filter($metadata->toArray(), 'is_string') : [];
    }

    public static function subscriptionId(StripeObject $invoice): ?string
    {
        $id = $invoice->parent->subscription_details->subscription ?? $invoice->subscription ?? null;

        return is_string($id) ? $id : null;
    }

    /**
     * End of the period an invoice paid for: its lines' period end.
     */
    public static function paidThrough(StripeObject $invoice): ?Carbon
    {
        $ends = array_filter(array_map(fn ($line) => $line->period->end ?? null, $invoice->lines->data ?? []), fn ($end) => is_int($end) && $end > 0);

        return $ends === [] ? null : Carbon::createFromTimestamp(max($ends));
    }
}
