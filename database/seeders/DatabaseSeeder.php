<?php

namespace Database\Seeders;

use App\Models\Dentist;
use App\Models\DentistWorkingSchedule;
use App\Models\Patient;
use App\Models\PatientBookingRestriction;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminPassword = (string) env('SEED_ADMIN_PASSWORD');
        $defaultPassword = (string) env('SEED_DEFAULT_PASSWORD');
        if (strlen($adminPassword) < 12 || strlen($defaultPassword) < 12) {
            throw new RuntimeException('Set SEED_ADMIN_PASSWORD and SEED_DEFAULT_PASSWORD to values of at least 12 characters.');
        }

        $permissions = [
            'manage clinic',
            'manage roles',
            'manage permissions',
            'manage users',
            'manage appointments',
            'manage restrictions',
            'view own appointments',
            'book own appointments',
            'manage own medical records',
            'view own medical records',
        ];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'api');
        }

        $roles = [];
        foreach (['Administrator', 'Receptionist', 'Dentist', 'Patient'] as $name) {
            $roles[$name] = Role::findOrCreate($name, 'api');
        }

        $roles['Administrator']->syncPermissions(array_slice($permissions, 0, 6));
        $roles['Receptionist']->syncPermissions(['manage appointments']);
        $roles['Dentist']->syncPermissions(['view own appointments', 'manage own medical records']);
        $roles['Patient']->syncPermissions([
            'view own appointments',
            'book own appointments',
            'view own medical records',
        ]);

        $administrator = User::query()->updateOrCreate(
            ['email' => env('SEED_ADMIN_EMAIL', 'admin@example.test')],
            ['name' => 'Main Administrator', 'password' => Hash::make($adminPassword), 'is_active' => true],
        );
        $administrator->forceFill(['is_main_admin' => true])->save();
        $administrator->syncRoles([$roles['Administrator']]);

        $receptionist = $this->user('receptionist@example.test', 'Clinic Receptionist', $defaultPassword);
        $receptionist->syncRoles([$roles['Receptionist']]);

        $dentistUsers = [];
        foreach ([
            ['dr.ada@example.test', 'Dr. Ada Bennett'],
            ['dr.james@example.test', 'Dr. James Carter'],
        ] as [$email, $name]) {
            $user = $this->user($email, $name, $defaultPassword);
            $user->syncRoles([$roles['Dentist']]);
            $dentistUsers[] = $user;
        }

        $patientUsers = [];
        foreach ([
            ['patient.one@example.test', 'Taylor Morgan'],
            ['patient.two@example.test', 'Jordan Lee'],
            ['patient.restricted@example.test', 'Casey Patel'],
        ] as [$email, $name]) {
            $user = $this->user($email, $name, $defaultPassword);
            $user->syncRoles([$roles['Patient']]);
            $patientUsers[] = $user;
        }

        $patients = array_map(
            fn (User $user): Patient => Patient::query()->firstOrCreate(['user_id' => $user->id]),
            $patientUsers,
        );
        PatientBookingRestriction::query()->updateOrCreate(
            ['patient_id' => $patients[2]->id, 'lifted_at' => null],
            ['starts_at' => now(), 'ends_at' => now()->addDays(14)],
        );

        $specialties = collect(['General Dentistry', 'Orthodontics', 'Oral Surgery'])
            ->mapWithKeys(fn (string $name): array => [$name => Specialty::query()->firstOrCreate(['name' => $name])]);

        foreach ($dentistUsers as $index => $user) {
            $dentist = Dentist::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['appointment_duration_minutes' => 30],
            );
            $dentist->specialties()->sync($index === 0
                ? [$specialties['General Dentistry']->id, $specialties['Orthodontics']->id]
                : [$specialties['General Dentistry']->id, $specialties['Oral Surgery']->id]);

            foreach ([1, 2, 3, 4, 5] as $weekday) {
                foreach ([['09:00', '12:00'], ['13:00', '17:00']] as [$start, $end]) {
                    DentistWorkingSchedule::query()->firstOrCreate([
                        'dentist_id' => $dentist->id,
                        'weekday' => $weekday,
                        'starts_at' => $start,
                        'ends_at' => $end,
                    ]);
                }
            }
        }
    }

    private function user(string $email, string $name, string $password): User
    {
        return User::query()->updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make($password), 'is_active' => true],
        );
    }
}
