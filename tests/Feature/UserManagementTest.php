<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    public function test_administrator_with_manage_users_permission_can_list_users(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();
        $user = User::factory()->create(['name' => 'Clinic User']);

        $response = $this->actingAsApi($administrator)->getJson('/api/users');

        $response->assertOk()->assertJsonFragment([
            'id' => $user->id,
            'name' => 'Clinic User',
        ]);
    }

    public function test_administrator_with_manage_users_permission_can_view_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();
        $user = User::factory()->create(['name' => 'Clinic User']);

        $this->actingAsApi($administrator)->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Clinic User');
    }

    public function test_viewing_a_nonexistent_user_returns_404(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();

        $this->actingAsApi($administrator)->getJson('/api/users/999999999')
            ->assertNotFound();
    }

    public function test_administrator_with_manage_users_permission_can_create_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();

        $response = $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'New Clinic User',
            'email' => 'new-user@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ]);
        $response->assertCreated()
            ->assertJsonPath('data.name', 'New Clinic User')
            ->assertJsonPath('data.email', 'new-user@example.test');

        $user = User::query()->where('email', 'new-user@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('valid-clinic-password', $user->password));
        $this->assertDatabaseMissing('model_has_roles', [
            'model_id' => $user->id,
            'model_type' => User::class,
        ]);
    }

    public function test_duplicate_email_is_rejected_when_creating_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();
        User::factory()->create(['email' => 'existing@example.test']);

        $response = $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'Duplicate User',
            'email' => 'existing@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ]);
        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->assertDatabaseMissing('users', ['name' => 'Duplicate User']);
    }

    public function test_missing_required_fields_are_rejected_when_creating_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();

        $this->actingAsApi($administrator)->postJson('/api/users', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_invalid_email_is_rejected_when_creating_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();

        $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'Invalid Email User',
            'email' => 'not-an-email',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_weak_password_is_rejected_when_creating_a_user(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();

        $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'Weak Password User',
            'email' => 'weak-password@example.test',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }

    public function test_unauthenticated_user_cannot_create_a_user(): void
    {
        $this->postJson('/api/users', [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ])->assertUnauthorized();

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_user_without_administrator_role_cannot_create_a_user(): void
    {
        $patient = $this->userWithRole('Patient');

        $this->actingAsApi($patient)->postJson('/api/users', [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_administrator_without_manage_users_permission_cannot_access_user_management(): void
    {
        $administrator = $this->userWithRole('Administrator');
        $targetUser = User::factory()->create();
        $payload = [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ];

        $this->actingAsApi($administrator)->getJson('/api/users')->assertForbidden();
        $this->actingAsApi($administrator)->getJson("/api/users/{$targetUser->id}")->assertForbidden();
        $this->actingAsApi($administrator)->postJson('/api/users', $payload)->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_non_administrator_with_manage_users_permission_cannot_access_user_management(): void
    {
        $user = $this->userWithRole('Receptionist');
        $user->givePermissionTo(Permission::findOrCreate('manage users', 'api'));
        $targetUser = User::factory()->create();

        $this->actingAsApi($user)->getJson('/api/users')->assertForbidden();
        $this->actingAsApi($user)->getJson("/api/users/{$targetUser->id}")->assertForbidden();

        $this->actingAsApi($user)->postJson('/api/users', [
            'name' => 'Unauthorized User',
            'email' => 'non-admin@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ])->assertForbidden();
    }

    public function test_user_password_hash_is_never_exposed_in_create_or_show_responses(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();
        $createResponse = $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'Safe Response User',
            'email' => 'safe-response@example.test',
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
        ]);
        $user = User::query()->where('email', 'safe-response@example.test')->firstOrFail();

        $showResponse = $this->actingAsApi($administrator)->getJson("/api/users/{$user->id}");
        $createResponse->assertCreated();
        $showResponse->assertOk();

        foreach ([$createResponse, $showResponse] as $response) {
            $this->assertArrayNotHasKey('password', $response->json('data'));
            $this->assertStringNotContainsString($user->password, $response->getContent());
        }
    }

    public function test_privileged_fields_cannot_create_or_modify_the_main_administrator(): void
    {
        $administrator = $this->administratorWithManageUsersPermission();
        $administrator->forceFill(['is_main_admin' => true])->save();
        $adminRole = Role::findByName('Administrator', 'api');
        $createdEmail = 'mass-assignment@example.test';

        $this->actingAsApi($administrator)->postJson('/api/users', [
            'name' => 'Mass Assignment User',
            'email' => $createdEmail,
            'password' => 'valid-clinic-password',
            'password_confirmation' => 'valid-clinic-password',
            'is_main_admin' => true,
            'is_active' => false,
            'roles' => ['Administrator'],
            'permissions' => ['manage users'],
        ])->assertCreated();
        $createdUser = User::query()->where('email', $createdEmail)->firstOrFail();

        $this->actingAsApi($administrator)->patchJson("/api/users/{$administrator->id}", [
            'name' => 'Main Administrator Updated',
            'is_main_admin' => false,
            'is_active' => false,
            'roles' => [],
            'permissions' => [],
        ])->assertOk()->assertJsonPath('data.name', 'Main Administrator Updated');

        $this->assertDatabaseHas('users', [
            'id' => $administrator->id,
            'is_main_admin' => true,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $adminRole->id,
            'model_id' => $administrator->id,
            'model_type' => User::class,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $createdUser->id,
            'is_main_admin' => false,
            'is_active' => true,
        ]);
        $this->assertDatabaseMissing('model_has_roles', [
            'model_id' => $createdUser->id,
            'model_type' => User::class,
        ]);
    }

    private function administratorWithManageUsersPermission(): User
    {
        $administratorRole = Role::findOrCreate('Administrator', 'api');
        $manageUsersPermission = Permission::findOrCreate('manage users', 'api');
        $administratorRole->givePermissionTo($manageUsersPermission);

        $administrator = User::factory()->create();
        $administrator->assignRole($administratorRole);

        return $administrator;
    }

    private function userWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($roleName, 'api'));

        return $user;
    }
}
