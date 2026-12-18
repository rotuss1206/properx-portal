{{--
    Activate your agency (App\Livewire\Member\ActivateAgency): the people joining (partials/people-list),
    then the first year's dues, the four consents and Stripe's Payment Element. The payment hooks
    (data-join-payment, data-join-pay-review, data-join-pay-confirm) are the enrollment's, driven by
    public/portal/join-payment.js.
--}}
@php
    use App\Support\Money;

    $surchargePercent = rtrim(rtrim(number_format(config('agency.credit_card_surcharge_basis_points') / 100, 2), '0'), '.');
@endphp
<div class="ppx-add">
    <p class="ppx-visually-hidden" role="status">{{ $peopleStatus }}</p>

    @if ($message)
        <p class="ppx-notice ppx-notice--danger" id="activate-message" role="alert" tabindex="-1">{{ $message }}</p>
    @endif

    @if ($isProcessing)
        <x-ppx.card title="Your bank payment is on its way" heading="h2">
            <div class="ppx-add__review">
                <p>Your bank payment (ACH) is processing. This usually takes a few business days. We'll email you as soon as your agency is active; your people get their invitations then.</p>
                <p class="ppx-field__hint">Nothing can be changed while the payment is processing.</p>
            </div>
        </x-ppx.card>
    @elseif ($stage === 'list')
        @include('livewire.member.partials.people-list', ['listNote' => count($this->people->rows).' on the list, and you'])

        <div class="ppx-add__next">
            <x-ppx.button variant="primary" wire:click="reviewCost" wire:loading.attr="disabled">Review the cost</x-ppx.button>
            <x-ppx.button variant="secondary" :href="route('member.agency')">Cancel</x-ppx.button>
        </div>
    @else
        <x-ppx.card title="Review and pay" heading="h2">
            <div class="ppx-add__review" id="activate-review" tabindex="-1">
                <p>
                    {{ $quote->headcount }} people join, you included
                    ({{ $kinds['producers'] + 1 }} {{ $kinds['producers'] + 1 === 1 ? 'producer' : 'producers' }}@if ($kinds['employees'] > 0 || \App\Enums\PersonType::employeesEnabled()), {{ $kinds['employees'] }} {{ $kinds['employees'] === 1 ? 'employee' : 'employees' }}@endif).
                </p>
                <dl class="ppx-docs__facts ppx-add__sum">
                    <div class="ppx-docs__fact"><dt>Membership</dt><dd>{{ $quote->summary() }}</dd></div>
                    @if ($quote->minimumApplied())
                        <div class="ppx-docs__fact"><dt>Minimum</dt><dd>{{ $quote->minimumLine() }}</dd></div>
                    @endif
                    <div class="ppx-docs__fact ppx-add__total"><dt>Dues for the year</dt><dd>{{ Money::format($quote->subtotal) }}</dd></div>
                </dl>
                <p class="ppx-field__hint">Billed once a year. Your membership renews automatically; we email you before each renewal.@if ($surchargeApplies) Credit cards add {{ $surchargePercent }}%; debit cards and bank transfers (ACH) do not.@endif</p>

                <fieldset class="ppx-add__consents">
                    <legend class="ppx-form__label">Please confirm</legend>
                    @foreach ($consents as $key => $text)
                        <label class="ppx-check" for="review-{{ $key }}">
                            <input id="review-{{ $key }}" type="checkbox" wire:model.live="review.{{ $key }}" @if ($errors->has("review.{$key}")) aria-invalid="true" @endif>
                            <span>
                                @if ($key === 'terms')
                                    I agree to the <a href="{{ $termsUrl }}" target="_blank" rel="noopener">Terms of Service<span class="ppx-visually-hidden"> (opens in a new tab)</span></a>
                                    and <a href="{{ $privacyUrl }}" target="_blank" rel="noopener">Privacy Policy<span class="ppx-visually-hidden"> (opens in a new tab)</span></a>.
                                @else
                                    {{ $text }}
                                @endif
                            </span>
                        </label>
                        @error('review.'.$key)<p class="ppx-field__error">{{ $message }}</p>@enderror
                    @endforeach
                </fieldset>

                @if (! $paymentConfigured)
                    <p class="ppx-notice ppx-notice--warning">Online payment is not set up yet. Please contact ProPerX to activate your agency.</p>
                @elseif (! $review->allGiven())
                    <p class="ppx-field__hint">Tick all four boxes above to choose how to pay.</p>
                @else
                    <p class="ppx-field__hint">Pay by card or straight from a US bank account (ACH). You'll see the total before you pay.</p>
                    <div class="ppx-add__payment" wire:ignore wire:key="payment-element"
                        data-join-payment data-key="{{ $stripeKey }}" data-amount="{{ $quote->subtotal }}" data-currency="{{ config('agency.currency') }}"
                        data-return-url="{{ route('member.agency.activate') }}" data-business="{{ config('portal.brand.name', 'ProPerX Alliance') }}"></div>
                    <p class="ppx-field__error" data-join-payment-error role="alert" hidden wire:ignore></p>

                    @if ($checkout !== [])
                        <dl class="ppx-docs__facts ppx-add__sum" id="payment-total" tabindex="-1" aria-label="Your payment">
                            <div class="ppx-docs__fact"><dt>Paying with</dt><dd class="ppx-add__method">{{ $checkout['label'] }}</dd></div>
                            <div class="ppx-docs__fact"><dt>Membership dues</dt><dd>{{ Money::format($checkout['subtotal']) }}</dd></div>
                            @if ($checkout['surcharge'] > 0)
                                <div class="ppx-docs__fact"><dt>Credit card surcharge {{ $surchargePercent }}%</dt><dd>{{ Money::format($checkout['surcharge']) }}</dd></div>
                            @else
                                <div class="ppx-docs__fact"><dt>Surcharge</dt><dd>None for this payment method</dd></div>
                            @endif
                            <div class="ppx-docs__fact ppx-add__total"><dt>Total today</dt><dd>{{ Money::format($checkout['total']) }}</dd></div>
                        </dl>
                        <div class="ppx-add__next">
                            <button type="button" class="ppx-btn ppx-btn--primary" data-join-pay-confirm>Pay {{ Money::format($checkout['total']) }} and activate</button>
                            <button type="button" class="ppx-link" wire:click="clearPaymentPreview">Use another payment method</button>
                        </div>
                    @else
                        <div class="ppx-add__next">
                            <button type="button" class="ppx-btn ppx-btn--primary" data-join-pay-review>Review payment</button>
                        </div>
                    @endif
                    <p class="ppx-field__hint" data-join-payment-busy role="status" hidden wire:ignore></p>
                @endif

                @if ($paymentMessage)
                    <p class="ppx-notice ppx-notice--warning" id="payment-message" role="alert" tabindex="-1">{{ $paymentMessage }}</p>
                @endif

                <div class="ppx-add__next">
                    <x-ppx.button variant="secondary" wire:click="backToList">Back to the list</x-ppx.button>
                </div>
            </div>
        </x-ppx.card>
    @endif
</div>
