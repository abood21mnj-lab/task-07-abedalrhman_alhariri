<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

class MedicalRecordTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    public function test_receptionist_is_forbidden_from_reading_medical_records(): void
    {
        $receptionist = $this->userWithRole('Receptionist');
        $record = MedicalRecord::factory()->create();

        $this->actingAsApi($receptionist)->getJson("/api/medical-records/{$record->id}")
            ->assertForbidden();
    }

    public function test_receptionist_cannot_create_or_update_medical_records(): void
    {
        $receptionist = $this->userWithRole('Receptionist');
        $record = MedicalRecord::factory()->create();

        $this->actingAsApi($receptionist)->postJson('/api/medical-records', [
            'appointment_id' => $record->appointment_id,
            'diagnosis' => 'Unauthorized diagnosis',
        ])->assertForbidden();
        $this->actingAsApi($receptionist)->putJson("/api/medical-records/{$record->id}", [
            'diagnosis' => 'Unauthorized update',
        ])->assertForbidden();

        $this->assertDatabaseHas('medical_records', [
            'id' => $record->id,
            'diagnosis' => $record->diagnosis,
        ]);
    }

    public function test_patient_can_read_own_record_after_appointment_completion(): void
    {
        $patientUser = $this->userWithRole('Patient');
        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);
        $appointment = Appointment::factory()->for($patient)->create(['status' => AppointmentStatus::Completed]);
        $record = MedicalRecord::factory()->create([
            'appointment_id' => $appointment->id,
            'dentist_id' => $appointment->dentist_id,
        ]);

        $this->actingAsApi($patientUser)->getJson("/api/medical-records/{$record->id}")
            ->assertOk()
            ->assertJsonPath('data.diagnosis', $record->diagnosis);
    }

    public function test_patient_cannot_read_another_patients_record(): void
    {
        $patientUser = $this->userWithRole('Patient');
        Patient::factory()->create(['user_id' => $patientUser->id]);
        $record = MedicalRecord::factory()->create();
        $record->appointment->update(['status' => AppointmentStatus::Completed]);

        $this->actingAsApi($patientUser)->getJson("/api/medical-records/{$record->id}")
            ->assertForbidden();
    }

    public function test_dentist_cannot_read_another_dentists_record(): void
    {
        $dentistRole = Role::findOrCreate('Dentist', 'api');
        $user = User::factory()->create();
        $user->assignRole($dentistRole);
        $dentist = Dentist::factory()->create(['user_id' => $user->id]);
        $record = MedicalRecord::factory()->create();

        $this->actingAsApi($user)->getJson("/api/medical-records/{$record->id}")
            ->assertForbidden();
        $this->assertNotSame($dentist->id, $record->dentist_id);
    }

    public function test_assigned_dentist_can_create_and_update_a_completed_appointment_record(): void
    {
        $dentistUser = $this->userWithRole('Dentist');
        $dentist = Dentist::factory()->create(['user_id' => $dentistUser->id]);
        $appointment = Appointment::factory()->create([
            'dentist_id' => $dentist->id,
            'status' => AppointmentStatus::Completed,
        ]);

        $response = $this->actingAsApi($dentistUser)->postJson('/api/medical-records', [
            'appointment_id' => $appointment->id,
            'diagnosis' => 'Initial diagnosis',
            'prescriptions' => 'Initial prescription',
        ]);
        $response->assertCreated()->assertJsonPath('data.diagnosis', 'Initial diagnosis');
        $record = MedicalRecord::query()->where('appointment_id', $appointment->id)->firstOrFail();

        $this->actingAsApi($dentistUser)->putJson("/api/medical-records/{$record->id}", [
            'diagnosis' => 'Revised diagnosis',
        ])->assertOk()->assertJsonPath('data.diagnosis', 'Revised diagnosis');
        $this->assertDatabaseHas('medical_records', [
            'id' => $record->id,
            'diagnosis' => 'Revised diagnosis',
        ]);
    }

    private function userWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName, 'api');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
