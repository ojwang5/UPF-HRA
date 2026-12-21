# Database Schema — UPF Human Resource Management System

**Engine:** MySQL / MariaDB (InnoDB, `utf8mb4_unicode_ci`, foreign keys enforced)
**Database:** `hras` by default (configurable through `DB_*` in `includes/config.php` / `config.local.php`)
**Schema source of truth:** `includes/db.php` — one final MySQL DDL list in `schema_statements()`
**Current schema version:** 26 (tracked in `schema_migrations`)
**Legacy data:** `data/mdd.sqlite` was converted to the importable MySQL dump `data/mdd.sql`; regenerate it with `php tools/export_sqlite_to_sql.php` (see `XAMPP_SETUP.md`)

---

## 1. Conventions

| Convention | Meaning |
|---|---|
| `id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY` | Surrogate integer primary key |
| `VARCHAR(10)` dates | `YYYY-MM-DD` date-only values |
| `DATETIME` timestamps | `YYYY-MM-DD HH:MM:SS` (PHP writes `date('Y-m-d H:i:s')`; MySQL writes `NOW()`) |
| `TINYINT(1)` booleans | `0` / `1` (e.g. `active`, `auto_status`, `expiry_notified`) |
| `ON DELETE CASCADE` | Child rows are deleted with the parent (used for all employee-owned records and report actions) |
| `ON DELETE NO ACTION` (default) | FK enforced; deleting a referenced parent fails (InnoDB default) |
| **No FK declared** | Relationship exists only at the application level (logical/orphan-prone) — flagged below as *logical* |

### Enumerated values (enforced by `CHECK` where marked ✅)

| Column | Values | CHECK? |
|---|---|---|
| `employees.gender` | `M`, `F` | ✅ |
| `daily_status.status` | `present`, `awol`, `leave`, `sick`, `wounded`, `suspended`, `disciplinary`, `on_duty`, `on_course`, `deserted`, `special_assignment`, `undeployed`, `death`, `retired`, `missing` | ✅ |
| `transfers.transfer_scope` | `hierarchy`, `directorate` | ✅ |
| `transfers.status` | `pending`, `approved`, `rejected`, `executed`, `cancelled` | ✅ |
| `transfers.report_status` | `pending`, `reported` | ✅ |
| `special_assignments.status` | `active`, `completed`, `cancelled` | ✅ |
| `on_courses.status` | `pending`, `ongoing`, `halted`, `completed` | ✅ |
| `discipline_cases.case_type` | `suspension`, `disciplinary` | ✅ |
| `discipline_cases.status` | `open`, `closed`, `reinstated` | ✅ |
| `undeployments.status` | `active`, `redeployed` | ✅ |
| `users.role` | `superadmin`, `regional_commander`, `directorate_commander`, `division_commander`, `station_commander`, `unit_commander`, `post_commander`, `officer` | ❌ app-level (`includes/auth.php`) |
| `reports.status` | `submitted`, `reverted`, `pending_superadmin`, `pending_commander`, `approved`, `rejected` | ❌ app-level |
| `reports.scope_level` / `current_level` | `post`, `station`, `division`, `region`, `directorate`, `unit`, `hq` | ❌ app-level |
| `leave_requests.status` | `pending`, `approved`, `rejected` | ❌ app-level |
| `notifications.audience` | `all`, `user`, `role`, `region`, `directorate` | ❌ app-level |
| `notifications.kind` | `info`, `report`, `leave`, `transfer`, `course`, … | ❌ app-level |
| `communications.channel` | `email`, `sms` | ❌ app-level |
| `communications.status` | `pending`, `sending`, `sent`, `failed` | ❌ app-level |

---

## 2. Entity Relationship Diagram

