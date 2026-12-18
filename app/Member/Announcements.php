<?php

namespace App\Member;

use App\Models\Announcement;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * "News from ProPerX" on the member dashboard: the announcements published now, newest first. The
 * same for every member. The link is shown only while it is an https address (Nova checks it too).
 */
final class Announcements
{
    /** How many the dashboard shows; older ones give way to newer ones. */
    public const SHOWN = 5;

    /** An announcement counts as new for this many days after it is published. */
    public const NEW_DAYS = 14;

    /**
     * @return Collection<int, array{id: int, title: string, body: string, at: CarbonInterface, new: bool, url: ?string, label: string}>
     */
    public static function current(int $limit = self::SHOWN): Collection
    {
        return Announcement::query()->current()->latest('published_at')->latest('id')->limit($limit)->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->getKey(),
                'title' => $announcement->title,
                'body' => $announcement->body,
                'at' => $announcement->published_at,
                'new' => $announcement->published_at->greaterThan(now()->subDays(self::NEW_DAYS)),
                'url' => str_starts_with((string) $announcement->link_url, 'https://') ? $announcement->link_url : null,
                'label' => filled($announcement->link_label) ? $announcement->link_label : 'Learn more',
            ])
            ->toBase();
    }
}
