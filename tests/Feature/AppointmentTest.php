<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\DentistWorkingSchedule;
use App\Models\Patient;
use App\Models\PatientBookingRestriction;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    public function test_patient_can_book_an_available_slot_for_themselves(): void
    {
        $this->travelTo('2030-01-01 08:00:00');
        $patientUser = $this->userWithRole('Patient');
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
        [$dentist, $specialty] = $this->dentistWithMondaySchedule();

        $response = $this->actingAsApi($patientUser)->postJson('/api/appointments', [
            'dentist_id' => $dentist->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2030-01-07T10:00:00Z',
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('appointments', [
            'patient_id' => $patient->id,
            'dentist_id' => $dentist->id,
            'starts_at' => '2030-01-07 10:00:00',
            'status' => 'pending',
        ]);
    }

    public function test_booking_outside_working_hours_is_rejected(): void
    {
        $this->travelTo('2030-01-01 08:00:00');
        $patientUser = $this->userWithRole('Patient');
        Patient::factory()->create(['user_id' => $patientUser->id]);
        [$dentist, $specialty] = $this->dentistWithMondaySchedule();

        $this->actingAsApi($patientUser)->postJson('/api/appointments', [
            'dentist_id' => $dentist->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2030-01-07T18:00:00Z',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_patient_cannot_book_a_slot_in_the_past(): void
    {
        $this->travelTo('2030-01-08 08:00:00');
        $patientUser = $this->userWithRole('Patient');
        Patient::factory()->create(['user_id' => $patientUser->id]);
        [$dentist, $specialty] = $this->dentistWithMondaySchedule();

        $this->actingAsApi($patientUser)->postJson('/api/appointments', [
            'dentist_id' => $dentist->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2030-01-07T10:00:00Z',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_receptionist_cannot_create_overlapping_appointments(): void
    {
        $this->travelTo('2030-01-01 08:00:00');
        $receptionist = $this->userWithRole('Receptionist');
        $firstPatient = Patient::factory()->create();
        $secondPatient = Patient::factory()->create();
        [$dentist, $specialty] = $this->dentistWithMondaySchedule();

        $payload = [
            'dentist_id' => $dentist->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2030-01-07T10:00:00Z',
        ];
        $this->actingAsApi($receptionist)->postJson('/api/appointments', [
            ...$payload,
            'patient_id' => $firstPatient->id,
        ])->assertCreated();

        $this->actingAsApi($receptionist)->postJson('/api/appointments', [
            ...$payload,
            'patient_id' => $secondPatient->id,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_patient_cannot_cancel_appointment_with_less_than_six_hours_notice(): void
    {
        $this->travelTo('2030-01-07 04:01:00');
        $patientUser = $this->userWithRole('Patient');
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
        $appointment = Appointment::factory()->for($patient)->create([
            'starts_at' => '2030-01-07 10:00:00',
            'ends_at' => '2030-01-07 10:30:00',
        ]);

        $this->actingAsApi($patientUser)->deleteJson("/api/appointments/{$appointment->id}")
            ->assertUnprocessable();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'pending']);
    }

    public function test_patient_can_cancel_an_appointment_exactly_six_hours_ahead(): void
    {
        $this->travelTo('2030-01-07 04:00:00');
        $patientUser = $this->userWithRole('Patient');
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
        $appointment = Appointment::factory()->for($patient)->create([
            'starts_at' => '2030-01-07 10:00:00',
            'ends_at' => '2030-01-07 10:30:00',
        ]);

        $this->actingAsApi($patientUser)->deleteJson("/api/appointments/{$appointment->id}")
            ->assertNoContent();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'cancelled']);
    }

    public function test_receptionist_can_cancel_an_appointment_without_the_six_hour_limit(): void
    {
        $this->travelTo('2030-01-07 09:59:00');
        $receptionist = $this->userWithRole('Receptionist');
        $appointment = Appointment::factory()->create([
            'starts_at' => '2030-01-07 10:00:00',
            'ends_at' => '2030-01-07 10:30:00',
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAsApi($receptionist)->deleteJson("/api/appointments/{$appointment->id}")
            ->assertNoContent();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'cancelled']);
    }

    public function test_receptionist_can_mark_arrival_and_assigned_dentist_can_complete(): void
    {
        $receptionist = $this->userWithRole('Receptionist');
        $dentistUser = $this->userWithRole('Dentist');
        $dentist = Dentist::factory()->create(['user_id' => $dentistUser->id]);
        $appointment = Appointment::factory()->create([
            'dentist_id' => $dentist->id,
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHour()->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAsApi($receptionist)->patchJson("/api/appointments/{$appointment->id}/status", [
            'status' => 'arrived',
        ])->assertOk();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => 'arrived',
        ]);
        $this->assertNotNull($appointment->fresh()->arrived_at);

        $this->actingAsApi($dentistUser)->patchJson("/api/appointments/{$appointment->id}/status", [
            'status' => 'completed',
        ])->assertOk();
        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => 'completed',
        ]);
    }

    public function test_restricted_patient_cannot_self_book_but_receptionist_can_book_for_them(): void
    {
        $this->travelTo('2030-01-01 08:00:00');
        $patientUser = $this->userWithRole('Patient');
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
        PatientBookingRestriction::query()->create([
            'patient_id' => $patient->id,
            'starts_at' => now(),
            'ends_at' => now()->addDays(14),
        ]);
        [$dentist, $specialty] = $this->dentistWithMondaySchedule();
        $payload = [
            'dentist_id' => $dentist->id,
            'specialty_id' => $specialty->id,
            'starts_at' => '2030-01-07T10:00:00Z',
        ];

        $this->actingAsApi($patientUser)->postJson('/api/appointments', $payload)
            ->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 0);

        $receptionist = $this->userWithRole('Receptionist');
        $this->actingAsApi($receptionist)->postJson('/api/appointments', [
            ...$payload,
            'patient_id' => $patient->id,
        ])->assertCreated();
        $this->assertDatabaseCount('appointments', 1);
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'api');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /**
     * @return array{Dentist, Specialty}
     */
    private function dentistWithMondaySchedule(): array
    {
        $dentist = Dentist::factory()->create();
        $specialty = Specialty::factory()->create();
        $dentist->specialties()->attach($specialty);
        DentistWorkingSchedule::factory()->create([
            'dentist_id' => $dentist->id,
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '17:00',
        ]);

        return [$dentist, $specialty];
    }
}
