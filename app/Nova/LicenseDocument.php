<?php

namespace App\Nova;

use App\Enums\VerificationStatus;
use App\Nova\Actions\RejectLicenseDocument;
use App\Nova\Actions\VerifyLicenseDocument;
use App\Services\DocumentDownloader;
use App\Services\Documents\DocumentVault;
use App\Support\UsStates;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\File;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * @extends \App\Nova\Resource<\App\Models\LicenseDocument>
 */
class LicenseDocument extends Resource
{
    public static $model = \App\Models\LicenseDocument::class;

    public static bool $auditsViews = true;

    public static $title = 'original_filename';

    // File name, type and notes are encrypted at rest: no SQL search or sorting on them.
    public static $search = ['id'];

    public static $group = 'Documents';

    public static function label()
    {
        return static::viewerIsMember(request()) ? 'My License Documents' : 'License Documents';
    }

    public static function group()
    {
        return static::viewerIsMember(request()) ? 'My Account' : static::$group;
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return static::ownRecordsUnless($request, $query, 'license-documents.view');
    }

    /**
     * Members always upload for themselves, whatever the request says.
     */
    public static function beforeCreate(NovaRequest $request, Model $model)
    {
        if (! $request->user()->checkPermissionTo('license-documents.verify')) {
            $model->user_id = $request->user()->getKey();
        }

        $model->uploaded_at = now();
        $model->verification_status = VerificationStatus::Pending;
    }

    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            BelongsTo::make('Member', 'user', Member::class)
                ->searchable()
                ->rules('required')
                ->canSee(fn (Request $request) => static::viewerIsStaff($request))
                ->readonly(fn () => $this->resource->exists),

            File::make('File', 'stored_filename', DocumentVault::diskName())
                ->acceptedTypes(DocumentVault::acceptedExtensions())
                ->creationRules('required')
                ->rules(DocumentVault::uploadRules())
                ->store(function (Request $request, $model, $attribute, $requestAttribute) {
                    $document = app(DocumentVault::class)
                        ->store($request->file($requestAttribute), \App\Models\LicenseDocument::DIRECTORY, encrypt: true);

                    return [
                        'stored_filename' => $document->path,
                        'original_filename' => $document->originalName,
                        'mime_type' => $document->mimeType,
                        'size' => $document->size,
                    ];
                })
                ->download(fn ($request, $model) => app(DocumentDownloader::class)->link($model))
                ->prunable()
                ->hideFromIndex()
                ->hideWhenUpdating(),

            Text::make('File Name', 'original_filename')
                ->exceptOnForms(),

            // Chosen by the member when uploading in the member area.
            Text::make('Document Type', fn () => config('portal.member_area.license_document_types')[$this->resource->document_type] ?? null)
                ->exceptOnForms()
                ->hideFromIndex(),

            // What the member stated when uploading; may differ from the profile.
            Text::make('License Number')->onlyOnDetail(),

            Text::make('License State', fn () => UsStates::ALL[$this->resource->license_state] ?? $this->resource->license_state)->onlyOnDetail(),

            Date::make('License Issued At')->onlyOnDetail(),

            Date::make('License Expires At')->onlyOnDetail(),

            Text::make('Type', 'mime_type')->onlyOnDetail(),

            Text::make('Size', fn () => Number::fileSize($this->resource->size))->exceptOnForms(),

            DateTime::make('Uploaded At')
                ->exceptOnForms()
                ->sortable()
                ->filterable(),

            Badge::make('Status', 'verification_status')
                ->map([
                    VerificationStatus::Pending->value => 'warning',
                    VerificationStatus::Approved->value => 'success',
                    VerificationStatus::Rejected->value => 'danger',
                ])
                ->labels(collect(VerificationStatus::cases())
                    ->mapWithKeys(fn (VerificationStatus $status) => [$status->value => Str::headline($status->value)])
                    ->all())
                ->withIcons()
                ->sortable()
                ->filterable(),

            // Set by the Reject action; what the member reads.
            Textarea::make('Rejection Reason')
                ->exceptOnForms()
                ->alwaysShow(),

            // Internal: staff only.
            Textarea::make('Admin Notes')
                ->hideWhenCreating()
                ->rules('nullable', 'max:2000')
                ->canSee(fn (Request $request) => static::viewerIsStaff($request))
                ->alwaysShow(),
        ];
    }

    public function actions(NovaRequest $request): array
    {
        $canVerify = fn (Request $request) => (bool) $request->user()?->checkPermissionTo('license-documents.verify');

        return [
            VerifyLicenseDocument::make()->showInline()->canSee($canVerify),
            RejectLicenseDocument::make()->showInline()->canSee($canVerify),
        ];
    }
}
