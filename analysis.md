# Task 07 — Dental Clinic and Appointments Management API Analysis

## 1. Document purpose and scope

This document analyzes the approved Task 07 requirements for a backend-only RESTful API for dental clinic and appointment management. It records confirmed requirements separately from design choices and unresolved questions. It was created as the Stage 0 analysis deliverable; the subsequent urgent implementation request authorized implementation without further approval.

### Current implementation status

The API and supporting documentation are now present in this repository. Implemented behavior and known limitations are summarized in [README.md](./README.md) and [design-decisions.md](./design-decisions.md); the physical ERD is in [ERD.md](./ERD.md). Treat the “proposed” schema below as the logical design baseline, and use the schema migrations plus ERD for as-built database details. No successful MySQL concurrency execution is claimed because no local MySQL/MariaDB server was available during implementation.

The application must not include Blade, Filament, or another frontend interface. It will expose REST endpoints and be testable with Postman.

## 2. Problem description

The clinic needs a secure API to manage staff and patient access, dentists and specialties, weekly working schedules, appointments, no-shows, and appointment-related medical records. Booking must respect staff schedules and existing appointments, avoid conflicting concurrent bookings, and apply different permissions to patients, receptionists, dentists, and administrators. Medical information must remain inaccessible to receptionists and limited to the appropriate dentist and patient.

## 3. Proposed solution

Build a Laravel REST API using JWT-based authentication, Spatie Laravel Permission for roles and permissions, Laravel Policies for resource-level authorization, and a relational database. Use MySQL as the primary development and concurrency-testing database. SQLite may be retained for simpler automated tests, but it is not evidence that MySQL row-locking behavior works.

The API will provide authentication, role and permission administration, specialty and dentist management, schedule management, availability lookup, appointment booking and lifecycle actions, no-show restrictions, and policy-protected medical-record access. All authorization and validation will be enforced server-side.

### Package choices and verification

- **`tymon/jwt-auth` 2.3.0** provides JWT bearer authentication, token parsing, and invalidation on logout.
- **`spatie/laravel-permission` 8.0.0** persists role, permission, and assignment records and supports custom roles and permission grant/revocation.
- Composer dry-run dependency resolution completed successfully against Laravel 13.45.0 and PHP 8.5.12 before either package was installed. Both packages are in `composer.json`/`composer.lock`; verified versions are recorded in the project README.

## 4. Requirement classification

### 4.1 Confirmed requirements

The following are explicitly required:

1. **Roles and permissions**
   - Administrator, Receptionist, Dentist, and Patient roles.
   - Use Spatie Laravel Permission.
   - Administrators can create custom roles and assign or revoke individual permissions.
   - Protect the main administrator account from deletion or modification.
2. **Authentication**
   - Patient registration.
   - Login and logout with JWT authentication.
   - Return the authenticated user's roles and permissions.
   - Evaluate JWT package compatibility with Laravel 13 and PHP 8.5 before recommending installation.
3. **Clinic management**
   - Manage dental specialties.
   - Dentists may have one or more specialties.
   - Manage dentists and their weekly working schedules.
   - Each dentist has a fixed appointment duration.
4. **Appointments**
   - Patients can explore specialties and dentists and request available slots for a specific dentist and date.
   - Availability uses the dentist's weekly schedule and existing appointments.
   - Patients book for themselves; receptionists can book for any patient.
   - Prevent past, overlapping, and duplicate bookings.
   - Use database transactions and appropriate locking to protect concurrent bookings.
   - A patient can cancel only at least six hours before the appointment; a receptionist can cancel at any time.
   - Receptionists can mark arrivals.
   - Dentists can view only their own appointments.
5. **No-show restriction**
   - Track patient no-shows.
   - Two missed appointments within 60 days trigger a 14-day restriction on patient self-booking.
   - Receptionists and administrators can still book for restricted patients.
   - Administrators can remove the active restriction manually.
6. **Medical records**
   - Dentists create and update medical records only for their own appointments.
   - Receptionists must not read or modify diagnoses, prescriptions, or sensitive medical information; receptionists must not access medical records.
   - Patients can view their own records after the appointment is completed.
   - Use Laravel Policies and proper authorization checks.
