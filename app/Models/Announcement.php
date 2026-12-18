<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * News from ProPerX for its members: a new benefit, a deadline, anything else worth telling
 * everyone. Staff write it in Nova (announcements.manage); every member sees it on the dashboard
 * from published_at until expires_at (App\Member\Announcements). Plain text with one optional
 * https link; nothing about a single member belongs in one.
 */
#[Fillable(['title', 'body', 'link_url', 'link_label', 'published_at', 'expires_at'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    public const DRAFT = 'Draft';

    public const SCHEDULED = 'Scheduled';

    public const PUBLISHED = 'Published';

    public const EXPIRED = 'Expired';

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * What members see now: published, and not yet expired.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function status(): string
    {
        return match (true) {
            $this->published_at === null => self::DRAFT,
            $this->published_at->isFuture() => self::SCHEDULED,
            $this->expires_at !== null && ! $this->expires_at->isFuture() => self::EXPIRED,
            default => self::PUBLISHED,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
