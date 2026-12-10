<?php

namespace App\Listeners;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;

/**
 * A wrong password (HIPAA 164.308(a)(5)(ii)(C), log-in monitoring). The entry names the account
 * that was tried when there is one; the address typed is never stored. The login throttle
 * (App\Auth\LoginRateLimiter) bounds how many of these one address can cause.
 */
class RecordFailedLogin
{
    public function handle(Failed $event): void
    {
        AuditLog::record('login_failed', $event->user instanceof User ? $event->user : null);
    }
}