7. **Appointment statuses**
   - Implement and document `pending`, `confirmed`, `arrived`, `completed`, `cancelled`, and `no_show`.
   - Document valid transitions and role authority.
8. **Deliverables**
   - Complete database ERD and relationships.
   - Analysis and design-decisions documents.
   - README/setup instructions.
   - Seed administrator, receptionist, two dentists, and three patients, including one restricted patient.
   - Postman collection organized into authentication, roles/permissions, doctors/availability, appointments, and medical records.
   - Feature tests for authentication, permissions, privacy, booking conflicts, and appointment rules.
   - Clear Git commits throughout development.
   - Updated `.env.example` without real credentials.
9. **Constraints**
   - Backend REST API only; no Blade, Filament, or frontend.
   - Do not invent requirements not in Task 07.

### 4.2 Proposed assumptions (not confirmed requirements)

These items are not explicit in Task 07. Where required to deliver a functioning API, the implementation adopted the documented conservative choice; they remain assumptions that may be revised if the clinic's requirements differ:

- A new appointment starts as `pending`.
- Appointment timestamps are stored in UTC; a configured clinic timezone interprets weekly schedules and user-facing times.
- A medical record is one-to-one with an appointment and contains diagnosis and prescription information. A procedures field is not proposed because the supplied task does not explicitly require procedure records.
- Multiple schedule intervals on a weekday are stored as separate rows. A schedule change affects availability for future bookings but does not silently alter booked appointments. A change that conflicts with existing bookings should be rejected until those appointments are explicitly resolved.
- Count a no-show when an appointment's status is explicitly set to `no_show`; use its scheduled appointment date to determine whether it falls within the rolling 60-day window. Start a 14-day restriction when the second qualifying no-show is recorded.
- A manual restriction lift clears only the active restriction; it does not erase appointment or no-show history.
- All booking paths acquire a lock on the dentist row inside a database transaction before rechecking and inserting. See Section 8.
- The main administrator is identified by a protected database marker set only by trusted setup/seeding, not by a client-supplied role or request field. Main-admin identity is not inferred solely from an editable email address.
- Secure password changes and legitimate personal-information edits remain possible for the main administrator. The protection concerns unauthorized deletion, deactivation, and removal of essential administrator capability.
- Seed passwords are supplied through local environment/configuration and are not committed.
- An administrator manages specialties, dentists, and schedules unless an approved permission matrix assigns those responsibilities differently.
- MySQL with InnoDB is the primary environment for development and concurrency verification. SQLite can be used for tests that do not depend on database locking semantics.
- Confirmation is restricted to Administrators; Receptionist arrival requires a confirmed appointment; only the assigned Dentist completes an arrived appointment; only Administrators mark a confirmed appointment as no-show after its scheduled start. These choices do not establish that the original Task 07 intended those authorities.
- Appointment duration cannot change while future non-cancelled appointments exist.

### 4.3 Unresolved questions requiring approval

1. **Confirmation authority:** The requirements name `confirmed` but do not say who confirms appointments. Which role or roles may confirm?
2. **No-show authority and grace period:** Who marks a patient `no_show`, and how long after the appointment start must the clinic wait?
3. **Completion authority:** Who may mark an appointment `completed`? Is completion limited to the assigned dentist?
4. **Initial status:** Should a successful patient/receptionist booking create a `pending` or `confirmed` appointment?
5. **Schedule edits:** Should an edit be rejected if it conflicts with future appointments, or should the clinic be allowed to explicitly reschedule/cancel affected bookings in the same operation?
6. **Timezone:** What is the clinic timezone, and what daylight-saving policy applies?
7. **Clinical record scope:** Are there required medical-record fields besides diagnosis and prescriptions? The supplied requirements do not explicitly define a procedures field.
8. **Clinic-management authority:** Which roles may create/update specialties, dentist profiles, and dentist schedules?
9. **Seed credentials:** Which secure local mechanism should provide seed account passwords? No credentials should be placed in committed source or `.env.example`.
10. **Restriction reset semantics:** If a new no-show is recorded after an administrator lifts a restriction, should the 14-day restriction restart? Proposed assumption: yes, when a subsequent qualifying no-show causes the threshold to be met again.
11. **Six-hour boundary:** Does “at least 6 hours before” include exactly six hours before the scheduled start? Implemented interpretation: yes.
12. **Git publication:** The local repository has been initialized and baseline committed. No push or publication is authorized without explicit permission.

