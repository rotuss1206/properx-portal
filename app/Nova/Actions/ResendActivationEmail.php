<?php

namespace App\Nova\Actions;

use App\Models\User;
use App\Services\Members\ActivationEmails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Throwable;

/**
 * Emails members who have not set up their account a new way in (App\Services\Members\ActivationEmails
 * picks the email). Runs on one account or on many; accounts already set up are skipped, and one
 * failed email does not stop the others.
 */
class ResendActivationEmail extends Action
{
    public $name = 'Resend activation email';

    public $confirmText = 'Email the selected members a new link to sign in and set up their account? Earlier links stop working. Members who are already set up are skipped.';

    public $confirmButtonText = 'Send';

    /**
     * @param  Collection<int, User>  $models
     */
    public function handle(ActionFields $fields, Collection $models): ActionResponse
    {
        $emails = app(ActivationEmails::class);
        $staff = request()->user();
        [$sent, $skipped, $failed] = [0, 0, 0];

        foreach ($models as $user) {
            if (! Gate::forUser($staff)->allows('update', $user)) {
                $skipped++;

                continue;
            }

            try {
                $emails->send($user, $staff) ? $sent++ : $skipped++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        if ($sent === 0 && $failed === 0) {
            return Action::danger('Nobody to send to: the selected accounts are already set up or disabled.');
        }

        $message = $sent.' activation '.($sent === 1 ? 'email' : 'emails').' sent.'
            .($skipped > 0 ? " {$skipped} skipped (already set up or disabled)." : '')
            .($failed > 0 ? " {$failed} could not be sent; try those again in a few minutes." : '');

        return $failed > 0 ? Action::danger($message) : Action::message($message);
    }

    public function uriKey(): string
    {
        return 'resend-activation-email';
    }
}
