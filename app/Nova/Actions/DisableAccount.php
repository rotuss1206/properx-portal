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
 * Ends a person's access at once and keeps their account, records and audit history
 * (App\Auth\AccountAccess). Allowed by UserPolicy::disable; "Enable account" undoes it.
 */
class DisableAccount extends Action
{
    public $name = 'Disable account';

    public $confirmText = 'Stop this person from signing in? They are signed out everywhere at once. Their records and history are kept, and you can enable the account again.';

    public $confirmButtonText = 'Disable account';

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $user = $models->first();

        if ($user === null || ! Gate::forUser(request()->user())->allows('disable', $user)) {
            return Action::danger('You cannot disable this account.');
        }

        return AccountAccess::disable($user)
            ? Action::message('The account is disabled and signed out everywhere.')
            : Action::danger('This account is already disabled.');
    }

    public function uriKey(): string
    {
        return 'disable-account';
    }
}