## 5. Role-permission matrix

This matrix separates required capabilities from areas whose authority is not specified. “Not specified” must not be interpreted as permission.

| Capability | Administrator | Receptionist | Dentist | Patient | Requirement status |
|---|---|---|---|---|---|
| Patient registration | Not specified | Not specified | Not specified | Register self | Patient registration is required; staff registration policy unresolved |
| Login/logout and own roles/permissions response | Authenticated account | Authenticated account | Authenticated account | Authenticated account | JWT and response are required; all roles use the same proposed flow |
| Create custom roles | Required | No | No | No | Explicit |
| Assign/revoke individual permissions | Required | No | No | No | Explicit |
| Manage specialties, dentist profiles, and schedules | Permission-gated access | No by default | No by default | No | Implemented through `manage clinic` |
| Browse specialties and dentists | Public read access | Public read access | Public read access | Required | Public read discovery is an implementation choice |
| Request a dentist's available slots | Public read access | Public read access | Public read access | Required | Public read availability is an implementation choice |
| Book an appointment for self | Allowed for own patient identity only if also a patient | No self-booking unless also a patient | No self-booking unless also a patient | Required | Patient self-booking explicit |
| Book for any patient | Required for restricted-patient exception; general authority otherwise proposed | Required | No | No | Receptionist explicit; administrator for restricted patient explicit |
| Cancel an appointment | Allowed at any time (implementation choice) | Required at any time | No | Own appointment at least 6 hours ahead | Patient/receptionist rules explicit; Administrator authority is an added assumption |
| Mark arrival | Not specified | Required | Not specified | No | Receptionist explicit |
| Confirm appointment | Allowed from `pending` (assumption) | No | No | No | Role authority unspecified; Administrator-only implementation |
| Mark no-show | Allowed after scheduled start (assumption) | No | No | No | Tracking/restriction required; actor unspecified; Administrator-only implementation |
| Mark completed | Only if assigned Dentist, from `arrived` (assumption) | No | Assigned Dentist only | No | Role authority unspecified; assigned-Dentist implementation |
| List/view appointments | All appointments | All appointments | Own appointments only | Own appointments only | Implemented administrative, receptionist, dentist, and patient scope |
| Create/update medical record | No by default | Never | Only for own appointment | No | Dentist rule and receptionist exclusion explicit |
| Read medical record | No automatic access | Never | Own assigned-dentist records | Own record after completed appointment | Receptionist exclusion and patient scope enforced by Policy |
| Remove active booking restriction | Required | No | No | No | Administrator explicit |
| Delete/deactivate main administrator or remove essential privileges | Prohibited for unauthorized actors; protected operation | Prohibited | Prohibited | Prohibited | Protection required; exact privileged recovery process unresolved |

Roles are not interchangeable with permissions. Every endpoint must authorize the action server-side using the assigned permission and, where a particular record is involved, an applicable Laravel Policy. A response containing roles and permissions is not itself an authorization mechanism.

## 6. Database structure

The following is the logical database structure. Concrete field types, indexes, and delete behavior are in the migrations and the detailed [ERD](./ERD.md).

