<?php

namespace App\Nova\Concerns;

use App\Models\User;
use App\Nova\Actions\DisableAccount;
use App\Nova\Actions\EnableAccount;
use App\Nova\Actions\ResetTwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Nova;

/**
 * "Disable account" / "Enable account" / "Reset two-factor" and the "Sign-in" line on the Nova
 * resources of user accounts (Staff, Member, Partner login). Who may: UserPolicy::disable and
 * UserPolicy::resetTwoFactor.
 */
trait ManagesAccountAccess
{
    protected function signInField(): Text
    {
        return Text::make('Sign-in', fn () => $this->resource->isDisabled()
            ? 'Disabled on '.$this->resource->disabled_at->timezone(config('portal.schedule_timezone'))->format('M j, Y')
            : 'Allowed')
            ->exceptOnForms();
    }

    /**
     * @return list<Action>
     */
    protected function accountAccessActions(): array
    {
        $allowed = fn (bool $whenDisabled) => function (Request $request, ?User $target = null) use ($whenDisabled) {
            $target ??= $this->resource instanceof User && $this->resource->exists ? $this->resource : null;
            $actor = Nova::user($request);

            if ($actor === null) {
                return false;
            }

            // On an index there is no single account yet: shown to those who may manage any.
            return $target === null
                ? $actor->checkPermissionTo('staff.manage') || $actor->checkPermissionTo('members.update') || $actor->checkPermissionTo('partner-codes.manage')
                : $target->isDisabled() === $whenDisabled && Gate::forUser($actor)->allows('disable', $target);
        };

        // Executive Directors only, for anyone but themselves (UserPolicy::resetTwoFactor).
        $mayReset = function (Request $request, ?User $target = null) {
            $target ??= $this->resource instanceof User && $this->resource->exists ? $this->resource : null;
            $actor = Nova::user($request);

            return $actor !== null && ($target === null
                ? $actor->isExecutiveDirector()
                : Gate::forUser($actor)->allows('resetTwoFactor', $target));
        };

        return [
            DisableAccount::make()->sole()->canSee($allowed(false))->canRun($allowed(false)),
            EnableAccount::make()->sole()->canSee($allowed(true))->canRun($allowed(true)),
            ResetTwoFactor::make()->sole()->canSee($mayReset)->canRun($mayReset),
        ];
    }
}
