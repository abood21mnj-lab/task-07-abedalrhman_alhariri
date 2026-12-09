<?php

namespace App\Policies;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;

class MedicalRecordPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, MedicalRecord $medicalRecord): bool
    {
        if ($user->hasRole('Receptionist')) {
            return false;
        }

        if ($user->hasRole('Dentist')) {
            return $user->dentist?->is($medicalRecord->dentist) ?? false;
        }

        return $user->hasRole('Patient')
            && $medicalRecord->appointment->status === AppointmentStatus::Completed
            && ($user->patient?->is($medicalRecord->appointment->patient) ?? false);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, Appointment $appointment): bool
    {
        return $user->hasRole('Dentist')
            && $user->dentist?->is($appointment->dentist)
            && $appointment->status === AppointmentStatus::Completed
            && ! $appointment->medicalRecord()->exists();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, MedicalRecord $medicalRecord): bool
    {
        return ! $user->hasRole('Receptionist')
            && $user->hasRole('Dentist')
            && ($user->dentist?->is($medicalRecord->dentist) ?? false);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, MedicalRecord $medicalRecord): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, MedicalRecord $medicalRecord): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, MedicalRecord $medicalRecord): bool
    {
        return false;
    }
}
