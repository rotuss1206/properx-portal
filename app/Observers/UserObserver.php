<?php

namespace App\Observers;

use App\Auth\AccountAccess;
use App\Enums\TwoFactorMethod;
use App\Models\AuditLog;
use App\Models\MemberProfile;
use App\Models\User;
use App\Services\Certificates\CertificateGeneratorService;
use App\Services\Documents\DocumentVault;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Audits password changes and two-factor enrolment (Spec 8), whatever the entry point
 * (Nova user security page, password reset, staff editing an account). A changed password signs
 * the person out everywhere else, and a deleted account takes its stored files with it.
 */
class UserObserver
{
    /** @var array<int, array{files: list<string>, profile: int|null}> what a deleted account leaves in storage */
    private static array $leftovers = [];

    /**
     * A member's account goes with its profile: agency people and members with a paid
     * subscription are deactivated, never deleted (MemberProfile::deletionBlocker), on every path.
     */
    public function deleting(User $user): void
    {
        $blocker = $user->memberProfile?->deletionBlocker();

        if ($blocker !== null) {
            throw new \LogicException($blocker);
        }

        // The rows go with the account (cascading keys, no model events): note their files first.
        self::$leftovers[$user->getKey()] = [
            'files' => $user->licenseDocuments()->pluck('stored_filename')
                ->merge($user->taxDocuments()->pluck('stored_filename'))
                ->filter()->values()->all(),
            'profile' => $user->memberProfile?->getKey(),
        ];
    }

    /**
     * A deleted account leaves no license copy, tax document or certificate PDF behind in
     * storage (HIPAA 164.310(d)(2)(i)); only once the deletion is really committed.
     */
    public function deleted(User $user): void
    {
        $leftovers = self::$leftovers[$user->getKey()] ?? null;
        unset(self::$leftovers[$user->getKey()]);

        if ($leftovers === null) {
            return;
        }

        DB::afterCommit(function () use ($leftovers) {
            foreach ($leftovers['files'] as $path) {
                try {
                    app(DocumentVault::class)->delete($path);
                } catch (Throwable $e) {
                    Log::warning('A deleted account\'s document file could not be deleted', ['error' => $e::class]);
                }
            }

            if ($leftovers['profile'] !== null) {
                try {
                    app(CertificateGeneratorService::class)->forget((new MemberProfile)->forceFill(['id' => $leftovers['profile']]));
                } catch (Throwable $e) {
                    Log::warning('A deleted account\'s certificate cache could not be deleted', ['error' => $e::class]);
                }
            }
        });
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('password')) {
            AuditLog::record('password_changed', $user);

            // Whoever knew the old password is signed out; the person changing their own stays in.
            $request = request();
            $own = $request->hasSession() && $request->user()?->is($user);
            AccountAccess::endSessions($user, $own ? $request->session()->getId() : null);
        }

        if ($user->wasChanged('two_factor_confirmed_at') && $user->two_factor_confirmed_at !== null) {
            AuditLog::record('mfa_enrolled', $user, details: ['method' => TwoFactorMethod::App->value]);
        }

        // Passkeys and emailed codes are audited where they are added and removed
        // (App\Http\Controllers\Security\TwoFactorSetupController).
        if ($user->wasChanged('two_factor_secret') && $user->two_factor_secret === null && $user->getOriginal('two_factor_secret') !== null) {
            AuditLog::record('mfa_disabled', $user, details: ['method' => TwoFactorMethod::App->value]);
        }
    }
}
