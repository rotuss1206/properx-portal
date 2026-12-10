@extends('certificates.layout')

{{-- Shown to a disabled account after it is signed out (App\Http\Middleware\RejectDisabledAccounts). --}}
@section('title', 'Account disabled')

@section('content')
    <h1>Account disabled</h1>
    <div class="status expired"><span class="dot"></span>{{ $message }}</div>
    <p>Phone {{ config('portal.help.phone') }} or email <a href="mailto:{{ config('portal.help.email') }}">{{ config('portal.help.email') }}</a>.</p>
    <p><a href="{{ $signIn }}">Back to sign in</a></p>
@endsection
