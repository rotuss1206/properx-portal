{{-- Activate a staff-created agency (App\Livewire\Member\ActivateAgency): people, dues, consents, payment. --}}
<x-member.layout :page="$page" :title="$title" :parent="['label' => 'My agency', 'url' => route('member.agency')]">
    <div class="ppx-agency">
        <p class="ppx-docs__lead">ProPerX has set up your agency. Add the people joining with you, then pay the first year's dues. An agency membership has at least two members, you included. Everyone you add gets an email invitation once the payment goes through.</p>
        <livewire:member.activate-agency />
    </div>

    <script src="{{ \App\Support\PortalAsset::url('join-csv.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    {{-- Focus requested by the list and the payment (ActivateAgency::focus), once Livewire has updated the page. --}}
    <script src="{{ \App\Support\PortalAsset::url('join-focus.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @if (\App\Services\Agencies\AgencyCheckout::isConfigured())
        {{-- Stripe.js from Stripe only (its terms; SecurityHeaders::STRIPE_PAGES allows js.stripe.com on this page). --}}
        <script src="https://js.stripe.com/v3/" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
        <script src="{{ \App\Support\PortalAsset::url('join-payment.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @endif
</x-member.layout>
