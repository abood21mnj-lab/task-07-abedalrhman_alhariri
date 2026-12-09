# Dental Clinic REST API

A Laravel 13 backend API for dental clinic users, dentist schedules, appointment booking, no-show restrictions, and appointment-related medical records. There is no frontend, Blade UI, or Filament panel.

## Requirements

- PHP 8.5 (PHP 8.3+ is required by Laravel and the selected packages)
- Composer 2
- MySQL 8+ or MariaDB with InnoDB for normal development and concurrency verification
- PHP PDO MySQL extension
- SQLite PDO extension for the default automated test suite

The project has been verified with Laravel 13.45.0, PHP 8.5.12, `tymon/jwt-auth` 2.3.0, and `spatie/laravel-permission` 8.0.0. Composer resolution was checked before installing those packages.

## Installation

1. Install PHP and Composer, then install dependencies:

   ```powershell
   composer install
   ```

2. Copy `.env.example` to `.env`. Set a unique `APP_KEY` with `php artisan key:generate` and set a JWT signing secret with `php artisan jwt:secret`.
3. Configure MySQL connection values in `.env`, create the configured database, and ensure the database uses InnoDB.
4. Configure `CLINIC_TIMEZONE`. Stored appointment timestamps are UTC; this timezone is used to interpret weekly schedule intervals and availability dates.
5. Set local seed passwords (minimum 12 characters):

   ```dotenv
   SEED_ADMIN_EMAIL=admin@example.test
   SEED_ADMIN_PASSWORD=replace-with-a-local-strong-password
   SEED_DEFAULT_PASSWORD=replace-with-another-local-strong-password
   ```

   These examples are placeholders. Never commit `.env` or real credentials.
6. Run migrations and seed development data:

   ```powershell
   php artisan migrate --seed
   ```

7. Start the API:

   ```powershell
   php artisan serve
   ```

   The default base URL is `http://127.0.0.1:8000/api`.

## Seed accounts

The seeder creates:

- Main administrator: address from `SEED_ADMIN_EMAIL`
- Receptionist: `receptionist@example.test`
- Dentists: `dr.ada@example.test` and `dr.james@example.test`
- Patients: `patient.one@example.test`, `patient.two@example.test`, and `patient.restricted@example.test`
- General Dentistry, Orthodontics, and Oral Surgery specialties
- Weekday dentist schedules with two intervals per day

The administrator password comes from `SEED_ADMIN_PASSWORD`; all other development accounts use `SEED_DEFAULT_PASSWORD`. The restricted patient has an active 14-day booking restriction. If either password is absent or shorter than 12 characters, seeding stops with a clear error.

## Authentication

Patient registration: `POST /api/auth/register`. Registering users receive only the Patient role and a patient profile.

Login: `POST /api/auth/login` with email and password. A successful response contains `access_token`, `token_type`, expiry, and the user's roles and effective permissions.

Send the token on protected routes:

```http
Authorization: Bearer <access_token>
Accept: application/json
```

`GET /api/auth/me` returns the authenticated user and current roles/permissions. `POST /api/auth/logout` invalidates the submitted token. Access to inactive accounts is rejected.

The main administrator is identified by the database-only `is_main_admin` marker set by the seeder, never by request data. The account cannot be deleted or deactivated, lose its Administrator role, or lose any of the six seeded administrative permissions. Password and personal-information updates remain possible.

## API endpoint overview

All responses are JSON. Protected endpoints require a valid JWT and appropriate role, permission, and record policy authorization.

| Area | Routes |
|---|---|
| Authentication | `POST /auth/register`, `POST /auth/login`, `POST /auth/logout`, `GET /auth/me` |
| Users | `GET /users`, `PATCH /users/{user}`, `PATCH /users/{user}/active`, `DELETE /users/{user}`, `PUT /users/{user}/roles`, `DELETE /users/{user}/roles/{role}` |
| Roles and permissions | `GET/POST /roles`, `PUT /roles/{role}/permissions`, `POST/DELETE /roles/{role}/permissions/{permission}`, `DELETE /roles/{role}`, `GET/POST /permissions`, `DELETE /permissions/{permission}` |
| Specialties | `GET/POST /specialties`, `GET/PUT/DELETE /specialties/{specialty}` |
| Dentists | `GET/POST /dentists`, `GET/PUT/DELETE /dentists/{dentist}` |
| Working schedules | `GET/POST /dentists/{dentist}/schedules`, `PUT/DELETE /dentists/{dentist}/schedules/{schedule}` |
| Availability | `GET /dentists/{dentist}/availability?date=YYYY-MM-DD&specialty_id={id}` |
| Appointments | `GET/POST /appointments`, `GET /appointments/{appointment}`, `PATCH /appointments/{appointment}/status`, `DELETE /appointments/{appointment}` |
| Restrictions | `POST /patients/{patient}/restrictions/{restriction}/lift` |
| Medical records | `POST /medical-records`, `GET /medical-records/{medicalRecord}`, `PUT /medical-records/{medicalRecord}` |

