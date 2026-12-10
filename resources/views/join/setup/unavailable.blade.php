{{-- A set-up link that cannot be used (Join\SetupLinkController): what happened and what to do. --}}
<div class="card narrow">
    @if ($state === 'used')
        <h2>This link has already been used</h2>
        <p class="lead">A password was set with this link. Sign in with your email address and that password.</p>
    @elseif ($state === 'revoked')
        <h2>This link has been replaced</h2>
        <p class="lead">A newer set-up link was sent to your email address; please use the link in the latest email.</p>
    @elseif ($state === 'expired')
        <h2>This link has expired</h2>
        <p class="lead">Set-up links work for {{ config('portal.member_setup.link_days') }} days. Use "Forgot your password?" on the sign-in page, or ask ProPerX Alliance for a new link.</p>
    @else
        <h2>This link can't be used</h2>
        <p class="lead">The set-up link is not valid. Please check that you opened the whole link from the email, or use "Forgot your password?" on the sign-in page.</p>
    @endif

    <div class="actions">
        <a class="btn btn-primary" href="{{ $loginUrl }}">Sign in</a>
    </div>
</div>
