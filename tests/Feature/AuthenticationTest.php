<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_register_and_receives_a_jwt_and_patient_role(): void
    {
        Role::create(['name' => 'Patient', 'guard_name' => 'api']);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Alex Patient',
            'email' => 'alex@example.test',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.roles.0', 'Patient')
            ->assertJsonPath('token_type', 'Bearer');
        $this->assertDatabaseHas('patients', ['user_id' => User::where('email', 'alex@example.test')->value('id')]);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.test',
            'password' => 'incorrect-password',
        ])->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
    }

    public function test_protected_endpoint_returns_401_without_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_logout_invalidates_the_bearer_token(): void
    {
        $role = Role::create(['name' => 'Patient', 'guard_name' => 'api']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $token = auth('api')->login($user);

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
    }
}