| Entity/table | Proposed purpose and key relationships |
|---|---|
| `users` | Authentication identity, name, unique email, password hash, active state, and protected main-administrator marker. A user may have a patient or dentist profile. Integrates with Spatie roles and permissions. |
| Spatie `roles` | Baseline and administrator-created role records, with guard scoping. |
| Spatie `permissions` | Individual permission records. |
| Spatie `model_has_roles` | Polymorphic user-to-role assignments. |
| Spatie `model_has_permissions` | Polymorphic direct user-to-permission assignments. |
| Spatie `role_has_permissions` | Role-to-permission assignments. |
| `patients` | Patient profile; one-to-one with `users`. Holds patient-specific data and a reference/state for active booking restriction. |
| `dentists` | Dentist profile; one-to-one with `users`. Holds fixed appointment duration. |
| `specialties` | Clinic-managed specialty records. |
| `dentist_specialty` | Many-to-many join: a dentist can have multiple specialties, and a specialty can be assigned to multiple dentists. |
| `dentist_working_schedules` | Dentist's recurring weekday intervals, with one row per interval. Multiple rows for the same dentist and weekday allow split shifts. Each interval has a start and end time and is associated with one dentist. |
| `appointments` | Appointment booking. Belongs to one patient, one dentist, and one selected specialty; stores start/end timestamps and one of the six required statuses. Appointment duration is fixed from the dentist profile at booking time. |
| `patient_booking_restrictions` | Proposed restriction audit history: patient, start/end, lifted time, and administrator responsible for a manual lift. Preserves prior restriction events. |
| `medical_records` | Proposed one-to-one appointment record: diagnosis and prescriptions, with timestamps and responsible dentist reference if needed for audit. No procedures field unless confirmed as a Task 07 requirement. |

### Relationships

- `User` has one `Patient` profile or one `Dentist` profile, depending on role.
- `Dentist` belongs to many `Specialty` records through `dentist_specialty`.
- `Dentist` has many `DentistWorkingSchedule` intervals.
- `Patient` has many `Appointment` records.
- `Dentist` has many `Appointment` records.
- `Specialty` has many `Appointment` records.
- `Appointment` has zero or one `MedicalRecord`.
- `Patient` has many booking-restriction history records.
- Spatie roles and permissions attach to users through package-managed pivots.

### ERD (logical)

```mermaid
erDiagram
    USERS ||--o| PATIENTS : "has patient profile"
    USERS ||--o| DENTISTS : "has dentist profile"
    USERS }o--o{ ROLES : "model_has_roles"
    USERS }o--o{ PERMISSIONS : "model_has_permissions"
    ROLES }o--o{ PERMISSIONS : "role_has_permissions"
    DENTISTS ||--o{ DENTIST_WORKING_SCHEDULES : "works during"
    DENTISTS }o--o{ SPECIALTIES : "dentist_specialty"
    PATIENTS ||--o{ APPOINTMENTS : books
    DENTISTS ||--o{ APPOINTMENTS : attends
    SPECIALTIES ||--o{ APPOINTMENTS : classifies
    APPOINTMENTS ||--o| MEDICAL_RECORDS : has
    PATIENTS ||--o{ PATIENT_BOOKING_RESTRICTIONS : receives
    USERS ||--o{ PATIENT_BOOKING_RESTRICTIONS : "lifts (administrator)"
```

## 7. Business rules

### Authentication and account access

- Patient registration creates a patient account and assigns the Patient role on the server.
- Clients cannot select privileged roles during registration.
- Login returns a JWT bearer token and the authenticated user's current roles and effective permissions.
- Logout invalidates the active token.
- Endpoints require authentication and authorization where applicable.
- Password hashes, tokens, and secrets must never be exposed in API responses or committed files.

### Roles and protected main administrator

- Seed the Administrator, Receptionist, Dentist, and Patient roles.
- Administrators may create custom roles and grant/revoke individual permissions, subject to server-side authorization.
- The main administrator must be identifiable independently of a user-editable value. Proposed identification is a protected `is_main_admin` database marker established by trusted setup/seeding and unavailable to mass assignment or ordinary API edits.
- Unauthorized requests must not delete or deactivate the main administrator or remove essential administrator privileges.
- Secure password changes and legitimate personal-information updates remain permitted.
- The exact recovery process for an accidental loss of the main administrator's access is unresolved.

### Specialties, dentists, and schedules

- A dentist may have one or multiple specialties.
- A dentist has one fixed appointment duration, used to calculate appointment end times and slot increments.
- A weekly schedule consists of one or more intervals per weekday. Overlapping or invalid intervals must be rejected.
- Availability uses the effective schedule for the requested date and excludes conflicting existing appointments.
- Schedule edits do not silently mutate existing appointments. The implementation rejects edits that would leave a future appointment outside the remaining/proposed intervals; no rescheduling operation is implemented.
- Appointment duration cannot change while future non-cancelled appointments exist (implementation assumption).

