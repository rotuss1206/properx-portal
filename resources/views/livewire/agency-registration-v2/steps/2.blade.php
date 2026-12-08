{{--
    Screen 2 · Choose your tier (Figma 10:401). The cards come from Wizard::tierCards (with a partner code,
    one card for 2 to 49 people, the client's rule). Founding or standard by date (decision D1): during the
    founding rates each card says what the same tier costs from the cutoff; after it, the standard rate only.
--}}
@php
    $founding = \App\Enums\RateType::Founding;
    $standardFrom = \App\Support\FoundingCutoff::shortDate();
@endphp
<form class="jv2-open" wire:submit="next" novalidate>
    @include('livewire.agency-registration-v2.steps.errors')

    <div class="jv2-heading">
        <h1>Choose your tier</h1>
        <p class="jv2-lead">Rates are per person, per year, billed annually to the agency. Minimum {{ config('agency.minimum_headcount') }} people, including you.</p>
    </div>

    @include('livewire.agency-registration-v2.steps.health-notice')

    <fieldset class="jv2-fieldset" aria-describedby="tier-note{{ $errors->has('tier.tier') ? ' tier-tier-error' : '' }}">
        <legend class="sr-only">Tier</legend>
        <div @class(['jv2-tiers', 'is-two' => count($this->tierCards) === 2])>
            @foreach ($this->tierCards as $card)
                {{-- A partner card for 2 to 49 people stands for Agency and Agency Plus: it stays chosen for either. --}}
                {{-- "Save X%": against the same tier's standard rate, only while this card's rate is lower. --}}
                @php
                    $chosen = in_array($this->tier->tier, $card['tiers'], true);
                    $standard = $card['tier']->rate(\App\Enums\RateType::Standard);
                    $save = $card['rate'] < $standard ? (int) round(($standard - $card['rate']) * 100 / $standard) : 0;
                @endphp
                <label class="jv2-tier" wire:key="tier-card-{{ $card['tier']->value }}">
                    <input class="sr-only" type="radio" name="tier" wire:model.live="tier.tier" value="{{ $chosen ? $this->tier->tier : $card['tier']->value }}">
                    <span class="jv2-tier-name">{{ $card['label'] }}</span>
                    <span class="jv2-tier-size">{{ $card['size'] }}</span>
                    <span class="jv2-tier-rate"><span class="jv2-tier-amount">{{ \App\Support\Money::format($card['rate']) }}</span> per person / year</span>
                    <span class="jv2-tier-line">
                        @if ($card['partner'])
                            Partner rate{{ $save > 0 ? ' · Save '.$save.'%' : '' }}
                        @elseif ($card['rateType'] === $founding)
                            {{ \App\Support\Money::format($standard) }} from {{ $standardFrom }}{{ $save > 0 ? ' · Save '.$save.'%' : '' }}
                        @endif
                    </span>
                    <span class="jv2-tier-button" aria-hidden="true">{{ $chosen ? '✓ Selected' : 'Select' }}</span>
                </label>
            @endforeach
        </div>
        <x-join-v2.error name="tier.tier" />
    </fieldset>

    <x-join-v2.notice id="tier-note" class="jv2-strip">Not sure? Pick the closest one. We'll adjust it to the number of people you add.</x-join-v2.notice>

    @include('livewire.agency-registration-v2.steps.actions')
</form>
