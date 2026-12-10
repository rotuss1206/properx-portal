<?php

namespace App\Policies;

use App\Auth\TwoFactorReset;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;

/**
 * User accounts: staff accounts are managed only by the Executive Director,
 * member accounts by roles with members.* permissions (Spec 3.7), partner logins by
 * roles with partner-codes.* permissions.
 *
 * Class-level abilities (viewAny / create) are refined per Nova resource
 * via viewAnyStaff / createStaff / viewAnyMembers / createMembers / viewAnyPartners / createPartners.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->viewAnyStaff($user) || $this->viewAnyMembers($user) || $this->viewAnyPartners($user);
    }

    public function viewAnyPartners(User $user): bool
    {
        return $user->checkPermissionTo('partner-codes.view');
    }

    public function viewAnyStaff(User $user): bool
    {
        return $user->checkPermissionTo('staff.manage');
    }

    public function viewAnyMembers(User $user): bool
    {
        return $user->checkPermissionTo('members.view');
    }

    public function view(User $user, User $target): bool
    {
        if ($user->is($target)) {
            return true;
        }

        if ($target->isPartner()) {
            return $user->checkPermissionTo('partner-codes.view');
        }

        return $target->isMember()
            ? $user->checkPermissionTo('members.view')
            : $user->checkPermissionTo('staff.manage');
    }

    public function create(User $user): bool
    {
        return $this->createStaff($user) || $this->createMembers($user) || $this->createPartners($user);
    }

    public function createPartners(User $user): bool
    {
        return $user->checkPermissionTo('partner-codes.manage');
    }

    public function createStaff(User $user): bool
    {
        return $user->checkPermissionTo('staff.manage');
    }

    public function createMembers(User $user): bool
    {
        return $user->checkPermissionTo('members.create');
    }

    public function update(User $user, User $target): bool
    {
        if ($target->isPartner()) {
            return $user->checkPermissionTo('partner-codes.manage');
        }

        return $target->isMember()
            ? $user->checkPermissionTo('members.update')
            : $user->checkPermissionTo('staff.manage');
    }

    /**
     * Giving a staff account a role in Nova. The actor needs staff.manage; the role must be
     * one Nova may hand out (never the Executive Director role, which only the
     * app:assign-executive-director command assigns); an Executive Director's own role
     * cannot be changed or removed here.
     */
    public function assignRole(User $user, User $target, string $role): bool
    {
        $assignable = array_map(fn (Role $role) => $role->value, Role::assignableStaff());

        return $user->checkPermissionTo('staff.manage')
            && in_array($role, $assignable, true)
            && ! ($target->exists && $target->isExecutiveDirector());
    }

    /**
     * "Disable account" / "Enable account" (App\Auth\AccountAccess): whoever may edit the account,
     * never one's own and never an Executive Director's.
     */
    public function disable(User $user, User $target): bool
    {
        return ! $user->is($target) && ! $target->isExecutiveDirector() && $this->update($user, $target);
    }

    /**
     * "Reset two-factor" (App\Auth\TwoFactorReset), for someone locked out: Executive Directors
     * only, for any account with something to reset but their own (their own methods are on
     * their sign-in methods page).
     */
    public function resetTwoFactor(User $user, User $target): bool
    {
        return $user->isExecutiveDirector() && ! $user->is($target) && TwoFactorReset::applies($target);
    }

    /**
     * An Executive Director account is never deleted in Nova: revoke the role first with
     * app:assign-executive-director --revoke.
     *
     * A staff account or partner login that has ever acted in the portal is not deleted either:
     * the audit log must keep saying who did what, so it is disabled instead ("Disable account").
     */
    public function delete(User $user, User $target): bool
    {
        if ($user->is($target) || $target->isExecutiveDirector()) {
            return false;
        }

        // A member account goes with its profile: agency people and paid members are deactivated instead.
        if ($target->isMember()) {
            return $user->checkPermissionTo('members.delete') && $target->memberProfile?->deletionBlocker() === null;
        }

        return $user->checkPermissionTo($target->isPartner() ? 'partner-codes.manage' : 'staff.manage')
            && ! AuditLog::query()->where('actor_id', $target->getKey())->exists();
    }

    public function restore(User $user, User $target): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $target): bool
    {
        return false;
    }
}