### Availability and booking

- Patients may browse specialties and dentists and request availability for a specified dentist and date.
- Candidate slots must fit wholly within a working interval and use the dentist's fixed duration.
- Past start times are unavailable.
- A booking must match the dentist, patient, specialty, schedule, and available time.
- Patients can book only for themselves.
- Receptionists can book for any patient.
- Administrators and receptionists can book for patients with an active self-booking restriction; patients cannot self-book during that restriction.
- A valid booking must not overlap any existing booking that blocks the requested interval. Cancelled appointments do not block availability; treatment of `no_show` and completed appointments as blockers must be confirmed.
- Duplicate requests for an occupied interval are rejected.
- The write operation rechecks availability transactionally; a prior availability response is advisory and does not reserve a slot.

### Transaction and concurrency strategy

MySQL/InnoDB is the primary database for concurrency validation. Every booking flow must use the same transaction protocol:

1. Start a transaction.
2. Lock the target dentist row with a locking read (`SELECT ... FOR UPDATE`).
3. Re-read the applicable schedule and query appointments for the requested time range while holding the dentist lock.
4. Reject if the interval is outside the schedule, in the past, restricted for patient self-booking, duplicated, or overlaps a blocking appointment.
5. Insert the appointment and commit.

Competing bookings for the same dentist serialize on the same dentist-row lock. Once the first transaction commits, the waiting transaction reads the committed appointment and detects the overlap, so it returns a conflict rather than creating a second booking. All booking endpoints and any staff booking operation must follow this protocol. A simultaneous-attempt integration test must use two independent database connections/processes against MySQL and assert exactly one booking succeeds.

SQLite may support fast tests for unrelated behavior, but SQLite test results do not prove the MySQL locking guarantee. Database isolation, lock timeout, retry, and deployment settings must be validated in the MySQL environment.

### Cancellation, arrival, and appointment lifecycle

- A patient may cancel only at least six hours before the scheduled appointment; exact six hours qualifies in the implementation.
- A receptionist may cancel at any time.
- Receptionists can mark patient arrival.
- The specification does not identify who confirms, marks no-show, or completes appointments, nor state the initial status or valid transition graph. The implementation conservatively assigns confirmation and no-show to Administrators and completion to the assigned Dentist; these are assumptions, not confirmed Task 07 rules.

### No-show restriction

- Keep each no-show as an appointment with status `no_show`; do not erase or overwrite it when a restriction is lifted.
- Proposed counting rule: when marking an appointment `no_show`, count the patient's no-show appointments with scheduled appointment dates in the rolling 60-day window ending at that appointment's recorded no-show time. If the count is at least two, create or update an active restriction ending 14 days after it is applied.
- The precise window boundary, actor, grace period, and whether a later no-show renews a manually lifted restriction require approval.
- While the active restriction is in effect, deny patient self-booking only. Receptionists and administrators may still create bookings for that patient.
- A manual administrator lift ends the active restriction but preserves all past no-show appointments and restriction audit history.

### Medical records and privacy

- Proposed record fields are diagnosis and prescriptions. Procedures are not included because they are not explicitly required in the supplied Task 07 requirements.
- A dentist may create or update a medical record only when assigned as the dentist for the related appointment.
- A patient may read only their own medical record and only after the appointment is `completed`.
- Receptionists must be denied medical-record access at route/controller authorization and Policy layers. Sensitive fields must never be made accessible through alternate endpoints, search, nested serialization, or unfiltered exports.
- Laravel Policies and permissions enforce access; hiding fields in a response is not sufficient.
- Administrator access to clinical content is unresolved and should follow least privilege until clarified.

## 8. Appointment statuses and lifecycle

All six statuses are required. The transition permissions below are implemented conservative assumptions where Task 07 does not assign an actor.