```mermaid
erDiagram
    regions ||--o{ divisions : "region_id"
    divisions ||--o{ stations : "division_id"
    stations ||--o{ posts : "station_id"

    directorates ||--o{ units : "directorate_id"

    regions ||--o{ employees : "region_id"
    divisions ||--o{ employees : "division_id"
    stations ||--o{ employees : "station_id"
    posts ||--o{ employees : "post_id"

    regions ||--o{ users : "region_id (logical)"
    divisions ||--o{ users : "division_id (logical)"
    stations ||--o{ users : "station_id (logical)"
    posts ||--o{ users : "post_id (logical)"
    directorates ||--o{ users : "directorate_id"
    units ||--o{ users : "unit_id"

    employees ||--o{ daily_status : "employee_id (CASCADE)"
    employees ||--o{ leave_requests : "employee_id (CASCADE)"
    employees ||--o{ leave_adjustments : "employee_id (CASCADE)"
    employees ||--o{ special_assignments : "employee_id (CASCADE)"
    employees ||--o{ on_courses : "employee_id (CASCADE)"
    employees ||--o{ discipline_cases : "employee_id (CASCADE)"
    employees ||--o{ undeployments : "employee_id (CASCADE)"
    employees ||--o{ transfers : "employee_id (CASCADE)"

    users ||--o{ reports : "generated_by"
    users ||--o{ reports : "reviewed_by"
    posts ||--o{ reports : "post_id"
    stations ||--o{ reports : "station_id"
    divisions ||--o{ reports : "division_id"
    regions ||--o{ reports : "region_id"
    directorates ||--o{ reports : "directorate_id"
    units ||--o{ reports : "unit_id"
    reports ||--o{ report_actions : "report_id (CASCADE)"

    users ||--o{ leave_requests : "submitted_by"
    users ||--o{ leave_requests : "reviewed_by"
    directorates ||--o{ leave_requests : "directorate_id"
    units ||--o{ leave_requests : "unit_id"

    transfers }o--|| regions : "to_region_id"
    transfers }o--|| divisions : "to_division_id"
    transfers }o--|| stations : "to_station_id"
    transfers }o--|| posts : "to_post_id"
    transfers }o--|| directorates : "from/to_directorate_id"
    transfers }o--|| units : "from/to_unit_id"
    users ||--o{ transfers : "requested_by / reviewed_by / executed_by / reported_by"

    notifications }o--|| users : "target_user_id / created_by"
    notifications }o--|| regions : "target_region_id"
    notifications }o--|| directorates : "target_directorate_id"
    notifications ||--o{ notification_reads : "notification_id (CASCADE)"
    users ||--o{ notification_reads : "user_id (logical)"

    users ||--o{ communications : "sender_id"
    users ||--o{ activity_log : "user_id"
    users ||--o{ courses : "created_by"
    users ||--o{ training_schools : "created_by"
```

---

## 3. Tables

### 3.1 Geographic / organizational hierarchy (legacy chain)

#### `regions`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| name | TEXT | NOT NULL, UNIQUE |
| code | TEXT | NOT NULL, UNIQUE |
| location | TEXT | |

#### `divisions`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| region_id | INT | NOT NULL, FK → `regions.id` |
| name | TEXT | NOT NULL |
| code | TEXT | NOT NULL, UNIQUE |

#### `stations`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| division_id | INT | NOT NULL, FK → `divisions.id` |
| name | TEXT | NOT NULL |
| code | TEXT | NOT NULL, UNIQUE |

#### `posts`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| station_id | INT | NOT NULL, FK → `stations.id` |
| name | TEXT | NOT NULL |
| code | TEXT | NOT NULL, UNIQUE |

> Chain: `regions 1—* divisions 1—* stations 1—* posts` (strict 4-level cascade tree).

### 3.2 Functional organization (directorate / unit)

#### `directorates`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| name | TEXT | NOT NULL, UNIQUE |
| code | TEXT | NOT NULL, UNIQUE |
| description | TEXT | |
| active | INT | NOT NULL DEFAULT 1 |

#### `units`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| directorate_id | INT | NOT NULL, FK → `directorates.id` |
| name | TEXT | NOT NULL |
| code | TEXT | NOT NULL, UNIQUE |
| description | TEXT | |
| active | INT | NOT NULL DEFAULT 1 |

> Note: uniqueness of `units (directorate_id, name)` is **not** enforced at DB level (only global `code` is UNIQUE).

### 3.3 Identity & access

#### `users`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| username | TEXT | NOT NULL, UNIQUE |
| password_hash | TEXT | NOT NULL (bcrypt) |
| full_name | TEXT | NOT NULL |
| role | TEXT | NOT NULL (see enum) |
| region_id | INT | *logical* — no FK constraint |
| division_id | INT | *logical* — no FK constraint |
| station_id | INT | *logical* — no FK constraint |
| post_id | INT | *logical* — no FK constraint |
| email | TEXT | (v5) |
| phone | TEXT | (v5) |
| directorate_id | INT | FK → `directorates.id` (v10) |
| unit_id | INT | FK → `units.id` (v12) |

> The four hierarchy scope columns define the user's **visibility scope** (`includes/auth.php` scope predicates). They are *logical* relationships only — the v2 migration recreated the table without `REFERENCES`.

