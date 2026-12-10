<?php

namespace App\Nova\Filters;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\BooleanFilter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Individual members (on no agency) whose account has never been signed in to: the ones staff can
 * send a set-up link (SendSetupLink). Agency people have their invitation status instead.
 */
class MemberNeverSignedIn extends BooleanFilter
{
    public $name = 'Account';

    /**
     * @param  array<string, bool>  $value
     */
    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        return ($value['never'] ?? false)
            ? $query->whereNull('agency_id')->whereHas('user', fn (Builder $user) => $user->whereNull('last_login_at'))
            : $query;
    }

    /**
     * @return array<string, string>
     */
    public function options(NovaRequest $request): array
    {
        return ['Individual, never signed in' => 'never'];
    }

    public function key(): string
    {
        return 'member-never-signed-in';
    }
}
