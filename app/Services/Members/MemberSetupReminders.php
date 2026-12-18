<?php

namespace App\Services\Members;

use App\Enums\DeliveryStatus;
use App\Enums\MemberStatus;
use App\Enums\ReminderType;
use App\Models\MemberProfile;
use App\Models\MemberSetupLink;
use App\Models\ReminderLog;
use App\Notifications\MemberSetupReminder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reminders to individual members whose portal account is not set up: never signed in, or signed
 * in without a two-factor method. The first goes portal.member_setup.reminder_after_days after the
 * account was created, then one every reminder_every_days, three at most (ReminderType::setup()).
 * Agency people have their invitation's reminders instead (app:send-invitation-reminders).
 */
class MemberSetupReminders
{
    public function __construct(private readonly MemberSetupLinks $links) {}

    /**
     * The reminder due now, null when the member needs none, has had all of them or was written
     * to (a reminder, staff's set-up link) or signed in too recently.
     */
    public function due(MemberProfile $profile): ?ReminderType
    {
        $user = $profile->user;

        if ($user === null || $profile->agency_id !== null || ! $user->isMember() || $user->isStaff()
            || $user->isDisabled() || $user->hasConfirmedTwoFactor()
            || $profile->status === MemberStatus::Inactive || $profile->hasRestrictedMembership()) {
            return null;
        }

        $first = now()->subDays((int) config('portal.member_setup.reminder_after_days'));
        $every = now()->subDays((int) config('portal.member_setup.reminder_every_days'));

        if ($user->created_at?->gt($first) || $user->last_login_at?->gt($first)
            || MemberSetupLink::query()->where('user_id', $user->getKey())->where('created_at', '>', $every)->exists()) {
            return null;
        }

        $sent = $user->reminderLogs()->whereIn('reminder_type', ReminderType::setup())->get();

        if ($sent->contains(fn (ReminderLog $log) => $log->sent_at->gt($every))) {
            return null;
        }

        return ReminderType::setup()[$sent->count()] ?? null;
    }

    /**
     * Logged first, so a reminder never goes twice; one that could not be sent is marked failed
     * and the next one follows after the usual wait.
     */
    public function remind(MemberProfile $profile): bool
    {
        $type = $this->due($profile);

        if ($type === null) {
            return false;
        }

        $user = $profile->user;

        try {
            $log = DB::transaction(fn () => $user->reminderLogs()->create([
                'reminder_type' => $type,
                // Constant per account, so the unique index allows each reminder once.
                'period_ends_at' => $user->created_at->toDateString(),
                'sent_at' => now(),
                'delivery_status' => DeliveryStatus::Sent,
            ]));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        try {
            MemberSetupLinks::applies($profile)
                ? $this->links->send($profile, reminder: true)
                : $user->notifyNow(new MemberSetupReminder((string) $profile->first_name));
        } catch (Throwable $e) {
            $log->update(['delivery_status' => DeliveryStatus::Failed]);

            throw $e;
        }

        return true;
    }
}