### 3.4 Personnel

#### `employees`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| service_no | TEXT | NOT NULL, UNIQUE |
| full_name | TEXT | NOT NULL |
| gender | TEXT | NOT NULL, CHECK (`M`,`F`) |
| rank | TEXT | NOT NULL |
| region_id | INT | FK → `regions.id` |
| division_id | INT | FK → `divisions.id` |
| station_id | INT | FK → `stations.id` |
| post_id | INT | FK → `posts.id` |
| phone | TEXT | |
| active | INT | NOT NULL DEFAULT 1 |
| email | TEXT | (v3) |
| directorate | TEXT | (v3) — **free text**, not FK |
| unit | TEXT | (v3) — **free text**, not FK |
| photo_path | TEXT | (v4) |
| annual_leave_days | INT | NOT NULL DEFAULT 30 (v9) |

> Denormalized placement: `employees.directorate` / `employees.unit` duplicate the directorate/unit names as text and can drift from `directorates`/`units`.

#### `daily_status`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| date | TEXT | NOT NULL |
| status | TEXT | NOT NULL, CHECK (15 values) |
| notes | TEXT | |
| recorded_by | INT | FK → `users.id` |
| auto_status | INT | NOT NULL DEFAULT 0 |
| — | — | **UNIQUE (employee_id, date)** |

**Index:** `idx_daily_status_date ON daily_status(date)`

### 3.5 Report workflow

#### `reports`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| post_id | INT | FK → `posts.id` |
| station_id | INT | FK → `stations.id` |
| division_id | INT | FK → `divisions.id` |
| region_id | INT | FK → `regions.id` |
| scope_level | TEXT | NOT NULL DEFAULT `'post'` |
| date | TEXT | NOT NULL |
| generated_by | INT | FK → `users.id` |
| generated_at | TEXT | NOT NULL |
| summary_json | TEXT | NOT NULL (serialized payload) |
| status | TEXT | NOT NULL DEFAULT `'approved'` |
| reviewed_by | INT | FK → `users.id` |
| reviewed_at | TEXT | |
| review_notes | TEXT | |
| current_level | TEXT | (v11) — where the report awaits review |
| revision | INT | NOT NULL DEFAULT 0 (v11) |
| directorate_id | INT | FK → `directorates.id` (v12) |
| unit_id | INT | FK → `units.id` (v12) |

> Scope columns are populated according to `scope_level` (only the relevant level is set; others are NULL). Level chain: `post → station → division → region → hq` (or `directorate → unit` for functional commands).

#### `report_actions`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| report_id | INT | NOT NULL, FK → `reports.id` **ON DELETE CASCADE** |
| action | TEXT | NOT NULL (submit / forward / approve / reject / revert …) |
| from_level | TEXT | |
| to_level | TEXT | |
| user_id | INT | FK → `users.id` |
| notes | TEXT | |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |

**Index:** `idx_report_actions_report ON report_actions(report_id)`

### 3.6 Leave management

#### `leave_requests`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| post_id | INT | FK → `posts.id` |
| station_id | INT | FK → `stations.id` |
| division_id | INT | FK → `divisions.id` |
| region_id | INT | FK → `regions.id` |
| leave_type | TEXT | NOT NULL DEFAULT `'Annual'` |
| start_date | TEXT | NOT NULL |
| end_date | TEXT | NOT NULL |
| reason | TEXT | NOT NULL |
| status | TEXT | NOT NULL DEFAULT `'pending'` |
| submitted_by | INT | FK → `users.id` |
| submitted_at | TEXT | NOT NULL |
| reviewed_by | INT | FK → `users.id` |
| reviewed_at | TEXT | |
| review_notes | TEXT | |
| destination | TEXT | (v11) |
| expiry_notified | INT | NOT NULL DEFAULT 0 (v11) |
| directorate_id | INT | FK → `directorates.id` (v12) |
| unit_id | INT | FK → `units.id` (v12) |

