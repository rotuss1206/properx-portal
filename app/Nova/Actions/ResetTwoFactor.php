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
 * Directors only (UserPolicy::resetTwoFactor). Runs on one account or on several ticked on a list;
 * accounts with nothing to reset, and one's own, are skipped.
 */
class ResetTwoFactor extends Action
{
    public $name = 'Reset two-factor';

    public $confirmText = 'Remove this person\'s two-factor methods (passkeys, authenticator app, emailed codes) and recovery codes? They are signed out everywhere, emailed about it, and set up two-factor again the next time they sign in with their password. Make sure the request really came from them.';

    public $confirmButtonText = 'Reset two-factor';

    /** Shown in place of $confirmText when several accounts are ticked on a list. */
    public const CONFIRM_SEVERAL = 'Remove the selected people\'s two-factor methods (passkeys, authenticator app, emailed codes) and recovery codes? This cannot be undone. They are signed out everywhere, emailed about it, and set up two-factor again the next time they sign in; until then their password alone opens the account. People who never set up two-factor are skipped: send them a set-up link instead.';

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $actor = request()->user();
        $reset = $models
            ->filter(fn (User $user) => Gate::forUser($actor)->allows('resetTwoFactor', $user))
            ->filter(fn (User $user) => app(TwoFactorReset::class)->reset($user))
            ->count();

        if ($reset === 0) {
            return Action::danger($models->count() > 1
                ? 'None of the selected accounts has a two-factor method you can reset.'
                : 'You cannot reset two-factor authentication for this account, or it has no method to reset.');
        }

        if ($models->count() === 1) {
            return Action::message('Two-factor authentication is reset. They set it up again at their next sign-in.');
        }

        $skipped = $models->count() - $reset;

        return Action::message(
            "Two-factor authentication is reset for {$reset} ".($reset === 1 ? 'account' : 'accounts').'.'
            .($skipped > 0 ? " {$skipped} skipped (nothing to reset, or your own account)." : '')
        );
    }

    public function uriKey(): string
    {
        return 'reset-two-factor';
    }
}
