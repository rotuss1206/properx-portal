<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nova is closed to partner logins: a Nova page (where a new password or an old link may land
 * them) leads to the partner area, and anything else, Nova's API included, is a 403. Signing out
 * stays Nova's (the partner area's header posts to nova.logout). Part of nova.api_middleware,
 * before Nova's own gate, which would answer a bare 403.
 */
class SendPartnersToPartnerArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $novaPath = trim(Nova::path(), '/');

        if ($user === null || ! $user->isPartner() || $user->isStaff() || $request->is("{$novaPath}/logout")) {
            return $next($request);
        }

        if (! config('portal.partner_area.enabled') || ! $request->isMethod('GET') || ! $request->is($novaPath, "{$novaPath}/*")) {
            abort(Response::HTTP_FORBIDDEN, 'Partners use the partner area.');
        }

        $target = route('partner.dashboard');

        // An Inertia visit inside Nova must leave the Nova app for a full page load.
        return $request->header('X-Inertia') ? Inertia::location($target) : redirect($target);
    }
}