#### `leave_sms_log`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| leave_request_id | INT | FK → `leave_requests.id` **ON DELETE CASCADE** |
| employee_id | INT | FK → `employees.id` **ON DELETE CASCADE** |
| phone | TEXT | Personnel phone number used for the attempt |
| status | TEXT | NOT NULL (`approved` or `rejected`) |
| event_type | TEXT | NOT NULL DEFAULT `'leave'` (`leave` or `extension`) |
| event_id | INT | Extension ID for extension notifications (v19); NULL for leave decisions |
| message | TEXT | NOT NULL |
| provider | TEXT | SMS provider used |
| response | TEXT | Provider result or failure reason |
| provider_ref | TEXT | Provider message ID (v18) |
| provider_status | TEXT | Provider delivery status (v18) |
| failure_code | INT | Numeric provider failure code (v20); e.g. `32` for handset failure |
| failure_reason | TEXT | Human-readable failure reason and recommended action (v20) |
| retry_count | INT | NOT NULL DEFAULT `0`; automatic retry attempts (v20) |
| last_retry_at | TEXT | Timestamp of the last automatic/manual retry decision (v20) |
| sent_at | TEXT | NOT NULL |

**Indexes:** `idx_leave_sms_request`, `idx_leave_sms_employee` (v17); `idx_leave_sms_event` on `(event_type, event_id)` (v19); `idx_leave_sms_retry` on `(failure_code, retry_count, response)` (v20)

#### `leave_adjustments`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| days | INT | NOT NULL (+ credit / − deduct) |
| reason | TEXT | NOT NULL |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |

> Entitlement balance = `employees.annual_leave_days` + Σ `leave_adjustments.days` (− approved leave days). Computed at query time, not stored.

### 3.7 Personnel movements & assignments

#### `transfers`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| transfer_scope | TEXT | NOT NULL DEFAULT `'hierarchy'`, CHECK (`hierarchy`,`directorate`) |
| from_region_id | INT | *logical snapshot* — no FK |
| from_division_id | INT | *logical snapshot* — no FK |
| from_station_id | INT | *logical snapshot* — no FK |
| from_post_id | INT | *logical snapshot* — no FK |
| to_region_id | INT | FK → `regions.id` |
| to_division_id | INT | FK → `divisions.id` |
| to_station_id | INT | FK → `stations.id` |
| to_post_id | INT | FK → `posts.id` |
| from_directorate_id | INT | FK → `directorates.id` |
| from_unit_id | INT | FK → `units.id` |
| to_directorate_id | INT | FK → `directorates.id` |
| to_unit_id | INT | FK → `units.id` |
| reason | TEXT | Fixed values on new requests: `Normal`, `Reversion`, `Upgrade`, `Investigation` (app-level) |
| responsibility_id | INT | NULL, FK → `responsibilities.id` (v24) |
| transfer_date | TEXT | NOT NULL |
| effective_date | TEXT | NOT NULL |
| status | TEXT | NOT NULL DEFAULT `'pending'`, CHECK (5 values) |
| requested_by | INT | FK → `users.id` |
| requested_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |
| reviewed_by | INT | FK → `users.id` |
| reviewed_at | TEXT | |
| review_notes | TEXT | |
| executed_by | INT | FK → `users.id` |
| executed_at | TEXT | |
| report_status | TEXT | NOT NULL DEFAULT `'pending'`, CHECK (`pending`,`reported`) (v10) |
| reported_by | INT | FK → `users.id` (v10) |
| reported_at | TEXT | (v10) |
| report_notes | TEXT | (v10) |

> `from_*` hierarchy columns are historical snapshots (no FK) so past transfers survive hierarchy edits.

#### `responsibilities`
Super-Admin-maintained master data selected on new transfers.

| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| name | VARCHAR(191) | NOT NULL, UNIQUE |
| description | TEXT | |
| active | TINYINT(1) | NOT NULL DEFAULT 1 |
| created_by | INT | NULL, FK → `users.id` |
| created_at | DATETIME | NOT NULL DEFAULT `CURRENT_TIMESTAMP` |
| updated_at | DATETIME | |

> A responsibility referenced by any transfer cannot be deleted; deactivate it instead. New installations seed General Duty, Investigator, Station Duty Officer, Operations, Administration and Other.

#### `special_assignments`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| title | TEXT | NOT NULL |
| nature | TEXT | |
| place | TEXT | |
| start_date | TEXT | NOT NULL |
| end_date | TEXT | |
| status | TEXT | NOT NULL DEFAULT `'active'`, CHECK (`active`,`completed`,`cancelled`) |
| notes | TEXT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |
| ended_at | TEXT | |
| end_remarks | TEXT | |

#### `undeployments`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| reason | TEXT | NOT NULL |
| start_date | TEXT | NOT NULL |
| end_date | TEXT | |
| status | TEXT | NOT NULL DEFAULT `'active'`, CHECK (`active`,`redeployed`) |
| notes | TEXT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |
| redeployed_at | TEXT | |

