# Design Decisions

This document records implementation choices for the Task 07 REST API. Confirmed task requirements are identified separately from conservative decisions taken where the specification leaves authority or behavior undefined.

## Architecture

- **Confirmed:** Laravel 13 REST API only; no Blade/Filament/frontend interface.
- API routing is registered through Laravel's API route bootstrap. Resources control exposed JSON fields, Form Requests validate input, and policies enforce per-record access.
- Controllers coordinate HTTP concerns. Booking and appointment status rules are centralized in services to keep invariants consistent across endpoints.
- All API routes return JSON. Laravel's exception renderer is configured to render JSON for `/api/*` requests.

## Authentication and permissions

- **Confirmed:** JWT login/logout, patient registration, roles/permissions response, and Spatie Laravel Permission.
- `tymon/jwt-auth` 2.3.0 and `spatie/laravel-permission` 8.0.0 passed Composer dependency resolution on Laravel 13.45.0/PHP 8.5.12 before installation.
- The API guard uses JWT; the `api` guard name is used by Spatie role/permission records.
- Registration assigns only Patient and creates the patient profile. Privileged roles cannot be selected in registration payloads.
- Tokens use the package blacklist to invalidate logout tokens. Roles/permissions are returned from current database state rather than copied into custom JWT claims.
- **Conservative protection:** the main administrator is identified by the database-only `is_main_admin` marker, set by the seeder and absent from request fillable attributes. Deletion, deactivation, removal of the Administrator role, and removal/deletion of the six essential Administrator permissions (`manage clinic`, `manage roles`, `manage permissions`, `manage users`, `manage appointments`, and `manage restrictions`) are rejected. Secure password and personal-information changes remain allowed.

## Database

- MySQL with InnoDB is the target development/concurrency engine. SQLite is retained for fast automated tests that do not claim row-lock correctness.
- Appointment timestamps are UTC `DATETIME` values. Weekly schedule times are interpreted in `CLINIC_TIMEZONE`.
- Dentist-specialty uses a composite primary key. Profiles are unique per user. Medical record has a unique appointment foreign key.
- Appointment patient/dentist/specialty references and medical record appointments use restrictive deletion to preserve operational and clinical history.
- There is no unique key on `(dentist_id, starts_at)`: a cancelled appointment must not permanently prevent rebooking that slot. Conflicting active bookings are prevented by the booking transaction/locking service.

## Concurrent booking

- The booking service starts a database transaction, locks the dentist row, then the patient row, checks the active patient restriction and specialty, verifies a schedule interval, rechecks overlapping dentist and patient appointments, and inserts the appointment.
- All patient and staff appointment creations call the same service.
- Schedule interval create/update/delete uses a transaction and locks the same dentist row, serializing schedule mutations against booking.
- Locking an existing dentist row avoids the gap-lock ambiguity of locking only a query result for a slot that has no appointment yet. Concurrent bookings for the same dentist therefore queue on a common row, then the later transaction rechecks committed appointment data.
- The patient row lock also serializes concurrent bookings that could overlap for the same patient across different dentists.
- Local MySQL was not available on port 3306 during this implementation session. SQLite tests do not verify these MySQL-specific guarantees. The README documents a manual parallel request verification procedure; no successful MySQL concurrency execution is claimed.

## Schedules and availability

- Multiple weekday intervals use separate schedule rows.
- Availability builds duration-sized slots inside working intervals and removes past or booked slots.
- A slot response does not reserve a slot; booking always rechecks mutable state inside the transaction.
- Schedule changes never silently move or delete appointments. An edit is rejected if a future non-cancelled appointment would not remain within any working interval.
- **Assumption:** appointment duration changes are rejected while future non-cancelled appointments exist because existing appointment end times must not be retroactively changed.

## Appointment lifecycle

- **Confirmed:** six statuses: `pending`, `confirmed`, `arrived`, `completed`, `cancelled`, `no_show`.
- **Assumption:** bookings start `pending`.
- The original task did not assign who confirms, records a no-show, or completes an appointment. The implementation uses conservative authorities: Administrator confirms; Administrator may mark a confirmed appointment `no_show` after its start; only the assigned Dentist may complete an arrived appointment; Receptionist marks arrival; Patient cancels own appointment only at least six hours before start; Receptionist/Administrator may cancel at any time.
- No direct status mass assignment is permitted. A central service validates actor, current status, and target status.
- No configurable no-show grace period is added because it was not specified.

## No-show restriction

- Count appointments explicitly transitioned to `no_show` whose scheduled starts are within the preceding 60 days.
- On the second or later qualifying no-show, create a 14-day booking restriction if an active restriction does not already exist.
- The restriction applies only to Patient self-booking. Receptionist and Administrator booking paths can still book for that patient.
- Administrator lift records the acting user and time without deleting the restriction or no-show history.
- **Assumption:** a future qualifying no-show after a manual lift may start a new restriction.

## Medical-record privacy

- The record stores `appointment_id`, assigned `dentist_id`, `diagnosis`, and nullable `prescriptions`, one record per appointment. No procedures field was added because it was not explicitly specified.
- Receptionists have no medical-record endpoint access and the policy explicitly denies them.
- Dentists can create/update only records for their own appointments. Creation is limited to completed appointments.
- Patients can read only their own record after completion.
- Administrators do not receive automatic record access.
- Policies authorize before resource serialization; hiding sensitive fields is not used as the authorization mechanism.

## API errors and unresolved limitations

- Validation/business-rule errors use `422`, authentication errors `401`, authorization errors `403`, unavailable slot conflicts `422`, and protected-resource conflicts `409`. Laravel's JSON exception rendering is applied to API routes.
- Sensitive fields, credentials, JWTs, SQL and stack traces must not be included in API error messages.
- Confirmation/no-show/completion authorities and initial status are not specified by the original task; this implementation's restricted choices are documented above and in the README.
- There is no schedule holiday exception calendar or automated reminder workflow.
- MySQL locking was not runtime-tested in this workspace because the local MariaDB service was stopped.
