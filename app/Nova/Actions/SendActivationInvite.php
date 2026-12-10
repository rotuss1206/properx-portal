<?php

namespace App\Nova\Actions;

use App\Models\Agency;
use App\Models\AuditLog;
use App\Notifications\AgencyActivationInvite;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Throwable;

/**
 * Staff's "Send activation email" on an agency they created in Nova (Agency::needsActivation): the
 * principal is told to sign in and activate it, adding their people and paying the first year on
 * /member/agency/activate. Sent when staff choose, so the agency's details can be finished first;
 * it can be sent again. Audited as agency_activation_invited.
 */
class SendActivationInvite extends Action
{
    public $name = 'Send activation email';

    public $confirmText = 'Email the principal a link to activate this agency: they sign in, add their people and pay the first year.';

    public $confirmButtonText = 'Send';

    /**
     * @param  Collection<int, Agency>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $agency = $models->first();

        if (! $agency instanceof Agency || ! $agency->needsActivation()) {
            return Action::danger('This agency is already active or paid; there is nothing to activate.');
        }

        $principal = $agency->principal;

        if ($principal === null) {
            return Action::danger('Choose the agency\'s principal first.');
        }

        try {
            $principal->notifyNow(new AgencyActivationInvite((string) $principal->memberProfile?->first_name, (string) $agency->legal_name));
        } catch (Throwable) {
            return Action::danger('The email could not be sent. Please try again in a moment.');
        }

        $agency->forceFill(['activation_invited_at' => now()])->saveQuietly();
        AuditLog::record('agency_activation_invited', $agency, details: ['principal_user_id' => $principal->getKey()]);

        return Action::message('Activation email sent to the principal.');
    }

    public function fields(NovaRequest $request): array
    {
        return [];
    }
}
