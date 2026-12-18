<?php

namespace App\Nova;

use App\Models\Announcement as AnnouncementModel;
use Illuminate\Database\Eloquent\Model;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * News for members (a new benefit, a deadline): shown on every member's dashboard from "Publish at"
 * until "Expires at". Membership Coordinator and Executive Director (announcements.manage).
 *
 * @extends \App\Nova\Resource<AnnouncementModel>
 */
class Announcement extends Resource
{
    public static $model = AnnouncementModel::class;

    public static $title = 'title';

    public static $search = ['title', 'body'];

    public static $group = 'News';

    public static function label()
    {
        return 'Announcements';
    }

    public static function singularLabel()
    {
        return 'Announcement';
    }

    public static function beforeCreate(NovaRequest $request, Model $model)
    {
        $model->created_by_user_id = $request->user()?->getKey();
    }

    public function fields(NovaRequest $request): array
    {
        return [
            ID::make()->sortable(),

            Text::make('Title')
                ->rules('required', 'max:150')
                ->sortable(),

            Badge::make('Status', fn () => $this->resource->status())
                ->map([
                    AnnouncementModel::DRAFT => 'info',
                    AnnouncementModel::SCHEDULED => 'warning',
                    AnnouncementModel::PUBLISHED => 'success',
                    AnnouncementModel::EXPIRED => 'danger',
                ])
                ->exceptOnForms(),

            Textarea::make('Body')
                ->rules('required', 'max:5000')
                ->help('Plain text; line breaks are kept. Every member sees it: nothing about one person.')
                ->alwaysShow(),

            Text::make('Link', 'link_url')
                ->rules('nullable', 'url:https', 'max:500')
                ->help('Optional. A full https:// address, opened in a new tab.')
                ->hideFromIndex(),

            Text::make('Link text', 'link_label')
                ->rules('nullable', 'max:60')
                ->help('Optional. What the link says; "Learn more" when empty.')
                ->hideFromIndex(),

            DateTime::make('Publish at', 'published_at')
                ->rules('nullable', 'date')
                ->help('Empty: a draft, shown to nobody. A time in the future: members see it from then on.')
                ->sortable(),

            DateTime::make('Expires at', 'expires_at')
                ->rules('nullable', 'date', 'after:published_at')
                ->help('Optional. Members stop seeing it from this time on.')
                ->sortable(),

            DateTime::make('Created at')
                ->onlyOnDetail(),
        ];
    }
}
