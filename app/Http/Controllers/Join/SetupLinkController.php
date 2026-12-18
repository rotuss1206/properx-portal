<?php

namespace App\Http\Controllers\Join;

use App\Http\Controllers\Controller;
use App\Models\MemberSetupLink;
use App\Services\Members\MemberSetupLinks;
use App\Support\PortalLook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Password;
use Laravel\Nova\Nova;

/**
 * The page of a set-up link (staff's "Send set-up link" to an individual member): the member
 * chooses a password and is signed in; RequireTwoFactor then runs the two-factor setup. An
 * expired, used or replaced link gets a page that says so.
 */
class SetupLinkController extends Controller
{
    public function __construct(private readonly MemberSetupLinks $links) {}

    public function show(string $token): Response
    {
        $link = MemberSetupLink::findByToken($token);

        if ($link === null || $link->user === null || ! $link->isOpen()) {
            return $this->unavailable($link?->state() ?? 'unknown');
        }

        return $this->page('Set up your account', 'join.setup.password', [
            'token' => $token,
            'email' => $link->user->email,
            'expiresAt' => $link->expires_at,
        ]);
    }

    public function setPassword(Request $request, string $token): RedirectResponse|Response
    {
        $link = MemberSetupLink::findByToken($token);

        if ($link === null || $link->user === null || ! $link->isOpen()) {
            return $this->unavailable($link?->state() ?? 'unknown');
        }

        $request->validate(
            ['password' => ['required', 'string', 'confirmed', Password::default()]],
            ['password.required' => 'Choose a password.', 'password.confirmed' => "The two passwords don't match."],
        );

        $user = $this->links->setPassword($link, (string) $request->input('password'));

        // Whoever was signed in on this browser before, the member is now.
        if (Auth::check()) {
            Auth::logout();
        }

        $request->session()->invalidate();
        Auth::login($user); // RecordLogin: the two-factor setup that follows does not ask for the password again.
        $request->session()->regenerate();

        return redirect(config('portal.member_area.enabled') && $user->isMember() && ! $user->isStaff()
            ? route('member.dashboard')
            : Nova::url('/'));
    }

    /**
     * @param  'unknown'|'used'|'revoked'|'expired'|'open'  $state
     */
    private function unavailable(string $state): Response
    {
        return $this->page('Set-up link', 'join.setup.unavailable', [
            'state' => $state,
            'loginUrl' => Nova::url('/login'),
        ], Response::HTTP_GONE);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function page(string $title, string $view, array $data, int $status = Response::HTTP_OK): Response
    {
        return response()->view(PortalLook::joinLayout(), [
            'title' => $title,
            'heading' => 'Your ProPerX Alliance membership',
            'slot' => new HtmlString(view($view, $data)->render()),
        ], $status)->header('Cache-Control', 'no-store, private');
    }
}
