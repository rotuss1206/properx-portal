{{--
    A bank (ACH) payment of this enrollment is processing (Agency spec 6), in the confirmation's style (no frame of
    its own). The enrollment is locked; Stripe's webhook enrolls the agency when the payment clears (the principal
    gets an email), or opens the enrollment again with a link by email if it fails. App\Services\Stripe\AgencyStripeEvents.
--}}
@php
    $quote = (array) ($payment['snapshot']['quote'] ?? []);
    $tier = \App\Enums\AgencyTier::tryFrom((string) ($quote['tier'] ?? ''));
    $email = $payment['snapshot']['principal']['email'] ?? null;
@endphp
<div>
    <x-join-v2.header title="Agency membership" />
    <main class="jv2-main jv2-done">
        <section class="jv2-done-card" aria-labelledby="processing-title">
            <span class="jv2-done-spinner" aria-hidden="true"></span>
            <h1 id="processing-title">Your bank payment is processing</h1>
            <p class="jv2-lead">Bank payments (ACH) usually take up to 4 business days to clear. We'll email {{ $email ?? 'the principal' }} as soon as your agency is enrolled. You can close this page.</p>
            <dl class="jv2-facts">
                <div><dt>Agency</dt><dd>{{ $payment['snapshot']['agency']['legal_name'] ?? '—' }}</dd></div>
                <div><dt>Tier</dt><dd>{{ $tier?->label() ?? '—' }} · {{ $quote['headcount'] ?? '—' }} people</dd></div>
                <div><dt>Amount</dt><dd>{{ isset($quote['total']) ? \App\Support\Money::exact((int) $quote['total']) : '—' }} · bank account</dd></div>
                <div><dt>Rate</dt><dd>{{ ucfirst((string) ($quote['rate_type'] ?? '')) }} rate</dd></div>
            </dl>
            <p class="jv2-done-note">Your enrollment can't be changed while the payment is processing. If your bank turns it down, we'll email you a link to choose another way to pay; nothing is charged twice.</p>
        </section>
    </main>
</div>