### 3.8 Training

#### `courses` (registry)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| name | TEXT | NOT NULL, UNIQUE |
| nature | TEXT | NOT NULL DEFAULT `'Professional'` |
| duration_days | INT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |

#### `training_schools` (registry)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| name | TEXT | NOT NULL, UNIQUE |
| place | TEXT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |

#### `on_courses` (enrolments)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| course_name | TEXT | NOT NULL — **free text**, not FK to `courses` |
| course_nature | TEXT | Course type; NOT NULL DEFAULT `'Professional'` |
| school | TEXT | — **free text**, not FK to `training_schools` |
| place | TEXT | |
| intake | TEXT | Course intake / cohort; required and non-blank for new records (v22 trigger) |
| start_date | TEXT | NOT NULL |
| end_date | TEXT | NOT NULL |
| duration_days | INT | |
| sponsor | TEXT | |
| status | TEXT | NOT NULL DEFAULT `'pending'`, CHECK (`pending`,`ongoing`,`halted`,`completed`) |
| notes | TEXT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |
| completed_at | TEXT | |

> `on_courses.course_name` / `school` are *logical* references to the `courses` / `training_schools` registries.

#### `course_records` (course-level registry, v26)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| code | VARCHAR(64) | UNIQUE — generated `CR<year><id>` when blank |
| course_id | INT UNSIGNED | FK → `courses.id` |
| course_name | TEXT | NOT NULL — snapshot of course name |
| course_nature | TEXT | NOT NULL DEFAULT `'Professional'` |
| school_id | INT UNSIGNED | FK → `training_schools.id` |
| school | TEXT | NOT NULL — snapshot of school name |
| place | TEXT | |
| intake | TEXT | NOT NULL — intake / cohort |
| directorate_id | INT UNSIGNED | FK → `directorates.id` |
| directorate | TEXT | Snapshot of directorate name |
| start_date / end_date | TEXT | NOT NULL, `YYYY-MM-DD` |
| duration_days | INT | |
| sponsor, status, notes | TEXT | status CHECK (`pending`,`ongoing`,`halted`,`completed`) |
| created_by / updated_by | INT UNSIGNED | FK → `users.id` |
| created_at / updated_at | DATETIME | Defaults `CURRENT_TIMESTAMP` |

#### `course_record_units` (v26)
| Column | Type | Constraints |
|---|---|---|
| course_record_id | INT UNSIGNED | PK part, FK → `course_records.id` **ON DELETE CASCADE** |
| unit_id | INT UNSIGNED | FK → `units.id` (nullable for unregistered units) |
| unit_name | TEXT | NOT NULL — PK part, snapshot name |

#### `training_school_staff` (management bodies, v26)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| school_id | INT UNSIGNED | NOT NULL, FK → `training_schools.id` **ON DELETE CASCADE** |
| role | TEXT | NOT NULL, CHECK (`commandant`,`chief_instructor`,`course_coordinator`,`admin`,`school_accountant`,`trainer`,`other`) |
| employee_id | INT UNSIGNED | FK → `employees.id` **ON DELETE SET NULL** |
| name, rank, phone, email | TEXT | Snapshot / contact details |
| start_date / end_date | TEXT | Effective period; blank date means open-ended |
| active | TINYINT | DEFAULT `1` |
| created_by / created_at | INT / DATETIME | FK → `users.id` |

#### `course_record_management` (immutable intake snapshot, v26)
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| course_record_id | INT UNSIGNED | NOT NULL, FK → `course_records.id` **ON DELETE CASCADE** |
| school_id | INT UNSIGNED | Registry school at capture time |
| role, name, rank, position | TEXT | Management role and person as captured |
| start_date / end_date | TEXT | Effective dates copied from the roster |
| captured_at | DATETIME | DEFAULT `CURRENT_TIMESTAMP` |

> Creating or editing a course record copies the school management team in post on the intake start date into `course_record_management`. Later roster edits never change an existing intake snapshot. `on_courses.course_record_id` links officer enrolments to the matching course-level record.

### 3.9 Discipline

#### `discipline_cases`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| employee_id | INT | NOT NULL, FK → `employees.id` **ON DELETE CASCADE** |
| case_type | TEXT | NOT NULL, CHECK (`suspension`,`disciplinary`) |
| case_ref | TEXT | |
| offence | TEXT | NOT NULL |
| start_date | TEXT | NOT NULL |
| end_date | TEXT | |
| status | TEXT | NOT NULL DEFAULT `'open'`, CHECK (`open`,`closed`,`reinstated`) |
| outcome | TEXT | |
| notes | TEXT | |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | DEFAULT `CURRENT_TIMESTAMP` |
| closed_at | TEXT | |

