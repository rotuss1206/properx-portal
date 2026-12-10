<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One emailed set-up link of an individual member who has never signed in (staff's "Send set-up
 * link"). Only the SHA-256 hash of the token is stored; the plain token exists in the email alone.
 * See App\Services\Members\MemberSetupLinks.
 *
 * @property CarbonInterface $expires_at
 * @property ?CarbonInterface $used_at
 * @property ?CarbonInterface $revoked_at
 */
class MemberSetupLink extends Model
{
    public const TOKEN_LENGTH = 48;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A new random token; its hash goes on this row.
     */
    public function issueToken(): string
    {
        $token = Str::random(self::TOKEN_LENGTH);
        $this->token_hash = self::hash($token);

        return $token;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The link of this token in any state (the page explains an expired or used one).
     */
    public static function findByToken(string $token): ?self
    {
        return strlen($token) === self::TOKEN_LENGTH
            ? static::query()->where('token_hash', self::hash($token))->first()
            : null;
    }

    /**
     * Links that can still be used: not used, not revoked, not expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * used, revoked, expired or open.
     */
    public function state(): string
    {
        return match (true) {
            $this->used_at !== null => 'used',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'open',
        };
    }
}
