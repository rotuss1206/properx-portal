<?php

namespace App\Support;

use App\Member\MemberMenu;
use App\Models\LicenseDocument;
use App\Models\User;

/**
 * The "license copy needed" banner of the member area (x-member.license-banner), or null when none
 * is due. The copy is optional while enrolling (properx.org's application and the agency
 * enrollment): a licensed member or agency producer without one, whom staff have not verified yet,
 * is asked to upload it on every page until it is on file (MemberProfile::needsLicenseCopy).
 * Silent while the membership is restricted: the payment banner speaks then, and uploads are closed.
 */
final class LicenseCopyNotice
{
    public const MESSAGE = 'We do not have a copy of your license yet. Upload it so ProPerX can verify your license.';

    /**
     * @return array{message: string, uploadUrl: ?string}|null
     */
    public static function for(?User $user): ?array
    {
        $profile = $user?->isMember() ? $user->memberProfile : null;

        if ($profile === null || $profile->hasRestrictedMembership() || ! $profile->needsLicenseCopy()) {
            return null;
        }

        $mayUpload = MemberMenu::visible($user, 'license-documents') && $user->can('create', LicenseDocument::class);

        return [
            'message' => self::MESSAGE,
            'uploadUrl' => $mayUpload ? route('member.license-documents.upload') : null,
        ];
    }
}
