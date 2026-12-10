<?php

namespace App\Listeners;

use App\Models\AuditLog;
use Illuminate\Auth\Events\Lockout;

/**
 * Too many failed sign-ins: the address or the account is locked out for a while
 * (App\Auth\LoginRateLimiter). Audited with the address it came from.
 */
class RecordLoginLockout
{
    public function handle(Lockout $event): void
    {
        AuditLog::record('login_locked_out');
    }
}