### 3.10 Notifications

#### `notifications`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| title | TEXT | NOT NULL |
| message | TEXT | NOT NULL |
| link | TEXT | |
| kind | TEXT | NOT NULL DEFAULT `'info'` |
| audience | TEXT | NOT NULL (`all`/`user`/`role`/`region`/`directorate`) |
| target_user_id | INT | FK → `users.id` (when audience=`user`) |
| target_role | TEXT | (when audience=`role`) |
| target_region_id | INT | FK → `regions.id` (when audience=`region`) |
| created_by | INT | FK → `users.id` |
| created_at | TEXT | NOT NULL |
| target_directorate_id | INT | FK → `directorates.id` (v10, when audience=`directorate`) |

#### `notification_reads` (composite PK)
| Column | Type | Constraints |
|---|---|---|
| notification_id | INT | NOT NULL, part of PK, FK → `notifications.id` **ON DELETE CASCADE** |
| user_id | INT | NOT NULL, part of PK — *logical* (no FK) |
| read_at | TEXT | NOT NULL |

---

### 3.11 Messaging, audit & configuration

#### `communications`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| subject | TEXT | NOT NULL |
| body | TEXT | NOT NULL |
| sender_id | INT | FK → `users.id` |
| recipient_type | TEXT | NOT NULL DEFAULT `'all'` (polymorphic: `all`,`user`,`role`,`region`,`directorate`,…) |
| recipient_id | INT | *logical* target id (polymorphic — no FK) |
| recipient_label | TEXT | snapshot of target label |
| channel | TEXT | NOT NULL DEFAULT `'email'` |
| sent_at | TEXT | NOT NULL |
| status | TEXT | NOT NULL DEFAULT `'pending'` |
| total_recipients | INT | DEFAULT 0 |
| delivered | INT | DEFAULT 0 |
| failed | INT | DEFAULT 0 |
| error_log | TEXT | |

#### `activity_log`
| Column | Type | Constraints |
|---|---|---|
| id | INT UNSIGNED | PK AUTO_INCREMENT |
| user_id | INT | FK → `users.id` |
| user_name | TEXT | denormalized snapshot |
| action | TEXT | NOT NULL |
| entity_type | TEXT | *logical* (polymorphic) |
| entity_id | INT | *logical* (polymorphic — no FK) |
| entity_label | TEXT | |
| details | TEXT | |
| ip_address | TEXT | |
| created_at | TEXT | NOT NULL DEFAULT `CURRENT_TIMESTAMP` |

#### `settings`
| Column | Type | Constraints |
|---|---|---|
| key | TEXT | PK |
| value | TEXT | |

Known keys: `smtp_host`, `smtp_port`, `smtp_user`, `smtp_pass`, `smtp_from_email`, `smtp_from_name`, `smtp_encryption`, `sms_provider`, `sms_api_key`, `sms_api_secret`, `sms_sender_id`, `report_submission_mode`.

---

## 4. Complete foreign-key list

### 4.1 Enforced FKs (declared in the live schema)

