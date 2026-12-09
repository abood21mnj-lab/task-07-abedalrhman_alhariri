<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Dentist;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    public function test_dentist_can_view_only_their_own_appointments(): void
    {
        $role = Role::findOrCreate('Dentist', 'api');
        $dentistUser = User::factory()->create();
        $dentistUser->assignRole($role);
        $otherDentistUser = User::factory()->create();
        $otherDentistUser->assignRole($role);
        $dentist = Dentist::factory()->create(['user_id' => $dentistUser->id]);
        $otherDentist = Dentist::factory()->create(['user_id' => $otherDentistUser->id]);
        $specialty = Specialty::factory()->create();
        $ownAppointment = Appointment::factory()->create(['dentist_id' => $dentist->id, 'specialty_id' => $specialty->id]);
        $otherAppointment = Appointment::factory()->create(['dentist_id' => $otherDentist->id, 'specialty_id' => $specialty->id]);

        $this->actingAsApi($dentistUser)->getJson('/api/appointments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownAppointment->id);
        $this->actingAsApi($dentistUser)->getJson("/api/appointments/{$otherAppointment->id}")
            ->assertForbidden();
    }

    public function test_non_administrator_cannot_create_a_permission(): void
    {
        $role = Role::findOrCreate('Patient', 'api');
        $patient = User::factory()->create();
        $patient->assignRole($role);

        $this->actingAsApi($patient)->postJson('/api/permissions', ['name' => 'new permission'])
            ->assertForbidden();
        $this->assertDatabaseMissing('permissions', ['name' => 'new permission']);
    }

    public function test_administrator_can_grant_and_revoke_a_permission_on_a_custom_role(): void
    {
        $administrator = User::factory()->create();
        $administrator->assignRole(Role::findOrCreate('Administrator', 'api'));
        $role = Role::findOrCreate('Clinic Manager', 'api');
        $permission = Permission::findOrCreate('view clinic reports', 'api');

        $this->actingAsApi($administrator)
            ->postJson("/api/roles/{$role->id}/permissions/{$permission->id}")
            ->assertOk();
        $this->assertDatabaseHas('role_has_permissions', [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);

        $this->actingAsApi($administrator)
            ->deleteJson("/api/roles/{$role->id}/permissions/{$permission->id}")
            ->assertOk();
        $this->assertDatabaseMissing('role_has_permissions', [
            'role_id' => $role->id,
            'permission_id' => $permission->id,
        ]);
    }

    public function test_main_administrator_cannot_be_deactivated_deleted_or_stripped_of_administrator_role(): void
    {
        $adminRole = Role::findOrCreate('Administrator', 'api');
        Role::findOrCreate('Patient', 'api');
        foreach ([
            'manage clinic',
            'manage roles',
            'manage permissions',
            'manage users',
            'manage appointments',
            'manage restrictions',
        ] as $name) {
            $permission = Permission::findOrCreate($name, 'api');
            $adminRole->givePermissionTo($permission);
        }
        $admin = User::factory()->create();
        $admin->forceFill(['is_main_admin' => true])->save();
        $admin->assignRole($adminRole);

        $this->actingAsApi($admin)->patchJson("/api/users/{$admin->id}/active", ['is_active' => false])
            ->assertConflict();
        $this->actingAsApi($admin)->deleteJson("/api/users/{$admin->id}")->assertConflict();
        $this->actingAsApi($admin)->putJson("/api/users/{$admin->id}/roles", ['roles' => ['Patient']])
            ->assertConflict();
        $clinicPermission = Permission::findByName('manage clinic', 'api');
        $this->actingAsApi($admin)->deleteJson("/api/roles/{$adminRole->id}/permissions/{$clinicPermission->id}")
            ->assertConflict();
        $userPermission = Permission::findByName('manage users', 'api');
        $this->actingAsApi($admin)->deleteJson("/api/roles/{$adminRole->id}/permissions/{$userPermission->id}")
            ->assertConflict();
    }
}
