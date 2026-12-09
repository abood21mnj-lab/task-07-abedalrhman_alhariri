<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientBookingRestriction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

class NoShowRestrictionTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    public function test_two_no_shows_within_sixty_days_restrict_self_booking_for_fourteen_days(): void
    {
        $this->travelTo('2030-01-20 12:00:00');
        $administrator = $this->userWithRole('Administrator');
        $patient = Patient::factory()->create();
        $firstAppointment = Appointment::factory()->for($patient)->create([
            'starts_at' => now()->subDays(30),
            'ends_at' => now()->subDays(30)->addMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);
        $secondAppointment = Appointment::factory()->for($patient)->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->subMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAsApi($administrator)->patchJson("/api/appointments/{$firstAppointment->id}/status", [
            'status' => 'no_show',
        ])->assertOk();
        $this->actingAsApi($administrator)->patchJson("/api/appointments/{$secondAppointment->id}/status", [
            'status' => 'no_show',
        ])->assertOk();

        $restriction = PatientBookingRestriction::query()->where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame(now()->addDays(14)->toDateTimeString(), $restriction->ends_at->toDateTimeString());
        $this->assertDatabaseHas('appointments', ['id' => $firstAppointment->id, 'status' => 'no_show']);
        $this->assertDatabaseHas('appointments', ['id' => $secondAppointment->id, 'status' => 'no_show']);
    }

    public function test_administrator_can_lift_a_restriction_without_erasing_history(): void
    {
        $administrator = $this->userWithRole('Administrator');
        $patient = Patient::factory()->create();
        $restriction = PatientBookingRestriction::query()->create([
            'patient_id' => $patient->id,
            'starts_at' => now(),
            'ends_at' => now()->addDays(14),
        ]);

        $this->actingAsApi($administrator)
            ->postJson("/api/patients/{$patient->id}/restrictions/{$restriction->id}/lift")
            ->assertOk();

        $this->assertDatabaseHas('patient_booking_restrictions', [
            'id' => $restriction->id,
            'lifted_by' => $administrator->id,
        ]);
        $this->assertDatabaseCount('patient_booking_restrictions', 1);
    }

    public function test_only_administrator_can_mark_an_appointment_as_no_show(): void
    {
        $receptionist = $this->userWithRole('Receptionist');
        $appointment = Appointment::factory()->create([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->subMinutes(30),
            'status' => AppointmentStatus::Confirmed,
        ]);

        $this->actingAsApi($receptionist)->patchJson("/api/appointments/{$appointment->id}/status", [
            'status' => 'no_show',
        ])->assertUnprocessable();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'confirmed']);
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'api');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