| Child table | Column | Parent table | On delete |
|---|---|---|---|
| divisions | region_id | regions | NO ACTION |
| stations | division_id | divisions | NO ACTION |
| posts | station_id | stations | NO ACTION |
| units | directorate_id | directorates | NO ACTION |
| employees | region_id | regions | NO ACTION |
| employees | division_id | divisions | NO ACTION |
| employees | station_id | stations | NO ACTION |
| employees | post_id | posts | NO ACTION |
| users | directorate_id | directorates | NO ACTION |
| users | unit_id | units | NO ACTION |
| daily_status | employee_id | employees | **CASCADE** |
| daily_status | recorded_by | users | NO ACTION |
| leave_requests | employee_id | employees | **CASCADE** |
| leave_requests | post_id / station_id / division_id / region_id | posts / stations / divisions / regions | NO ACTION |
| leave_requests | directorate_id / unit_id | directorates / units | NO ACTION |
| leave_requests | submitted_by / reviewed_by | users | NO ACTION |
| leave_adjustments | employee_id | employees | **CASCADE** |
| leave_adjustments | created_by | users | NO ACTION |
| reports | post_id / station_id / division_id / region_id | posts / stations / divisions / regions | NO ACTION |
| reports | directorate_id / unit_id | directorates / units | NO ACTION |
| reports | generated_by / reviewed_by | users | NO ACTION |
| report_actions | report_id | reports | **CASCADE** |
| report_actions | user_id | users | NO ACTION |
| transfers | employee_id | employees | **CASCADE** |
| transfers | to_region_id / to_division_id / to_station_id / to_post_id | regions / divisions / stations / posts | NO ACTION |
| transfers | from_directorate_id / to_directorate_id | directorates | NO ACTION |
| transfers | from_unit_id / to_unit_id | units | NO ACTION |
| transfers | requested_by / reviewed_by / executed_by / reported_by | users | NO ACTION |
| transfers | responsibility_id | responsibilities | NO ACTION |
| responsibilities | created_by | users | NO ACTION |
| special_assignments | employee_id | employees | **CASCADE** |
| special_assignments | created_by | users | NO ACTION |
| on_courses | employee_id | employees | **CASCADE** |
| on_courses | created_by | users | NO ACTION |
| discipline_cases | employee_id | employees | **CASCADE** |
| discipline_cases | created_by | users | NO ACTION |
| undeployments | employee_id | employees | **CASCADE** |
| undeployments | created_by | users | NO ACTION |
| notifications | target_user_id / created_by | users | NO ACTION |
| notifications | target_region_id | regions | NO ACTION |
| notifications | target_directorate_id | directorates | NO ACTION |
| notification_reads | notification_id | notifications | **CASCADE** |
| communications | sender_id | users | NO ACTION |
| activity_log | user_id | users | NO ACTION |
| courses | created_by | users | NO ACTION |
| training_schools | created_by | users | NO ACTION |

### 4.2 Logical relationships (no FK constraint — application-enforced only)

| Child table | Column(s) | Intended target | Risk |
|---|---|---|---|
| users | region_id, division_id, station_id, post_id | regions / divisions / stations / posts | orphaned scope values possible (v2 migration dropped the `REFERENCES`) |
| notification_reads | user_id | users.id | rows survive user deletion |
| communications | recipient_id (polymorphic) | users / roles / regions / directorates | target resolved via `recipient_type` |
| activity_log | entity_type + entity_id (polymorphic) | any entity | orphaned audit references |
| on_courses | course_name, school | courses.name, training_schools.name | renamed registry entries break matching |
| employees | directorate, unit (text) | directorates.name, units.name | denormalized — can drift from FK tables |
| transfers | from_region_id, from_division_id, from_station_id, from_post_id | regions / divisions / stations / posts | intentional historical snapshot |

---

## 5. Indexes

| Table | Index | Uniqueness | Columns |
|---|---|---|---|
| regions | `uq_regions_name`, `uq_regions_code` | UNIQUE | name; code |
| divisions | `uq_divisions_code` | UNIQUE | code |
| stations | `uq_stations_code` | UNIQUE | code |
| posts | `uq_posts_code` | UNIQUE | code |
| directorates | `uq_directorates_name`, `uq_directorates_code` | UNIQUE | name; code |
| units | `uq_units_code` | UNIQUE | code |
| users | `uq_users_username` | UNIQUE | username |
| employees | `uq_employees_service_no` | UNIQUE | service_no |
| courses | `uq_courses_name` | UNIQUE | name |
| training_schools | `uq_training_schools_name` | UNIQUE | name |
| leave_types | `uq_leave_types_name` | UNIQUE | name |
| daily_status | `uq_daily_status_employee_date` | UNIQUE | (employee_id, `date`) |
| notification_reads | PRIMARY KEY | UNIQUE | (notification_id, user_id) |
| notification_deletions | PRIMARY KEY | UNIQUE | (notification_id, user_id) |
| comm_reads | PRIMARY KEY | UNIQUE | (message_id, user_id) |
| settings | PRIMARY KEY | UNIQUE | `key` |
| employees | `idx_employees_active`, `idx_employees_region`, `idx_employees_division`, `idx_employees_station`, `idx_employees_post` | non-unique | active; region_id; division_id; station_id; post_id |
| leave_requests | `idx_leave_requests_employee`, `idx_leave_requests_status` | non-unique | employee_id; status |
| transfers | `idx_transfers_employee`, `idx_transfers_status`, `idx_transfers_responsibility` | non-unique | employee_id; status; responsibility_id |
| responsibilities | `uq_responsibilities_name` | UNIQUE | name |
| reports | `idx_reports_status`, `idx_reports_current_level` | non-unique | status; current_level |
| daily_status | `idx_daily_status_date` | non-unique | `date` |
| report_actions | `idx_report_actions_report` | non-unique | report_id |
| activity_log | `idx_activity_log_created`, `idx_activity_log_user` | non-unique | created_at; user_id |
| comm_messages | `idx_comm_messages_created` | non-unique | created_at |
| assistant_messages | `idx_assistant_user` | non-unique | (user_id, id) |
| login_attempts | `idx_login_attempts_user` | non-unique | (username, attempted_at) |

