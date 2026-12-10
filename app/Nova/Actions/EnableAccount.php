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

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $user = $models->first();

        if ($user === null || ! Gate::forUser(request()->user())->allows('disable', $user)) {
            return Action::danger('You cannot enable this account.');
        }

        return AccountAccess::enable($user)
            ? Action::message('The account can sign in again.')
            : Action::danger('This account is not disabled.');
    }

    public function uriKey(): string
    {
        return 'enable-account';
    }
}
