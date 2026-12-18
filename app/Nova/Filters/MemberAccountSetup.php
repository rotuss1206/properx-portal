<?php

namespace App\Nova\Filters;

use App\Enums\LicenseVerification;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Member accounts that are not set up: never signed in, or without a two-factor method. The
 * members to select for "Resend activation email"; the second choice keeps to verified licenses.
 */
class MemberAccountSetup extends Filter
{
    public $name = 'Account set-up';

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        $query->whereNull('disabled_at')->where(fn (Builder $query) => $query
            ->whereNull('last_login_at')
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('two_factor_confirmed_at')
                ->whereNull('two_factor_email_confirmed_at')
                ->whereDoesntHave('passkeys')));

        return $value === 'verified'
            ? $query->whereHas('memberProfile', fn (Builder $profile) => $profile->where('license_verification', LicenseVerification::Verified))
            : $query;
    }

    /**
     * @return array<string, string>
     */
    public function options(NovaRequest $request): array
    {
        return ['Not set up' => 'all', 'Not set up, license verified' => 'verified'];
    }

    public function key(): string
    {
        return 'member-account-setup';
    }
}
