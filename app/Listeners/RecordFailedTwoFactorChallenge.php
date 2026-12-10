<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * A wrong code at the two-factor step of signing in: the password was right, so this is the
 * entry that matters most when someone else has it.
 */
class RecordFailedTwoFactorChallenge
{
    public function handle(TwoFactorAuthenticationFailed $event): void
    {
        AuditLog::record('mfa_challenge_failed', $event->user instanceof User ? $event->user : null);
    }
}
