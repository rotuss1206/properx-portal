@props(['preheader' => '', 'reason' => null, 'replies' => false, 'contact' => true])
{{--
    The agency emails' frame (App\Notifications\AgencyMail; Figma 13:221): navy band with the white logo (embedded by
    App\Listeners\EmbedMailLogo), the white card, the contact line, a footer with the postal address when
    portal.brand.mailing_address is set and why this email came. Styles: themes/agency.css, inlined when sent.
--}}
@php
    $address = trim((string) config('portal.brand.mailing_address'));
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="en">
<head>
<title>{{ config('portal.brand.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 640px) {
.agency-page { padding: 0 !important; }
.agency-card { width: 100% !important; border-radius: 0 !important; }
.agency-band { border-radius: 0 !important; padding: 20px !important; }
.agency-body, .agency-footer { padding-left: 20px !important; padding-right: 20px !important; }
.agency-body h1 { font-size: 24px !important; line-height: 31px !important; }
}
@media only screen and (max-width: 500px) {
.button { display: block !important; text-align: center !important; }
}
</style>
</head>
<body>
@if ($preheader !== '')
<div class="preheader" style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #e8f1fa; opacity: 0;">{{ $preheader }}</div>
@endif
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="agency-page" align="center">
<table class="agency-card" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="agency-band">
<a href="{{ config('app.url') }}" style="display: inline-block; text-decoration: none;"><img src="cid:{{ \App\Listeners\EmbedMailLogo::CONTENT_ID_WHITE }}" alt="{{ config('portal.brand.name') }}" width="160" height="34" style="display: block; width: 160px; max-width: 100%; height: auto; border: 0;"></a>
</td>
</tr>
<tr>
<td class="agency-body">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

@if ($contact)
<p class="agency-contact">Questions? Call {{ config('portal.brand.phone') }}{{ $replies ? ' or reply to this email' : '' }}.</p>
@endif

@isset($subcopy)
<div class="agency-subcopy">{!! Illuminate\Mail\Markdown::parse($subcopy) !!}</div>
@endisset
</td>
</tr>
<tr>
<td class="agency-footer">
<p>{{ config('portal.brand.name') }}{{ $address !== '' ? ' · '.$address : '' }}</p>
<p>{{ $reason ?? \App\Notifications\AgencyMail::DEFAULT_REASON }}</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
