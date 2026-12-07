{{-- After the 2027 group health plan closes (decision D2, App\Support\HealthEnrollment): screens 1-2 and the price card. --}}
@if (\App\Support\HealthEnrollment::closed())
    <x-join-v2.notice type="warning" class="{{ $class ?? 'jv2-health-notice' }}" role="note">{{ \App\Support\HealthEnrollment::CLOSED_NOTICE }}</x-join-v2.notice>
@endif
