{{--
    The navy price card (Figma 5:309, partner 22:335): the people, the tier, the rate and the year's total from
    Wizard::quote (the server's figures), the founding note while the founding rates last (decision D1), the
    health plan notice after it closes (D2). $continue: with "Continue to review and pay" (screen 5), which
    submits the people form; $blocked: why it is off.
--}}
@php
    $quote = $this->quote;
    $continue ??= false;
    $blocked ??= null;
@endphp
<aside class="jv2-price" aria-labelledby="price-title" aria-live="polite">
    <h2 class="jv2-eyebrow" id="price-title">Your agency membership</h2>
    @if ($quote === null)
        <p class="jv2-price-figure">{{ $this->people->headcount() }} {{ $this->people->headcount() === 1 ? 'person' : 'people' }}</p>
    @else
        @php
            $tier = $quote->tier;
            $size = $tier->maxHeadcount() === null ? $tier->minHeadcount().'+ people' : $tier->minHeadcount().'–'.$tier->maxHeadcount().' people';
            $standard = $tier->rate(\App\Enums\RateType::Standard);
            $standard = $quote->partnerCodeValid ? min($standard, \App\Services\Agencies\AgencyPricingService::partnerRate($tier)) : $standard;
        @endphp
        <p class="jv2-price-figure">{{ $quote->headcount }} {{ $quote->headcount === 1 ? 'person' : 'people' }}</p>
        <p class="jv2-price-tier">{{ $tier->label() }} · {{ $size }}</p>
        <dl>
            @if ($quote->seats !== $quote->headcount)
                <dt>Billed members</dt><dd>{{ $quote->seats }}</dd>
            @endif
            <dt>Rate</dt><dd>{{ \App\Support\Money::format($quote->rate) }} each</dd>
            <dt class="is-total">Annual total</dt><dd class="is-total">{{ \App\Support\Money::format($quote->subtotal) }} a year</dd>
        </dl>
        @if ($quote->minimumApplied())
            <p class="jv2-price-note" data-minimum-line>{{ $quote->minimumLine() }}</p>
        @endif
        @if ($quote->rateType === \App\Enums\RateType::Founding)
            <p class="jv2-price-note"><strong>Founding rate</strong> locked for as long as you stay a member. {{ \App\Support\Money::format($standard) }} each from {{ \App\Support\FoundingCutoff::at()->format('M j, Y') }}.</p>
        @endif
        @if ($quote->partnerCodeValid)
            <p class="jv2-price-small">
                {{ $quote->partnerRateApplied ? 'Partner rate applied (code '.$this->membership->partner_code.').' : "Your agency's rate is lower than the partner rate, so we applied it." }}
            </p>
        @endif
    @endif
    @if (\App\Support\HealthEnrollment::closed())
        <p class="jv2-price-small jv2-price-health">{{ \App\Support\HealthEnrollment::CLOSED_NOTICE }}</p>
    @endif
    <p class="jv2-price-small">
        {{ $this->counted() ? 'Billed annually to the agency, before any credit card surcharge. Dues are separate from health plan premiums.' : 'Estimate based on the tier you picked. It updates when you add your people.' }}
    </p>
    @if ($continue)
        <button type="submit" form="people-form" class="jv2-btn jv2-btn-pay jv2-btn-lg jv2-btn-block" wire:loading.attr="disabled"
            @if ($blocked) disabled aria-describedby="price-blocked" @endif>Continue to review and pay</button>
        @if ($blocked)
            <p class="jv2-price-reason" id="price-blocked">{{ $blocked }}</p>
        @endif
    @endif
</aside>
