<?php

namespace App\Nova\Actions;

use App\Auth\TwoFactorReset;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;

/**
 * For someone locked out of their account: removes every two-factor method and the recovery
 * codes, so they set one up again at their next sign-in (App\Auth\TwoFactorReset). Executive
 * Directors only (UserPolicy::resetTwoFactor).
 */
class ResetTwoFactor extends Action
{
    public $name = 'Reset two-factor';

    public $confirmText = 'Remove this person\'s two-factor methods (passkeys, authenticator app, emailed codes) and recovery codes? They are signed out everywhere, emailed about it, and set up two-factor again the next time they sign in with their password. Make sure the request really came from them.';

    public $confirmButtonText = 'Reset two-factor';

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $user = $models->first();

        if ($user === null || ! Gate::forUser(request()->user())->allows('resetTwoFactor', $user)) {
            return Action::danger('You cannot reset two-factor authentication for this account.');
        }

        return app(TwoFactorReset::class)->reset($user)
            ? Action::message('Two-factor authentication is reset. They set it up again at their next sign-in.')
            : Action::danger('This account has no two-factor method to reset.');
    }

    public function uriKey(): string
    {
        return 'reset-two-factor';
    }
}
