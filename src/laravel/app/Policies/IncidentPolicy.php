<?php

namespace App\Policies;

use App\Models\Incident;
use App\Models\User;

class IncidentPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Incident $incident): bool
    {
        return true;
    }

    public function create(?User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(?User $user, Incident $incident): bool
    {
        return $this->canManage($user);
    }

    public function delete(?User $user, Incident $incident): bool
    {
        return $this->canManage($user);
    }

    public function restore(User $user, Incident $incident): bool
    {
        return $user->isAdmin();
    }

    public function forceDelete(User $user, Incident $incident): bool
    {
        return $user->isAdmin();
    }

    public function moderate(User $user, Incident $incident): bool
    {
        return $user->isAdmin();
    }

    private function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isMedicalStaff() || $user->isAdmin();
    }
}
