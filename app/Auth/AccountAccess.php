<?php

namespace App\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ending someone's access without deleting their account (HIPAA 164.308(a)(3)(ii)(C)): a disabled
 * account keeps its records and its audit history, cannot sign in (RejectDisabledAccounts) and is
 * signed out everywhere at once.
 */
class AccountAccess
{
    public static function disable(User $user): bool
    {
        if ($user->isDisabled()) {
            return false;
        }

        $user->forceFill(['disabled_at' => now()])->saveQuietly();
        self::endSessions($user);

        AuditLog::record('account_disabled', $user);

        return true;
    }

    public static function enable(User $user): bool
    {
        if (! $user->isDisabled()) {
            return false;
        }

        $user->forceFill(['disabled_at' => null])->saveQuietly();

        AuditLog::record('account_enabled', $user);

        return true;
    }

    /**
     * Signs the person out on every device; $exceptSessionId keeps the session they are using.
     * Sessions are rows in the database on the platform; another driver has nothing to delete here.
     */
    public static function endSessions(User $user, ?string $exceptSessionId = null): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
