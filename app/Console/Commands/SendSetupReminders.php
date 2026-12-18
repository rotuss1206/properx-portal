<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsWithinBudget;
use App\Models\MemberProfile;
use App\Services\Members\MemberSetupReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * Reminds individual members who never signed in or have no two-factor method to finish setting
 * up their account (App\Services\Members\MemberSetupReminders). Sends nothing unless
 * MEMBER_SETUP_REMINDERS_ENABLED; --dry-run counts who would get one now, also while it is off.
 * Stops at the time budget; the next run continues.
 */
#[Signature('app:send-setup-reminders {--dry-run : Count the reminders due now, send nothing}')]
#[Description('Remind individual members to finish setting up their portal account')]
class SendSetupReminders extends Command
{
    use RunsWithinBudget;

    public function handle(MemberSetupReminders $reminders): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! config('portal.member_setup.reminders_enabled')) {
            $this->info('Set-up reminders: off.');

            return self::SUCCESS;
        }

        $this->startBudget();
        $count = 0;

        $this->within(
            MemberProfile::query()
                ->whereNull('agency_id')
                ->whereHas('user', fn (Builder $user) => $user
                    ->whereNull('disabled_at')
                    ->whereNull('two_factor_confirmed_at')
                    ->whereNull('two_factor_email_confirmed_at')
                    ->whereDoesntHave('passkeys'))
                ->with('user'),
            'Member profile',
            function (MemberProfile $profile) use ($reminders, $dryRun, &$count) {
                $count += (int) ($dryRun ? $reminders->due($profile) !== null : $reminders->remind($profile));
            },
        );

        $this->info($dryRun
            ? "Set-up reminders due now: {$count}. Nothing was sent."
            : "Set-up reminders sent: {$count}, errors: ".count($this->errors).'.');

        return $this->finishBudget();
    }
}
