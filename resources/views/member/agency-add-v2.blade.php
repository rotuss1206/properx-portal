{{-- Add people in the new look (AGENCY_WIZARD_V2): App\Livewire\Member\AddPeople with livewire/member/add-people-v2. --}}
<x-member.layout :page="$page" :title="$title" :parent="['label' => 'My agency', 'url' => route('member.agency')]" :styles="['join-v2.css', 'agency-v2.css']">
    <div class="jv2 pav2">
        <livewire:member.add-people />
    </div>

    <script src="{{ \App\Support\PortalAsset::url('join-csv.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    {{-- Focus requested by the list (ManagesPeopleList::focus), once Livewire has updated the page. --}}
    <script src="{{ \App\Support\PortalAsset::url('join-focus.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    <script src="{{ \App\Support\PortalAsset::url('join-masks.js') }}" defer nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
</x-member.layout>