| Status | Meaning | Explicitly required action/authority | Unresolved or proposed details |
|---|---|---|---|
| `pending` | Awaiting confirmation | New booking starts here (assumption) | Patient self; Receptionist/Administrator books for another patient |
| `confirmed` | Appointment accepted | Administrator may confirm from `pending` (assumption) | No other transition source |
| `arrived` | Patient arrival recorded | Receptionist may mark from `confirmed` | Source status is an assumption |
| `completed` | Appointment has taken place | Assigned Dentist may complete from `arrived` (assumption) | Patient may read own record after completion |
| `cancelled` | Appointment cancelled | Patient cancels own `pending`/`confirmed` booking at least 6 hours ahead; Receptionist/Administrator any time | Patient/Receptionist authority explicit; Administrator cancellation is an additional conservative permission |
| `no_show` | Patient missed appointment | Administrator may mark a `confirmed` appointment after its start (assumption) | No configurable grace period |

The transition service rejects any other actor/status pair and clients cannot mass-assign appointment status. Confirmation, no-show, completion actors, initial state, and several transition edges remain unresolved in the original specification; implemented choices are listed here for review rather than presented as confirmed requirements.

## 9. Proposed HTTP status codes

These are API design proposals, not additional business rules:

| Status | Proposed use |
|---|---|
| `200 OK` | Successful read, update, cancellation, or other action returning a representation |
| `201 Created` | Successful registration or resource creation |
| `204 No Content` | Successful logout or deletion with no response body |
| `400 Bad Request` | Malformed request where validation cannot produce a field-specific response |
| `401 Unauthorized` | Missing, invalid, expired, or revoked authentication token |
| `403 Forbidden` | Authenticated actor lacks permission or policy authorization |
| `404 Not Found` | Resource does not exist or is intentionally concealed by an access policy |
| `409 Conflict` | Slot already booked, overlapping appointment, or an invalid state transition |
| `422 Unprocessable Content` | Valid JSON with validation or business-rule errors |
| `429 Too Many Requests` | Rate limit exceeded |
| `500 Internal Server Error` | Unexpected server error; response must not expose stack traces or sensitive details |

## 10. JSON error-response examples

Response envelope shape is proposed and should be used consistently. Do not return credentials, tokens, SQL, stack traces, or sensitive medical details in errors.

