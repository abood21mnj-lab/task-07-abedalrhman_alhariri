# Dental Clinic API Entity Relationship Diagram

The diagram reflects the implemented logical schema. Spatie role/permission pivots are polymorphic user assignments; other foreign keys are relational and constrained.

```mermaid
erDiagram
    USERS {
        bigint id PK
        string name
        string email UK
        string password
        boolean is_active
        boolean is_main_admin
        timestamp created_at
        timestamp updated_at
    }

    PATIENTS {
        bigint id PK
        bigint user_id FK,UK
        timestamp created_at
        timestamp updated_at
    }

    DENTISTS {
        bigint id PK
        bigint user_id FK,UK
        smallint appointment_duration_minutes
        timestamp created_at
        timestamp updated_at
    }

    SPECIALTIES {
        bigint id PK
        string name UK
        string description
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }

    DENTIST_SPECIALTY {
        bigint dentist_id PK,FK
        bigint specialty_id PK,FK
        timestamp created_at
        timestamp updated_at
    }

    DENTIST_WORKING_SCHEDULES {
        bigint id PK
        bigint dentist_id FK
        tinyint weekday
        time starts_at
        time ends_at
        timestamp created_at
        timestamp updated_at
    }

    APPOINTMENTS {
        bigint id PK
        bigint patient_id FK
        bigint dentist_id FK
        bigint specialty_id FK
        bigint booked_by FK
        datetime starts_at
        datetime ends_at
        string status
        datetime arrived_at
        timestamp created_at
        timestamp updated_at
    }

    PATIENT_BOOKING_RESTRICTIONS {
        bigint id PK
        bigint patient_id FK
        bigint lifted_by FK
        datetime starts_at
        datetime ends_at
        datetime lifted_at
        timestamp created_at
        timestamp updated_at
    }

    MEDICAL_RECORDS {
        bigint id PK
        bigint appointment_id FK,UK
        bigint dentist_id FK
        text diagnosis
        text prescriptions
        timestamp created_at
        timestamp updated_at
    }

    ROLES {
        bigint id PK
        string name
        string guard_name
    }

    PERMISSIONS {
        bigint id PK
        string name
        string guard_name
    }

    MODEL_HAS_ROLES {
        bigint role_id FK
        string model_type
        bigint model_id
    }

    MODEL_HAS_PERMISSIONS {
        bigint permission_id FK
        string model_type
        bigint model_id
    }

    ROLE_HAS_PERMISSIONS {
        bigint permission_id PK,FK
        bigint role_id PK,FK
    }

    USERS ||--o| PATIENTS : "patient profile"
    USERS ||--o| DENTISTS : "dentist profile"
    DENTISTS ||--o{ DENTIST_WORKING_SCHEDULES : schedules
    DENTISTS ||--o{ DENTIST_SPECIALTY : assigned
    SPECIALTIES ||--o{ DENTIST_SPECIALTY : categorized
    PATIENTS ||--o{ APPOINTMENTS : books
    DENTISTS ||--o{ APPOINTMENTS : treats
    SPECIALTIES ||--o{ APPOINTMENTS : classifies
    USERS o|--o{ APPOINTMENTS : "booked by"
    APPOINTMENTS ||--o| MEDICAL_RECORDS : documents
    DENTISTS ||--o{ MEDICAL_RECORDS : authors
    PATIENTS ||--o{ PATIENT_BOOKING_RESTRICTIONS : restricted
    USERS o|--o{ PATIENT_BOOKING_RESTRICTIONS : "lifts"
    USERS ||--o{ MODEL_HAS_ROLES : assigned
    ROLES ||--o{ MODEL_HAS_ROLES : has
    USERS ||--o{ MODEL_HAS_PERMISSIONS : directly_granted
    PERMISSIONS ||--o{ MODEL_HAS_PERMISSIONS : assigned
    ROLES ||--o{ ROLE_HAS_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_HAS_PERMISSIONS : included
```

### Relationship and deletion notes

- Patient and dentist profiles are one-to-one with users and cascade when a user is deleted; API deletion blocks users whose profiles have appointments.
- Appointment patient, dentist, and specialty references restrict deletion to preserve booking history.
- Booking audit references use `SET NULL` if the corresponding user is deleted.
- Appointment-to-medical-record is one-to-one. Appointments with medical records cannot be deleted.
- Booking restrictions and no-show appointments are retained as history; manual lift updates `lifted_at` and `lifted_by`.
- Dentist working intervals are separate rows, so multiple intervals can exist on the same weekday.
- Spatie `model_has_roles` and `model_has_permissions` use polymorphic model references; package-managed pivots cascade when the role or permission is deleted.
