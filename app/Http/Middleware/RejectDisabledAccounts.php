<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Nova\Nova;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled account (App\Auth\AccountAccess) is signed out on its next request, whatever page it
 * asks for and however it signed in: Nova, the member area and the partner area all run the "web"
 * group. Signing in with the right password ends here too, and is audited.
 */
class RejectDisabledAccounts
{
    public const MESSAGE = 'This account has been disabled. Contact ProPerX if you think this is a mistake.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isDisabled()) {
            return $next($request);
        }

        AuditLog::record('disabled_account_refused', $user, $user);

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson() || ! $request->hasSession()) {
            abort(Response::HTTP_FORBIDDEN, self::MESSAGE);
        }

        // A page of its own: Nova's sign-in form and its error page would not show the reason.
        return response()->view('errors.account-disabled', ['message' => self::MESSAGE, 'signIn' => Nova::url('/login')], Response::HTTP_FORBIDDEN);
    }
}