### Validation error — `422`

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "appointment_at": [
      "The appointment time must be in the future."
    ]
  }
}
```

### Unauthenticated — `401`

```json
{
  "message": "Unauthenticated."
}
```

### Forbidden — `403`

```json
{
  "message": "You are not authorized to perform this action."
}
```

### Booking conflict — `409`

```json
{
  "message": "The selected appointment slot is no longer available.",
  "code": "appointment_slot_conflict"
}
```

### Active self-booking restriction — `422` (proposed)

```json
{
  "message": "Self-booking is temporarily unavailable.",
  "code": "patient_booking_restricted",
  "restriction_ends_at": "2030-01-15T12:00:00Z"
}
```

Whether to disclose the restriction end time to the patient is a privacy/API-product decision to confirm.

## 11. Required deliverables and verification plan

| Deliverable or verification | Delivered content or current verification |
|---|---|
| Analysis document | Root `analysis.md`, updated with implementation outcomes and unresolved questions |
| Design-decisions document | `design-decisions.md`; selected decisions, package rationale, and limitations |
| ERD | `ERD.md`; Mermaid entity/relationship diagram and relationship explanation |
| README/setup | `README.md`; requirements, setup, safe environment configuration, migrations, seeding, tests, API use |
| Seeders | Administrator, receptionist, two dentists, three patients, and one restricted patient; passwords from local environment |
| `.env.example` | Safe placeholders only; no real credentials |
| Postman collection | `postman/` collection/environment with Authentication, Users, Roles and Permissions, Specialties, Dentists, Working Schedules, Availability, Appointments, Medical Records |
| Feature tests | Tests cover authentication, authorization, privacy, booking conflicts, appointment rules, and restriction behavior; see README for validation status |
| Concurrency verification | README documents a two-request MySQL/InnoDB procedure; not executed because local MariaDB was unavailable |
| Git history | Local repository initialized; reviewed baseline commit exists; do not publish/push without permission |

## 12. Git and implementation sequencing proposal

The workspace has been initialized locally and a reviewed baseline commit exists. Do not commit `.env`, secrets, generated dependencies, or unrelated/unreviewed local content. Do not publish or push without instruction.

Proposed coherent commit sequence:

1. `chore: establish reviewed project baseline`
2. `docs: add approved Task 07 analysis and design`
3. `feat: add clinic schema and seed data`
4. `feat: add JWT authentication and permissions`
5. `feat: add specialties and dentist schedules`
6. `feat: add availability and transactional booking`
7. `feat: add appointment lifecycle and no-show restrictions`
8. `feat: add policy-protected medical records`
9. `test: add API coverage and Postman collection`

Each milestone must be tested before committing. Commits must include the repository-required co-author trailer unless the user explicitly opts out.

## 13. Requirement coverage checklist

| Task 07 requirement | Analysis coverage |
|---|---|
| Administrator, Receptionist, Dentist, Patient roles | Sections 4.1, 5 |
| Spatie Laravel Permission | Sections 3, 4.1, 5 |
| Administrator creates custom roles | Sections 4.1, 5 |
| Grant/revoke individual permissions | Sections 4.1, 5 |
| Protect main administrator from deletion/modification | Sections 4.1, 4.2, 5, 7 |
| Patient registration | Sections 4.1, 7 |
| JWT login/logout | Sections 3, 4.1, 7 |
| Return authenticated user's roles and permissions | Sections 4.1, 7 |
| Evaluate JWT package for Laravel 13/PHP 8.5 | Sections 3, 4.1 |
| Manage dental specialties | Sections 4.1, 5, 6, 7 |
| Dentist has one or multiple specialties | Sections 4.1, 6, 7 |
| Manage dentists and weekly schedules | Sections 4.1, 6, 7 |
| Fixed appointment duration per dentist | Sections 4.1, 6, 7 |
| Patient explores specialties and dentists | Sections 4.1, 7 |
| Request availability for dentist/date | Sections 4.1, 7 |
| Availability uses schedule and existing appointments | Sections 4.1, 7 |
| Patient books for self; receptionist books for any patient | Sections 4.1, 5, 7 |
| Prevent past, overlapping, duplicate bookings | Sections 4.1, 7, 8 |
| Transactions and appropriate locking | Sections 4.1, 4.2, 7 |
| Patient cancellation at least six hours ahead | Sections 4.1, 7, 8 |
| Receptionist cancellation at any time | Sections 4.1, 7, 8 |
| Receptionist marks arrivals | Sections 4.1, 5, 7, 8 |
| Dentist sees only own appointments | Sections 4.1, 5 |
| Track no-shows | Sections 4.1, 6, 7 |
| Two no-shows within 60 days => 14-day self-booking restriction | Sections 4.1, 4.2, 7 |
| Receptionist/admin can book restricted patients | Sections 4.1, 5, 7 |
| Administrator manually removes restriction | Sections 4.1, 6, 7 |
| Dentist writes records only for own appointments | Sections 4.1, 6, 7 |
| Receptionist cannot access medical records | Sections 4.1, 5, 7 |
| Patient reads own record after completion | Sections 4.1, 5, 7 |
| Use Laravel Policies and proper authorization | Sections 3, 4.1, 5, 7 |
| Six required appointment statuses | Sections 4.1, 8 |
| Valid transitions and role permissions documented without inventing authority | Sections 5, 8 |
| Complete database ERD and relationships | Section 6 |
| Analysis document | This document |
| Design-decisions document | Section 11 |
| README/setup instructions | Section 11 |
| Required seeded accounts, including restricted patient | Sections 4.1, 4.2, 11 |
| Postman collection with required folders | Section 11 |
| Feature tests for authentication, permissions, privacy, conflicts, appointment rules | Sections 4.1, 11 |
| Clear Git commits | Sections 4.1, 12 |
| Updated `.env.example`, no real credentials | Sections 4.1, 4.2, 11 |
| Backend REST API only; no frontend | Sections 1, 4.1 |
| Do not invent requirements | Sections 1, 4.2, 4.3, 5, 8 |

