<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\PatientBookingRestriction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentLifecycleService
{
    public function transition(User $actor, Appointment $appointment, AppointmentStatus $target): Appointment
    {
        return DB::transaction(function () use ($actor, $appointment, $target): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->getKey());
            $current = $locked->status;

            $allowed = match ($target) {
                AppointmentStatus::Confirmed => $actor->hasRole('Administrator') && $current === AppointmentStatus::Pending,
                AppointmentStatus::Arrived => $actor->hasRole('Receptionist') && $current === AppointmentStatus::Confirmed,
                AppointmentStatus::Completed => $actor->hasRole('Dentist')
                    && $actor->dentist?->is($locked->dentist)
                    && $current === AppointmentStatus::Arrived,
                AppointmentStatus::NoShow => $actor->hasRole('Administrator')
                    && $current === AppointmentStatus::Confirmed
                    && $locked->starts_at->isPast(),
                AppointmentStatus::Cancelled => $this->canCancel($actor, $locked, $current),
                default => false,
            };

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'status' => 'This appointment status transition is not permitted.',
                ]);
            }

            $locked->status = $target;

            if ($target === AppointmentStatus::Arrived) {
                $locked->arrived_at = now();
            }

            $locked->save();

            if ($target === AppointmentStatus::NoShow) {
                $this->applyNoShowRestriction($locked);
            }

            return $locked->refresh();
        }, attempts: 3);
    }

    public function liftRestriction(PatientBookingRestriction $restriction, User $administrator): void
    {
        if (! $administrator->hasRole('Administrator')) {
            abort(403);
        }

        if ($restriction->lifted_at === null) {
            $restriction->forceFill([
                'lifted_at' => now(),
                'lifted_by' => $administrator->getKey(),
            ])->save();
        }
    }

    private function canCancel(User $actor, Appointment $appointment, AppointmentStatus $current): bool
    {
        if (! in_array($current, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
            return false;
        }

        if ($actor->hasRole('Receptionist') || $actor->hasRole('Administrator')) {
            return true;
        }

        return $actor->hasRole('Patient')
            && $actor->patient?->is($appointment->patient)
            && now()->diffInHours($appointment->starts_at, false) >= 6;
    }

    private function applyNoShowRestriction(Appointment $appointment): void
    {
        $noShows = $appointment->patient->appointments()
            ->where('status', AppointmentStatus::NoShow->value)
            ->where('starts_at', '>=', now()->subDays(60))
            ->count();

        if ($noShows < 2 || $appointment->patient->activeRestriction() !== null) {
            return;
        }

        PatientBookingRestriction::query()->create([
            'patient_id' => $appointment->patient_id,
            'starts_at' => now(),
            'ends_at' => now()->addDays(14),
        ]);
    }
}
