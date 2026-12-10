@props(['preheader' => '', 'reason' => null, 'replies' => false, 'contact' => true])
{{-- Plain-text part of the agency emails' frame (html/agency.blade.php). --}}
@php
    $address = trim((string) config('portal.brand.mailing_address'));
@endphp
{!! strip_tags($slot) !!}
@if ($contact)

Questions? Call {{ config('portal.brand.phone') }}{{ $replies ? ' or reply to this email' : '' }}.
@endif
@isset($subcopy)

{!! strip_tags($subcopy) !!}
@endisset

{{ config('portal.brand.name') }}{{ $address !== '' ? ' · '.$address : '' }}
{{ $reason ?? \App\Notifications\AgencyMail::DEFAULT_REASON }}
