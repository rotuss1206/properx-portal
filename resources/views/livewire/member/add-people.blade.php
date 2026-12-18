{{--
    Add people (App\Livewire\Member\AddPeople): the list with the add form and the CSV
    (partials/people-list, shared with Activate your agency), then the cost and "Pay".
--}}
@php
    use App\Support\Money;
@endphp
<div class="ppx-add">
    <p class="ppx-visually-hidden" role="status">{{ $peopleStatus }}</p>

    @if ($message)
        <p class="ppx-notice ppx-notice--danger" id="add-people-message" role="alert" tabindex="-1">{{ $message }}</p>
    @endif

    @if ($stage === 'list')
        @include('livewire.member.partials.people-list', ['listNote' => count($this->people->rows).' on the list · '.$agency->headcount.' in the agency now'])

        <div class="ppx-add__next">
            <x-ppx.button variant="primary" wire:click="reviewCost" wire:loading.attr="disabled">Review the cost</x-ppx.button>
            <x-ppx.button variant="secondary" :href="route('member.agency')">Cancel</x-ppx.button>
        </div>
    @else
        <x-ppx.card title="Review and pay" heading="h2">
            <div class="ppx-add__review" id="add-people-review" tabindex="-1">
                <p>
                    {{ $review['added'] }} {{ $review['added'] === 1 ? 'person' : 'people' }} to add
                    ({{ $review['producers'] }} {{ $review['producers'] === 1 ? 'producer' : 'producers' }}@if ($review['employees'] > 0 || \App\Enums\PersonType::employeesEnabled()), {{ $review['employees'] }} {{ $review['employees'] === 1 ? 'employee' : 'employees' }}@endif):
                    your agency goes from {{ $review['before'] }} to {{ $review['after'] }} people.
                    @if (($review['seats_after'] ?? 0) === ($review['seats_before'] ?? -1))
                        Your agency is already billed for {{ $review['seats_after'] }} members (the minimum), so they add nothing to the price.
                    @elseif (($review['seats_after'] ?? 0) !== $review['after'])
                        Billed members: {{ $review['seats_before'] }} → {{ $review['seats_after'] }}.
                    @endif
                </p>
                @if ($review['tier_changes'])
                    <p class="ppx-notice ppx-notice--success">Your agency moves up to {{ $review['tier_after'] }}: everyone's rate becomes {{ Money::format($review['rate']) }} a year now, prorated below for the rest of the year.</p>
                @endif
                @if ($review['no_charge'])
                    <p class="ppx-notice ppx-notice--success">With everyone at the lower rate the change would come out below zero, so nothing is charged today and nothing is credited. The new rate applies from your next renewal.</p>
                @endif
                <dl class="ppx-docs__facts ppx-add__sum">
                    <div class="ppx-docs__fact"><dt>Rate</dt><dd>{{ Money::format($review['rate']) }} per person a year ({{ $review['tier_after'] }})</dd></div>
                    @foreach ($review['lines'] as $line)
                        <div class="ppx-docs__fact ppx-add__line"><dt>{{ $line['description'] }}</dt><dd>{{ Money::exact($line['amount']) }}</dd></div>
                    @endforeach
                    <div class="ppx-docs__fact"><dt>Prorated until your renewal on {{ $review['period_ends'] }}</dt><dd>{{ Money::exact($review['subtotal']) }}</dd></div>
                    @if ($review['surcharge'] > 0)
                        <div class="ppx-docs__fact"><dt>Credit card surcharge {{ rtrim(rtrim(number_format(config('agency.credit_card_surcharge_basis_points') / 100, 2), '0'), '.') }}%</dt><dd>{{ Money::exact($review['surcharge']) }}</dd></div>
                    @endif
                    <div class="ppx-docs__fact ppx-add__total"><dt>Total today</dt><dd>{{ Money::exact($review['total']) }}</dd></div>
                    <div class="ppx-docs__fact"><dt>Paid with</dt><dd class="ppx-add__method">{{ $review['method'] }}</dd></div>
                </dl>
                <p class="ppx-field__hint">The saved payment method is charged at once. If it does not go through, nothing changes. Everyone added gets an email invitation; you get a receipt.</p>
                <div class="ppx-add__next">
                    <x-ppx.button variant="primary" wire:click="pay" wire:loading.attr="disabled">Pay {{ Money::exact($review['total']) }} and add</x-ppx.button>
                    <x-ppx.button variant="secondary" wire:click="backToList">Back to the list</x-ppx.button>
                </div>
            </div>
        </x-ppx.card>
    @endif
</div>
