<?php

namespace App\Nova;

use App\Nova\Actions\SendPartnerToSite;
use App\Partner\PartnerLinks;
use App\Partner\PartnerPagePublisher;
use App\Partner\PartnerResults;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\URL;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Nova;

/**
 * MGA/FMO partner codes. With a valid code an agency pays the lower of $149 and its tier rate.
 * Also the partner: its contact details, its logins for the partner area (/partner) and its
 * results (opted in, joined), with a link to the dashboard as the partner sees it. "Send to
 * properx.org" creates its page there for review (ProPerX Partner Pages plugin).
 *
 * @extends \App\Nova\Resource<\App\Models\PartnerCode>
 */
class PartnerCode extends Resource
{
    public static $model = \App\Models\PartnerCode::class;

    public static $title = 'code';

    public static $search = ['code', 'partner_name'];

    public static $group = 'Agencies';

    public static function label()
    {
        return 'Partner Codes';
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->withCount('agencies');
    }

    /**
     * Same staff-only rule as the Agency resource.
     */
    public function authorizedTo(Request $request, string $ability): bool
    {
        return (bool) Nova::user($request)?->checkPermissionTo('agencies.view') && parent::authorizedTo($request, $ability);
    }

    private ?PartnerResults $partnerResults = null;

    /**
     * The partner's results, worked out once per record (detail page only).
     */
    private function results(): PartnerResults
    {
        return $this->partnerResults ??= PartnerResults::for($this->resource);
    }

    /**
     * "3 this month · 12 to date".
     *
     * @param  'opted_in'|'joined'  $kind
     */
    private function resultLine(string $kind): string
    {
        $counts = $this->results()->counts[$kind];

        return number_format($counts['month']).' this month · '.number_format($counts['total']).' to date';
    }

    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Code')
                ->rules('required', 'max:50', 'alpha_dash')
                ->creationRules('unique:partner_codes,code')
                ->updateRules('unique:partner_codes,code,{{resourceId}}')
                ->help('Stored in upper case; partner QR links prefill it.')
                ->sortable(),

            Text::make('Partner Name')
                ->rules('required', 'max:255')
                ->sortable(),

            Boolean::make('Active')
                ->default(true)
                ->help('Off pauses the partner: the code stops giving the partner rate. Its logins still see their results.')
                ->filterable(),

            DateTime::make('Expires At')
                ->nullable()
                ->rules('nullable', 'date')
                ->sortable()
                ->filterable(),

            Badge::make('Valid Now', fn () => $this->resource->isValid() ? 'yes' : 'no')
                ->map(['yes' => 'success', 'no' => 'danger'])
                ->labels(['yes' => 'Valid', 'no' => 'Not valid'])
                ->exceptOnForms(),

            Number::make('Agencies', 'agencies_count')->onlyOnIndex()->sortable(),

            // Results as the partner sees them (App\Partner\PartnerResults).
            // Shown once SmartMode CRM reports opt-ins (portal.partner_area.opt_ins).
            Text::make('Opted In', fn () => $this->resultLine('opted_in'))
                ->onlyOnDetail()
                ->canSee(fn () => (bool) config('portal.partner_area.opt_ins')),

            Text::make('Joined As Members', fn () => $this->resultLine('joined'))->onlyOnDetail(),

            Text::make('Results', fn () => '<a class="link-default" href="'.e(route('partner-results.show', $this->resource)).'">Open this partner’s dashboard and monthly reports</a>')
                ->asHtml()
                ->onlyOnDetail(),

            Text::make('Partner Page', fn () => PartnerLinks::pageUrl($this->resource))
                ->copyable()
                ->onlyOnDetail(),

            // Set by "Send to properx.org" (App\Partner\PartnerPagePublisher); run it again to read the status anew.
            Text::make('On properx.org', fn () => PartnerPagePublisher::statusLabel($this->resource->site_status)
                .($this->resource->site_synced_at ? ' · checked '.$this->resource->site_synced_at->timezone(config('portal.schedule_timezone'))->format('M j, Y g:i A') : ''))
                ->onlyOnDetail(),

            Text::make('Contact Name')
                ->nullable()
                ->rules('nullable', 'max:255')
                ->hideFromIndex(),

            Text::make('Contact Email')
                ->nullable()
                ->rules('nullable', 'email', 'max:254')
                ->hideFromIndex(),

            Text::make('Contact Phone')
                ->nullable()
                ->rules('nullable', 'max:32')
                ->hideFromIndex(),

            URL::make('Website')
                ->nullable()
                ->rules('nullable', 'url:http,https', 'max:255')
                ->hideFromIndex(),

            Text::make('Logo', fn () => $this->resource->logo_path
                ? '<a class="link-default" href="'.e(route('partner-logo', $this->resource)).'" target="_blank" rel="noopener">Open the logo the partner uploaded</a>'
                : 'None uploaded')
                ->asHtml()
                ->onlyOnDetail(),

            HasMany::make('Partner Logins', 'users', PartnerUser::class),

            HasMany::make('Agencies', 'agencies', Agency::class),
        ];
    }

    public function actions(NovaRequest $request): array
    {
        $canManage = fn (Request $request) => (bool) Nova::user($request)?->checkPermissionTo('partner-codes.manage');

        return [
            SendPartnerToSite::make()->sole()->canSee($canManage)->canRun($canManage),
        ];
    }
}
