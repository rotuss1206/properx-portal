<?php

namespace App\Services\Members;

use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\MemberSetupLink;
use App\Models\User;
use App\Notifications\MemberSetupLinkEmail;
use App\Notifications\MemberSetupReminder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Set-up links of individual members who have never signed in (staff's "Send set-up link").
 *
 * The application's own invitation (MemberInvited) is a password-reset link that expires after an
 * hour; members who missed it had no way in but "Forgot your password?". Staff send this link
 * instead: it lasts portal.member_setup.link_days, works once and replaces any earlier one. The
 * row and the email go together in one transaction: a failed send leaves no link behind. Agency
 * people have their own invitations (App\Services\Agencies\AgencyInvitations).
 */
class MemberSetupLinks
{
    /**
     * An individual member (on no agency) whose account has never been signed in to.
     */
    public static function applies(MemberProfile $profile): bool
    {
        $user = $profile->user;

        return $profile->agency_id === null
            && $user !== null
            && $user->last_login_at === null
            && $user->isMember()
            && ! $user->isStaff();
    }

    /**
     * Earlier links stop working; a new one is emailed, by staff or as a reminder
     * (App\Services\Members\MemberSetupReminders).
     */
    public function send(MemberProfile $profile, ?User $staff = null, bool $reminder = false): MemberSetupLink
    {
        return DB::transaction(function () use ($profile, $staff, $reminder) {
            $user = User::query()->lockForUpdate()->findOrFail($profile->user_id);
            $revoked = MemberSetupLink::query()->where('user_id', $user->getKey())->open()->update(['revoked_at' => now()]);

            $link = new MemberSetupLink([
                'user_id' => $user->getKey(),
                'sent_by_user_id' => $staff?->getKey(),
                'expires_at' => now()->addDays((int) config('portal.member_setup.link_days')),
            ]);
            $token = $link->issueToken();
            $link->save();

            AuditLog::record('member_setup_link_sent', $profile, $staff, ['link_id' => $link->getKey(), 'revoked' => $revoked] + ($reminder ? ['reminder' => true] : []));

            $user->notifyNow($reminder
                ? new MemberSetupReminder((string) $profile->first_name, $token, $link->expires_at)
                : new MemberSetupLinkEmail($token, $link->expires_at, (string) $profile->first_name));

            return $link;
        });
    }

    /**
     * The password chosen on the link's page. The link is spent and any others revoked.
     */
    public function setPassword(MemberSetupLink $link, string $password): User
    {
        return DB::transaction(function () use ($link, $password) {
            $link = MemberSetupLink::query()->lockForUpdate()->findOrFail($link->getKey());

            if (! $link->isOpen()) {
                throw new LogicException('The set-up link cannot be used.');
            }

            $now = now();
            $user = $link->user;

            $link->forceFill(['used_at' => $now])->save();
            MemberSetupLink::query()->where('user_id', $user->getKey())->open()->update(['revoked_at' => $now]);

            $user->forceFill(['password' => $password])->save(); // UserObserver audits password_changed.

            AuditLog::record('member_setup_password_set', $user->memberProfile ?? $user, $user, ['link_id' => $link->getKey()]);

            return $user;
        });
    }
}
