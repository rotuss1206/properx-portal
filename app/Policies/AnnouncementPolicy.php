<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;

/**
 * Staff's side (Nova): writing, scheduling and removing announcements. Members never open the
 * resource; they read what is published on their dashboard (App\Member\Announcements).
 */
class AnnouncementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('announcements.manage');
    }

    public function view(User $user, Announcement $announcement): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $this->viewAny($user);
    }

    public function restore(User $user, Announcement $announcement): bool
    {
        return false;
    }

    public function forceDelete(User $user, Announcement $announcement): bool
    {
        return false;
    }
}