Clinic-management endpoints require the `manage clinic` permission; user, role, and permission administration is Administrator-only. Appointment and restriction actions use role checks and record scoping, while medical-record access uses Policies. Public read access is currently provided for specialty and dentist discovery and availability lookup. Receptionists and administrators can book for a patient; a patient can only book for themselves. Dentists see only their own appointments.

## Appointment rules and status authority

Statuses are `pending`, `confirmed`, `arrived`, `completed`, `cancelled`, and `no_show`. A new booking starts `pending` (design assumption).

| Transition | Implemented authority |
|---|---|
| New appointment → `pending` | Patient for self; Receptionist/Administrator for any patient |
| `pending` → `confirmed` | Administrator only (conservative choice; original authority unspecified) |
| `confirmed` → `arrived` | Receptionist |
| `arrived` → `completed` | Assigned Dentist |
| `pending` or `confirmed` → `cancelled` | Own Patient at least 6 hours before; Receptionist or Administrator at any time |
| `confirmed` → `no_show` | Administrator only, and only after the appointment start |

Invalid transitions are rejected. There is no endpoint to directly mass-assign status; transitions are centralized in a service. Administrator confirmation/no-show and assigned-dentist completion are conservative implementation restrictions because the original task does not assign those actions. The no-show grace period is not implemented as a configurable delay; the appointment must have started.

Patients may cancel exactly six hours before or earlier. Staff booking bypasses a patient's self-booking restriction. Two appointments marked `no_show` with scheduled starts in the rolling 60-day window activate a restriction lasting 14 days. Administrators may lift the active restriction; no-show and restriction history remain stored.

## Booking concurrency and schedules

Every booking takes a MySQL/InnoDB transaction, locks the dentist row with `SELECT ... FOR UPDATE`, then locks the patient row, rechecks the schedule, patient restriction, and dentist/patient overlaps, and inserts before committing. All patient and staff booking paths use the same service and locking order. A competing transaction for the same dentist waits for that dentist lock and must recheck after the first transaction commits; the second conflicting request fails rather than double-booking. The patient lock also serializes overlapping bookings for one patient across different dentists.

Schedule create/update/delete operations also lock the dentist row in a transaction, preventing schedule changes from racing a booking. Multiple intervals per weekday are supported. A schedule edit is rejected if it would leave any existing future non-cancelled appointment outside all remaining/proposed intervals. Existing appointments are not moved or deleted.

The automated suite currently uses SQLite in-memory. SQLite does not prove MySQL/InnoDB row-lock behavior. The local MariaDB server was unavailable during this implementation session, so no successful MySQL concurrency run is claimed.

### Manual MySQL concurrency verification

1. Configure a dedicated MySQL test database in `.env`; run migrations and seed data. Do not use production or another user's database.
2. Obtain a receptionist JWT and select a future available slot for one dentist.
3. Prepare two appointment requests with the exact same dentist and start time, using two different patients.
4. Submit both requests as close together as possible from two Postman tabs or two independent clients.
5. Verify exactly one request returns `201 Created`, the other returns `422 Unprocessable Content` with a slot conflict, and only one blocking appointment exists for that interval.
6. Repeat several times and inspect MySQL/InnoDB behavior and application logs. This manual procedure is not a substitute for an automated parallel integration test.

## Medical-record privacy

Medical records contain only `appointment_id`, assigned `dentist_id`, diagnosis, and prescriptions. Receptionists are denied by Policy and route authorization. Dentists can write only records for their own completed appointments. Patients can read only their own records after completion. Administrators are not automatically authorized to read clinical records. No diagnosis or prescription fields appear in appointment resources.

## Postman

Import `postman/Dental-Clinic-API.postman_collection.json` and `postman/Dental-Clinic-API.postman_environment.json`. Select the environment and set `base_url` and tokens as needed. The collection is organized into Authentication, Users, Roles and Permissions, Specialties, Dentists, Working Schedules, Availability, Appointments, and Medical Records. Login/registration requests save their returned bearer token for follow-up calls.

## Tests and checks

The feature tests use SQLite in memory and cover registration, JWT login/logout, missing authentication, authorization, main-administrator protections, booking rules, arrival/completion, cancellation, no-show restrictions, and medical-record privacy. SQLite tests do not verify MySQL locking:

```powershell
php artisan test
vendor\bin\pint --dirty --format agent
composer validate --no-check-publish
php artisan route:list --path=api
```

To run tests against MySQL, configure an isolated test database and change the PHPUnit `DB_CONNECTION`/`DB_DATABASE` environment values accordingly. The existing suite's SQLite run is not evidence that MySQL row locks were exercised.

## Documentation and limitations

- `analysis.md` — Task 07 analysis, requirements checklist, assumptions, and questions.
- `design-decisions.md` — implementation choices and limitations.
- `ERD.md` — Mermaid entity relationship diagram.

Known limitations:

- Confirmation, no-show, and completion authorities were unspecified by the task; conservative restrictions are documented above.
- No configurable no-show grace period or holiday/exception calendar is defined.
- Clinical records are limited to diagnosis and prescriptions because no other fields were specified.
- The project has not been verified against a running MySQL server in this workspace.
- The baseline Laravel web view remains in the project source tree, but `/` now returns JSON and no Blade/Filament UI is part of the API.
