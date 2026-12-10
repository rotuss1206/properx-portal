<?php

namespace App\Nova\Actions;

use App\Models\MemberProfile;
use App\Services\Members\MemberSetupLinks;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Staff's "Send set-up link" for individual members who have never signed in: earlier set-up
 * links stop working and a new one (portal.member_setup.link_days) is emailed. Agency people,
 * accounts that have been signed in to, and staff accounts are left alone. Runs on several
 * members at once.
 */
class SendSetupLink extends Action
{
    public $name = 'Send set-up link';

    public $confirmText = 'Email a new link to set up the account? Earlier set-up links stop working.';

    public $confirmButtonText = 'Send';

    /**
     * @param  Collection<int, MemberProfile>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $links = app(MemberSetupLinks::class);
        $staff = request()->user();
        $sent = 0;

        foreach ($models as $profile) {
            if (! MemberSetupLinks::applies($profile)) {
                continue;
            }

            $links->send($profile, $staff);
            $sent++;
        }

        return $sent === 0
            ? Action::danger('Nobody to send to: the selected members have signed in before or are on an agency (use "Resend invitation" for agency people).')
            : Action::message($sent === 1 ? 'Set-up link sent.' : "{$sent} set-up links sent.");
    }

    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
