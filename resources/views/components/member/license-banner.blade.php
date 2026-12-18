{{-- "License copy needed" above every member-area page (App\Support\LicenseCopyNotice); the upload page has the form itself. --}}
@php($licenseNotice = \App\Support\LicenseCopyNotice::for(auth()->user()))
@if ($licenseNotice)
    <div class="ppx-notice ppx-notice--warning ppx-membership-banner" role="status">
        <span><strong>License copy needed</strong>{{ $licenseNotice['message'] }}</span>
        @if ($licenseNotice['uploadUrl'] && ! request()->routeIs('member.license-documents.upload'))
            <a class="ppx-btn ppx-btn--primary ppx-btn--small" href="{{ $licenseNotice['uploadUrl'] }}">Upload license</a>
        @endif
    </div>
@endif
