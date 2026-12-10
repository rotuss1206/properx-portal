<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the partner area (/partner): a 404 while PARTNER_AREA_ENABLED is off, staff are sent to
 * Nova (they see a partner's results from its partner code there), and only a Partner login that
 * belongs to a partner gets in. Runs before "auth", so the area does not even reveal a sign-in
 * redirect while it is off; signed-in checks wait for a user.
 */
class EnsurePartnerArea
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('portal.partner_area.enabled'), Response::HTTP_NOT_FOUND);

        $user = $request->user();

        if ($user?->isStaff()) {
            return redirect(Nova::url('/'));
        }

        abort_if($user !== null && (! $user->isPartner() || $user->partnerCode === null), Response::HTTP_FORBIDDEN);

        return $next($request);
    }
}
