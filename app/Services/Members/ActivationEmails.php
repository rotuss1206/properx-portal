<?php

namespace App\Services\Members;

use App\Enums\InviteStatus;
use App\Models\User;
use App\Notifications\MemberSetupReminder;
use App\Services\Agencies\AgencyInvitations;

/**
 * Staff's "Resend activation email" on member accounts: whichever email gets this member signed in
 * and set up. Agency people who have not accepted or never signed in get a new invitation,
 * individual members who never signed in a new set-up link (both replace earlier links), and anyone
 * who signed in but has no two-factor method the way back to the sign-in page, where the setup
 * continues.
 */
class ActivationEmails
{
    public const INVITATION = 'invitation';

    public const SETUP_LINK = 'setup_link';

    public const FINISH_SETUP = 'finish_setup';

    public function __construct(
        private readonly AgencyInvitations $invitations,
        private readonly MemberSetupLinks $links,
    ) {}

    /**
     * Which email the member needs; null when the account is set up, disabled or not a member's.
     */
    public static function needed(User $user): ?string
    {
        $profile = $user->memberProfile;

        if ($profile === null || ! $user->isMember() || $user->isStaff() || $user->isDisabled()) {
            return null;
        }

        return match (true) {
            // A member moved to an agency counts as active there, also when they never signed in.
            $profile->agency_id !== null && ($profile->invite_status !== InviteStatus::AccountActive || $user->last_login_at === null) => self::INVITATION,
            MemberSetupLinks::applies($profile) => self::SETUP_LINK,
            $user->last_login_at !== null && ! $user->hasConfirmedTwoFactor() => self::FINISH_SETUP,
            default => null,
        };
    }

    /**
     * Sent at once; false when the member needs none.
     */
    public function send(User $user, ?User $staff = null): bool
    {
        $needed = self::needed($user);

        match ($needed) {
            self::INVITATION => $this->invitations->resend($user->memberProfile),
            self::SETUP_LINK => $this->links->send($user->memberProfile, $staff),
            self::FINISH_SETUP => $user->notifyNow(new MemberSetupReminder((string) $user->memberProfile->first_name)),
            null => null,
        };

        return $needed !== null;
    }
}
