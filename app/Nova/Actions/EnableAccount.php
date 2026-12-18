<?php

namespace App\Nova\Actions;

use App\Auth\AccountAccess;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;

/**
 * Lets a disabled account (DisableAccount) sign in again. Allowed by UserPolicy::disable.
 */
class EnableAccount extends Action
{
    public $name = 'Enable account';

    public $confirmText = 'Let this person sign in again?';

    public $confirmButtonText = 'Enable account';

    /** Shown in place of $confirmText when several accounts are ticked on a list. */
    public const CONFIRM_SEVERAL = 'Let the selected people sign in again?';

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $actor = request()->user();
        $allowed = $models->filter(fn (User $user) => Gate::forUser($actor)->allows('disable', $user));

        if ($allowed->isEmpty()) {
            return Action::danger($models->count() > 1 ? 'You cannot enable these accounts.' : 'You cannot enable this account.');
        }

        $enabled = $allowed->filter(fn (User $user) => AccountAccess::enable($user))->count();

        if ($models->count() === 1) {
            return $enabled === 1
                ? Action::message('The account can sign in again.')
                : Action::danger('This account is not disabled.');
        }

        $skipped = $models->count() - $enabled;

        return Action::message(
            ($enabled === 1 ? '1 account' : "{$enabled} accounts").' can sign in again.'
            .($skipped > 0 ? " {$skipped} skipped (not disabled, or not yours to enable)." : '')
        );
    }

    public function uriKey(): string
    {
        return 'enable-account';
    }
}
