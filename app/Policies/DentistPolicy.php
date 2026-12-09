<?php

namespace App\Policies;

use App\Models\Dentist;
use App\Models\User;

class DentistPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Administrator', 'Receptionist', 'Dentist', 'Patient']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Dentist $dentist): bool
    {
        return $user->hasAnyRole(['Administrator', 'Receptionist', 'Dentist', 'Patient']);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('manage clinic');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Dentist $dentist): bool
    {
        return $user->can('manage clinic');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Dentist $dentist): bool
    {
        return $user->can('manage clinic') && ! $dentist->appointments()->exists();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Dentist $dentist): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Dentist $dentist): bool
    {
        return false;
    }
}
