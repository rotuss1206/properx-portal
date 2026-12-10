<?php

namespace App\Nova;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\PartnerAccountCreated;
use App\Nova\Concerns\AuthorizesUserResource;
use App\Nova\Concerns\ManagesAccountAccess;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Logins of MGA/FMO partners (the partner area, /partner): one per person, several per partner
 * (the owner plus a marketing contact). Staff who manage partner codes create them; the person
 * sets their own password from the emailed link and then sets up two-factor authentication.
 * A partner login is an account of its own: never a member or staff account.
 *
 * @extends \App\Nova\Resource<User>
 */
class PartnerUser extends Resource
{
    use AuthorizesUserResource, ManagesAccountAccess;

    public static $model = User::class;

    public static $title = 'name';

    public static $search = ['name', 'email'];

    public static $group = 'Agencies';

    public static $with = ['partnerCode'];

    protected static string $viewAnyAbility = 'viewAnyPartners';

    protected static string $createAbility = 'createPartners';

    public static function label()
    {
        return 'Partner Logins';
    }

    public static function singularLabel()
    {
        return 'Partner Login';
    }

    public static function uriKey()
    {
        return 'partner-logins';
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->role(Role::Partner->value);
    }

    public static function detailQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->role(Role::Partner->value);
    }

    public static function relatableQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->role(Role::Partner->value);
    }

    /**
     * Nobody types a password for a partner: the account starts with a random, unknown one
     * until they set theirs from the emailed link.
     */
    public static function fill(NovaRequest $request, $model): array
    {
        if (! $model->exists) {
            $model->password = Str::password(64);
        }

        return parent::fill($request, $model);
    }

    public static function afterCreate(NovaRequest $request, Model $model)
    {
        $model->assignRole(Role::Partner->value);

        AuditLog::record('partner_login_created', $model, details: array_filter(['partner_code' => $model->partnerCode?->code]));

        // Sent after commit.
        $model->notify(new PartnerAccountCreated);
    }

    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Email')
                ->sortable()
                ->rules('required', 'email', 'max:254')
                ->creationRules('unique:users,email')
                ->updateRules('unique:users,email,{{resourceId}}')
                ->help('Their sign-in. An address that already has a member or staff account cannot be used.'),

            BelongsTo::make('Partner', 'partnerCode', PartnerCode::class)
                ->sortable()
                ->filterable(),

            Boolean::make('2FA enabled', fn () => $this->resource->hasConfirmedTwoFactor())
                ->exceptOnForms(),

            DateTime::make('Last login', 'last_login_at')
                ->exceptOnForms()
                ->sortable(),

            $this->signInField(),
        ];
    }

    public function actions(NovaRequest $request): array
    {
        return $this->accountAccessActions();
    }
}
