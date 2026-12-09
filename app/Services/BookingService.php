<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function availableSlots(Dentist $dentist, string $date, Specialty $specialty): array
    {
        if (! $dentist->specialties()->whereKey($specialty->getKey())->exists()) {
            throw ValidationException::withMessages([
                'specialty_id' => 'The selected specialty is not assigned to this dentist.',
            ]);
        }

        $day = Carbon::parse($date, config('app.clinic_timezone', 'UTC'));
        $duration = $dentist->appointment_duration_minutes;
        $appointments = $this->blockingAppointments($dentist, $day);
        $slots = [];

        foreach ($dentist->schedules()->where('weekday', $day->dayOfWeek)->orderBy('starts_at')->get() as $schedule) {
            $cursor = $day->copy()->setTimeFromTimeString($schedule->starts_at);
            $end = $day->copy()->setTimeFromTimeString($schedule->ends_at);

            while ($cursor->copy()->addMinutes($duration)->lessThanOrEqualTo($end)) {
                $slotEnd = $cursor->copy()->addMinutes($duration);
                $isPast = $cursor->lessThanOrEqualTo(now());
                $isTaken = $appointments->contains(fn (Appointment $appointment): bool => $appointment->starts_at->lt($slotEnd) && $appointment->ends_at->gt($cursor)
                );

                if (! $isPast && ! $isTaken) {
                    $slots[] = [
                        'starts_at' => $cursor->utc()->toISOString(),
                        'ends_at' => $slotEnd->utc()->toISOString(),
                    ];
                }

                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    public function book(
        User $actor,
        Patient $patient,
        Dentist $dentist,
        Specialty $specialty,
        Carbon $startsAt
    ): Appointment {
        return DB::transaction(function () use ($actor, $patient, $dentist, $specialty, $startsAt): Appointment {
            $lockedDentist = Dentist::query()->lockForUpdate()->findOrFail($dentist->getKey());
            $lockedPatient = Patient::query()->lockForUpdate()->findOrFail($patient->getKey());
            $startsAt = $startsAt->copy()->utc();
            $duration = $lockedDentist->appointment_duration_minutes;
            $endsAt = $startsAt->copy()->addMinutes($duration);

            if ($startsAt->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages(['starts_at' => 'Appointments must be in the future.']);
            }

            if (! $lockedDentist->specialties()->whereKey($specialty->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'specialty_id' => 'The selected specialty is not assigned to this dentist.',
                ]);
            }

            $localStart = $startsAt->copy()->timezone(config('app.clinic_timezone', 'UTC'));
            $scheduleMatches = $lockedDentist->schedules()
                ->where('weekday', $localStart->dayOfWeek)
                ->where('starts_at', '<=', $localStart->format('H:i:s'))
                ->where('ends_at', '>=', $localStart->copy()->addMinutes($duration)->format('H:i:s'))
                ->exists();

            if (! $scheduleMatches) {
                throw ValidationException::withMessages([
                    'starts_at' => 'The requested time is outside the dentist working schedule.',
                ]);
            }

            if ($actor->hasRole('Patient')
                && ! $actor->hasAnyRole(['Administrator', 'Receptionist'])
                && $lockedPatient->user_id === $actor->getKey()
                && $lockedPatient->activeRestriction() !== null) {
                throw ValidationException::withMessages([
                    'patient_id' => 'Self-booking is temporarily restricted.',
                ]);
            }

            $hasDentistConflict = Appointment::query()
                ->where('dentist_id', $lockedDentist->getKey())
                ->whereNot('status', AppointmentStatus::Cancelled->value)
                ->where('starts_at', '<', $endsAt)
                ->where('ends_at', '>', $startsAt)
                ->exists();

            $hasPatientConflict = Appointment::query()
                ->where('patient_id', $lockedPatient->getKey())
                ->whereNot('status', AppointmentStatus::Cancelled->value)
                ->where('starts_at', '<', $endsAt)
                ->where('ends_at', '>', $startsAt)
                ->exists();

            if ($hasDentistConflict || $hasPatientConflict) {
                throw ValidationException::withMessages([
                    'starts_at' => 'The selected appointment slot is no longer available.',
                ]);
            }

            return Appointment::query()->create([
                'patient_id' => $lockedPatient->getKey(),
                'dentist_id' => $lockedDentist->getKey(),
                'specialty_id' => $specialty->getKey(),
                'booked_by' => $actor->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => AppointmentStatus::Pending,
            ]);
        }, attempts: 3);
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function blockingAppointments(Dentist $dentist, Carbon $date): Collection
    {
        return Appointment::query()
            ->where('dentist_id', $dentist->getKey())
            ->whereNot('status', AppointmentStatus::Cancelled->value)
            ->whereBetween('starts_at', [$date->copy()->startOfDay()->utc(), $date->copy()->endOfDay()->utc()])
            ->get();
    }
}