> All indexes are declared explicitly in the MySQL DDL. InnoDB also creates
> indexes automatically for declared foreign keys. See `schema_statements()`
> in `includes/db.php` for the complete list.

---

## 6. Migration history

| Version | Change |
|---|---|
| v1 | Legacy `branches` schema marker (skipped) |
| v2 | `branches` → 4-level hierarchy (`regions/divisions/stations/posts`); rebuilt `users`, `employees`, `daily_status`, `reports`, `leave_requests` |
| v3 | `employees.email`, `.directorate`, `.unit` |
| v4 | `employees.photo_path`; `daily_status` CHECK + `deserted` |
| v5 | `users.email`, `.phone` |
| v6 | `settings`, `communications` |
| v7 | `activity_log` |
| v8 | `directorates`, `units` (+ seed data) |
| v9 | `special_assignments`, `on_courses`, `discipline_cases`, `undeployments`, `transfers`, `leave_adjustments`; `employees.annual_leave_days`; `daily_status` CHECK + `special_assignment`/`undeployed`; index `idx_daily_status_date` |
| v10 | `users.directorate_id`; `transfers.report_status/reported_*`; `notifications.target_directorate_id` |
| v11 | `reports.current_level`, `.revision`; `report_actions`; `leave_requests.destination`, `.expiry_notified`; `courses`; `training_schools` |
| v12 | `users.unit_id`; `reports.directorate_id`, `.unit_id`; `leave_requests.directorate_id`, `.unit_id`; functional commander accounts |
| v13 | Configurable leave types and leave extension workflow |
| v14 | Login attempt throttling |
| v15 | Assistant conversation store |
| v16 | Inbound communications, signal/HRD organization seeds, transfer movement type |
| v17 | Leave SMS notification log |
| v18 | Provider message references and delivery statuses for leave SMS |
| v19 | Extension event IDs for distinct leave extension SMS notifications |
| v20 | Leave SMS failure codes, reasons, and automatic retry metadata |
| v21 | Course intake field and pending/ongoing/halted/completed lifecycle statuses |
| v22 | Require a non-blank intake on new course records and when updating an intake; legacy records remain unchanged |
| v23 | `daily_status` CHECK + `wounded`, `death`, `retired`, `missing` (Sick / Wounded dashboard bucket) |
| v24 | `responsibilities` master data; `transfers.responsibility_id` + index/FK; fixed transfer reason vocabulary |
| v25 | Transfer reporting compliance (`awol_at`, `awol_reason`, reporting index) |
| v26 | Course records, school management bodies, intake management snapshots, and `on_courses.course_record_id` |

The SQLite → MySQL migration did **not** bump the logical version: v23 is now a
single consolidated MySQL schema created by `init_schema()`, with the old
historical migrations kept here for reference. `schema_migrations` stores the
current version instead of SQLite's `PRAGMA user_version`.

---

## 7. Known integrity caveats

1. **Legacy orphans are removed during conversion** — the old SQLite database contained orphaned `report_actions` and `daily_status` rows; `tools/export_sqlite_to_sql.php` skips them (and so does `tools/import_sqlite.php`) so InnoDB foreign keys can be enforced.
2. **Functional scope FKs are declared in MySQL** — `users.directorate_id` / `unit_id` reference `directorates` / `units`; geographic scope columns remain application-enforced where historical data may be incomplete.
3. **`employees.directorate` / `unit` are text**, duplicated from `directorates` / `units` — no referential integrity with the v12 `reports` / `leave_requests` FK columns.
4. **No unique constraint** on `units (directorate_id, name)`, nor on `special_assignments` / `undeployments` "one active row per employee" (enforced only in PHP).
5. **Polymorphic references** (`communications.recipient_id`, `activity_log.entity_id`, `notifications.target_role`) intentionally have no FK.
6. **Date-only columns are `VARCHAR(10)`** and timestamps are `DATETIME`; the importer converts legacy ISO-8601 `date('c')` strings so the MySQL columns stay consistent.
