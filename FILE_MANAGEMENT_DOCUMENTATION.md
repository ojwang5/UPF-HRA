# UPF HRAS — File Management Module

## Installation, Configuration and Administration Guide

**Version:** 1.1 (schema v27)  
**Classification:** Internal Use — Uganda Police Force  
**Applies to:** HRAS Human Resource Administration System (existing installation)

---

## 1. Purpose and scope

The File Management module adds secure, database-connected management of **physical personnel files**, **digital records**, **movements**, **storage** and **registry transfers** to the existing UPF HRAS. It does **not** replace or duplicate HR functionality.

| Mode | Who uses it | Entry point |
|------|-------------|-------------|
| **A — HRAS** | Existing HRMS staff and commanders | `/login.php` → `/` |
| **B — File Management** | Registry, movement, inventory and records staff | `/login.php` → `/file/index.php` |

There is **one login** and **one `users` table**. File Management adds role assignments and registry scope against the same account; it never creates a second identity store.

### Design guarantees

- All figures, charts, registers and reports are computed from live MySQL records — no hard-coded sample data.
- A file cannot have two active movements; the database enforces this with a generated column and a unique key.
- A movement cannot be dispatched before it is approved.
- A file that is out of its home registry must be physically returned before it can be moved again or permanently transferred.
- Confidential copies are linked to an original Open Registry file and can never be created without an authorisation reference.
- Digital documents are encrypted at rest and stored **outside the public web root**.
- Every sensitive action is written to `fm_audit_logs` and, where appropriate, to the existing HRAS activity log.

---

## 2. Requirements

- PHP 8.1+ (tested on 8.2.12) with `pdo_mysql`, `openssl`, `mbstring`, `xml`/`dom`, `finfo`.
- MySQL/MariaDB database already configured for HRAS (`includes/config.php`).
- Existing HRAS `users`, `employees`, `daily_status` and `notifications` tables.
- No Composer dependencies. Bootstrap 5 is loaded from CDN; the module stylesheet is local (`public/assets/file.css`).

---

## 3. Installation

### 3.1 Deploy the files

Copy the module into the existing HRAS tree:

```
includes/file/                 shared module layer
public/file/                   module pages
public/assets/file.css         module stylesheet
tools/file_migrate.php         schema installer
tools/file_daily.php           scheduled alert runner
tools/file_demo.php            optional end-to-end demonstration data
```

The following existing files are integrated (patched, not replaced):

```
includes/auth.php              adds the file_user role
includes/header.php            adds the short File Mgmt sidebar entry
public/login.php               routes file-only accounts to File Management
public/index.php               blocks file-only accounts from the HRMS dashboard
public/assets/style.css        mode-switch button styling
```

### 3.2 Install or upgrade the schema

```bash
cd /path/to/HRAS
php tools/file_migrate.php
php tools/file_migrate.php --status
```

`fm_init_schema()` is also called idempotently on every module request, so the first File Management page load installs the schema automatically. The explicit CLI command is recommended for deployments so failures are visible.

- 35 `fm_*` tables are created in the **same** HRAS database.
- Seed data: four registries, rank-to-registry rules, external institutions, registered movement reasons, destination offices, default role permissions and runtime settings.
- **No sample files, personnel or accounts are created.**
- `schema_migrations` records the module's version `27`; HRAS core tables remain on their own schema version.

### 3.3 Rollback (destructive)

```bash
php tools/file_migrate.php --rollback
```

Type `ROLLBACK` to confirm. Only `fm_*` tables are dropped. HRAS users, employees, daily status and all other HR data remain intact.

### 3.4 Encryption key

Documents are encrypted with AES-256-CBC. Set a persistent 32-byte key as hex in the environment:

```bash
export UPF_FM_DOC_KEY=<64 hexadecimal characters>
```

If unset, the module creates `data/fm_doc_key.bin` with `0600` permissions on first use. **Back up this key** — losing it makes stored documents unrecoverable. Never place `data/` under the public web root.

The 16-byte initialization vector is stored as hexadecimal in the document record and decoded before decryption.

Document storage: `data/fm_documents/` (outside `public/`), files named randomly with an `.enc` suffix.

### 3.5 Scheduled tasks

Create a daily cron entry to refresh overdue/verification alerts and push notifications:

```cron
0 6 * * * /usr/bin/php /path/to/HRAS/tools/file_daily.php
```

The dashboard also runs a safe, de-duplicated alert scan on load.

---

## 4. Sign-in and mode switching

1. All users sign in at **`/login.php`** with their existing HRAS credentials.
2. HRMS users land on the normal HRAS dashboard. File-only accounts (`role = file_user`) land directly on `/file/index.php` and never see HRMS navigation.
3. On the HRAS dashboard, a short **File Mgmt** sidebar entry with a document icon appears for accounts with an FM role. There is no mode switch in the top bar.
4. For the **Super Administrator only**, clicking that sidebar entry opens:

   > UGANDA POLICE FORCE / FILE MANAGEMENT SYSTEM / **Additional Authentication Required**

   The administrator must re-enter the **same HRAS account password** (with show/hide toggle) and click **Verify and Continue**. This is not a second password or a second login.
5. On success the PHP session ID is rotated, the CSRF token is regenerated, and a short-lived elevation is stored in `$_SESSION['fm_elevated']`. The banner shows **FILE MANAGEMENT MODE ACTIVE** and the expiry time.
6. **RETURN TO HRAS MODE** revokes the elevation and returns to the HRAS dashboard **without logging out**. File-only accounts do not see this control because they have no HRAS mode.

### Security controls on verification

| Control | Behaviour |
|---------|-----------|
| CSRF | Every POST is protected by the global CSRF check plus `csrf_field()`. |
| Rate limiting | `fm_verify_max_attempts` failures (default 5) trigger `fm_verify_lockout_minutes` (default 15) lockout. |
| Session binding | Elevation is bound to `user_id`, `session_id()` and a random token. |
| Idle expiry | `fm_elevated_idle` seconds (default 900) of inactivity ends elevation. |
| Hard lifetime | `fm_elevated_lifetime` seconds (default 7200) maximum. |
| Re-verification | Required again after expiry, return-to-HRAS, or logout. |
| Audit | Successes, failures and lockouts are recorded with IP and user agent. |

---

## 5. Roles and permissions

### 5.1 Roles

| Role | Scope |
|------|-------|
| Super Administrator | All registries and permissions; requires password re-verification |
| HR Records Administrator | AP, Open, Pension; broad rights, no user/settings management |
| Overall Registry In-Charge | Overall in-charge for all four registries, including Confidential; may approve movements and transfers |
| OC AP | AP Registry only |
| OC Open Registry | Open Registry only |
| OC Confidential | Confidential Registry only |
| OC Pension | Pension Registry, including transfers |
| File Movement Officer | Movement request, dispatch, return, institutions, office forwarding |
| Inventory Officer | Storage hierarchy, QR labels, physical verification |
| Authorised Reader | Read-only across ordinary registries |

`fm.office.manage` is restricted to Super Administrator and Overall Registry In-Charge. `fm.office.forward` and `fm.office.action` are granted to registry in-charge, OC, movement-officer and superadmin roles by default, and can be refined in the permission matrix. Individual users may also be assigned to a registered office so notifications and office actions target the right people.

The command structure is **Overall Registry In-Charge → four Officers-in-Charge (OC AP, OC Open Registry, OC Confidential, OC Pension)**. OC roles are strictly registry-scoped. Confidential Registry access is **never inherited** by an OC of another registry — it requires `OC Confidential` or the Overall Registry In-Charge role.

### 5.2 Management

`Users & Roles` (`/file/users.php`) allows:

- Assigning one or more FM roles to any existing HRAS account.
- Creating file-only accounts in the shared `users` table (`role = file_user`).
- Adding per-user permission overrides (allow or deny) on top of role defaults.

`Settings → Permission matrix` (`/file/settings.php?tab=permissions`) edits the role-level grant matrix stored in `fm_permissions`. Super Administrator is always unrestricted.

---

## 6. Registries and rank rules

| Code | Registry | Purpose |
|------|----------|---------|
| `ap` | AP Registry | Junior ranks (constable/corporal and equivalent) |
| `open` | Open Registry | Other serving personnel |
| `confidential` | Confidential Registry | Authorised extracts linked to an original Open file |
| `pension` | Pension Registry | Files permanently transferred when an officer moves to pension |

HRAS personnel remain live in the shared `employees` table; File Management does not copy or manufacture personnel or physical-file records. The standard rank bands are fixed: Civilian through HCM (including the listed equivalent ranks) map to AP, while AIP and above map to Open. `Settings → Rank rules` is for additional, non-standard rank strings only; it cannot override or delete the fixed mappings. An unrecognised rank must be mapped before its file can be registered. Pension records are created only through the authorised transfer workflow.

Physical arrangement is fixed by registry: **AP and Pension are filed by force number in ascending order**; **Open and Confidential are grouped alphabetically by officer name and arranged A–Z within each group**. The registry pages display the same order used for filing.

---

## 7. Runtime settings

Stored in `fm_settings`, editable at `Settings → General & security`:

| Key | Default | Meaning |
|-----|---------|---------|
| `fm_elevated_lifetime` | 7200 | Hard ceiling for elevated mode (seconds) |
| `fm_elevated_idle` | 900 | Idle expiry (seconds) |
| `fm_verify_max_attempts` | 5 | Failed verifications before lockout |
| `fm_verify_lockout_minutes` | 15 | Lockout duration |
| `fm_alert_approaching_days` | 7 | "Due soon" return window |
| `fm_inventory_stale_days` | 90 | Physical verification freshness threshold |
| `fm_document_max_bytes` | 10485760 | Maximum upload size (10 MB) |
| `fm_file_no_prefix` | `UPF/FM` | Generated file-number prefix |
| `fm_overdue_escalation_days` | 7 | Overdue escalation window |

---

## 8. Workflows

### 8.1 Registration

`Register File` looks up personnel live from the existing `employees` table by force/service number; records are never duplicated. Civilian–HCM ranks default to AP and AIP+ ranks default to Open. Each Officer-in-Charge sees and manages only their entitled registry. A verified physical file registration writes `fm_files`, a registry-history row, a timeline event and an audit entry. Confidential copies require an authorised Open original and authority reference; Pension files must use the approved transfer process. A matching-registry box can be assigned immediately.

### 8.2 Confidential copies

A Confidential Registry file must reference an existing **Open Registry** file for the **same officer** and include an authorisation reference. The link is stored in `fm_confidential_links` and shown under `Confidential Control`.

### 8.3 Movement lifecycle

```
Request (pending) → Approve → Dispatch → Acknowledge → Return to home registry
```

- Nothing leaves the registry at request time.
- Approval is a separate authorised step; dispatch before approval is rejected.
- A database unique key on `active_file_id` (pending, approved, dispatched, **acknowledged**) prevents a second active movement.
- Acknowledgement records the recipient's reference while the file remains away.
- Return restores the home registry and home storage address; history is retained.
- Pending, approved or dispatched movements may be cancelled before dispatch; the audit trail survives.

### 8.4 External institutions

`External Institutions` maintains the organisations to which files may be sent. Only active institutions can be selected for external movement.

### 8.5 Physical hierarchy and QR

`Storage Hierarchy` maintains **REGISTRY → ROOM → CABINET → RACK → SHELF → BOX**. Each file has separate home and current addresses. `QR Labels & Scan` renders a dependency-free SVG QR code containing the file's verification token; `QR Verification` (`/file/scan.php`) resolves it to a live file record.

### 8.6 Inventory verification

`Inventory Verification` creates a session, lists the expected files and records found/not-found plus condition. Stale or never-verified files raise `not_verified` alerts.

### 8.7 Digital documents

`Digital Documents` uploads PDF/PNG/JPG files after extension, declared MIME, detected MIME and signature validation. Content is encrypted before being written outside the web root. New uploads of the same category create a new version and supersede the previous one. Each document receives a unique public ID (`DOC/YEAR/XXXXXXXXXX`) stored in `fm_documents.document_uid`, shown in the register, document detail and file detail. The file detail page shows both the **current document count** and the **total documents ever added**, including superseded versions. Preview, download and every access are audited.

### 8.8 Pension transfers

`Pension Transfers` requests and approves a permanent registry change into the Pension Registry, preserving the full `fm_file_registry_history` chain. Retired personnel are detected from the latest `daily_status.status = 'retired'` (or `employees.active = 0`). The former `retirement` registry code and `/file/retirement.php` URL remain as compatibility aliases.

### 8.9 Alerts and daily tasks

`Alerts & Overdue` shows open alerts for overdue returns, approaching return dates, unacknowledged dispatches, missing/damaged files, pending approvals and unverified inventory. Alerts are de-duplicated per file/type/day and can be escalated/resolved. `php tools/file_daily.php` refreshes them on a schedule.

### 8.10 Reports and exports

`Reports & Exports` builds live registry, movement, institution, storage and alert reports. Exports use dependency-free helpers: Excel-compatible `.xls` HTML tables and a minimal native PDF writer (`includes/file/export.php`).

### 8.11 Audit

`Audit Trail` filters the `fm_audit_logs` table by user, action, date and module. Sensitive events also call the existing `log_activity()`.

### 8.12 Personnel file requests

HRAS users from **DPC (division commander) upwards** use `/file-requests.php` to request a personnel file for an officer under their command. The request records the requester, their command scope, the file, the purpose and an optional needed-by date. The database table `fm_file_requests` has its own lifecycle:

`pending → approved → dispatched → acknowledged → returned`

with `rejected` and `cancelled` as terminal alternatives. A generated `active_file_id` unique key (pending/approved/dispatched/acknowledged) prevents a second open request for the same file. The service also checks `fm_movements` so a file cannot be requested while it is already out on a movement.

File Management staff process requests at `/file/requests.php` using `fm.request.view`, `fm.request.manage` (approve/reject), `fm.request.dispatch` (release) and `fm.request.return` (receive back). The requester acknowledges receipt and confirms the return; staff can only close the request after that confirmation, and receiving the file restores its home location exactly like a movement return. Every transition writes an `fm_file_request_events` row, a file timeline event, an audit entry and a targeted notification. Requests for Confidential files are refused; use the Confidential Control process instead.

### 8.13 Transfer reason and responsibility master data

New transfer requests use a fixed reason vocabulary (Normal, Reversion, Upgrade, Investigation). The selected `responsibility_id` references the `responsibilities` master table, which only the Super Administrator maintains at `/responsibilities.php`; other users see active entries in the transfer form. Responsibilities referenced by a transfer cannot be deleted, only deactivated.

### 8.14 Registry-recorded office forwarding (v27)

`Office File Flow` (`/file/office-flow.php`) adds a second movement path that does **not** start with a personnel file request:

- `Office Flow Setup` (`fm.office.manage`) maintains `fm_movement_reasons` (Loan Application, Transfer, Study Leave, Study Permission, Medical, Disciplinary, Other) and `fm_destination_offices` (including CP/HRM, Director/HRA, Director Legal and CP/Legal), grouped under directorates.
- Users assigned in `fm_office_users` receive the action notification for their office; if no user is assigned, the notification falls back to the registry in-charge and superadmins.
- A registry user with `fm.office.forward` opens a file held `in_registry`, selects a recorded reason and destination office, and forwards it directly. The service creates an approved and dispatched internal movement in one atomic step, stamps the reason/office on `fm_movements`, and writes the first `fm_movement_office_actions` row.
- The current office records **unactioned**, **actioned** or **optional** plus notes (`fm.office.action`), and may forward the file to another registered office (`fm.office.forward`). Every handover keeps a separate chain row with from/to office, actor, timestamps, status and notes. The current row has `is_current=1`; the file's `current_location` is always updated to the exact office and movement reference.
- Notifications are targeted to the office that owns the next action. Registry staff can see every active file and exact location; an assigned office user sees only files currently held by their office.
- The chain closes when an authorised registry user confirms return. `fm_office_flow_return()` delegates to the mandatory `fm_return_movement()` workflow, restores home storage, marks the last office action returned and clears `current_office_id`.
- Reason, current office, action status and notes are also shown on the file detail and movement detail pages, so registry monitoring does not require opening the office workspace.

---

## 9. CLI tools

| Command | Purpose |
|---------|---------|
| `php tools/file_migrate.php` | Install/upgrade schema and seed reference data (idempotent) |
| `php tools/file_migrate.php --status` | Show versions and module tables |
| `php tools/file_migrate.php --rollback` | Drop only `fm_*` tables (requires `ROLLBACK` confirmation) |
| `php tools/file_daily.php` | Run alert scan and notifications |
| `php tools/file_demo.php` | Build the demonstration scenario (idempotent) |
| `php tools/file_demo.php --status` | Show demo data counts |
| `php tools/file_demo.php --clean` | Remove demo data only (requires `CLEAN` confirmation) |

---

## 10. Demonstration data (optional)

`php tools/file_demo.php` creates:

- 7 file-only demo accounts: the Overall Registry In-Charge, four OCs, Movement Officer and Authorised Reader (password `Demo@1234`).
- Storage hierarchy for AP and Open registries.
- 5 files: AP, Open, Confidential copy, Pension transfer, overdue AP file.
- One encrypted digital document (round-trip verified).
- A complete movement lifecycle and an overdue movement.
- Resulting alerts and audit entries.

Demo file numbers begin with `DEMO/` so they are easy to identify. Remove everything with `php tools/file_demo.php --clean`; HRAS personnel and HR records are not modified.

Use an existing HRAS superadmin account for the verification demo; the demo accounts above sign in at `/login.php` with password `Demo@1234`.

---

## 11. Security notes and troubleshooting

- The module reuses the HRAS session; do not configure a separate session cookie domain for `/file/`.
- If a Super Administrator is stuck on the verification page, confirm `$_SESSION['fm_elevated']` matches the current `session_id()` — it is invalidated by session rotation or expiry by design.
- If document download fails, verify `data/fm_doc_key.bin` (or `UPF_FM_DOC_KEY`) is unchanged and `data/fm_documents` is readable by the PHP user.
- If a movement reports "already has an active movement", return or cancel the existing movement first — this is the intended single-active-movement lock (an acknowledged file is still considered active until physically returned).
- If the permission matrix is edited incorrectly, Super Administrator always retains full access and can repair it.
- All errors are written to the PHP/MySQL logs; pages never expose stack traces to users.

---

## 12. File layout

```
includes/file/
  auth.php                 RBAC, registry scope, elevation, verification throttling, audit
  bootstrap.php            shared page bootstrap
  schema.php               schema v25, seed data, upgrade and rollback
  shell.php                layout, permission-filtered navigation, mode banner
  service_files.php        registries, registration, storage, timelines
  service_movements.php    request/approve/dispatch/acknowledge/return/transfer
  service_documents.php    encryption, upload validation, versions, access logs
  service_stats.php        dashboard figures, charts, alerts, notifications, search
  export.php               PDF and Excel-compatible exporters
  qr.php                   dependency-free SVG QR encoder

public/file/
  index.php verify.php return_mode.php
  register.php lookup.php search.php registry.php file.php scan.php
  movements.php movement.php institutions.php
  storage.php inventory.php
  documents.php document.php confidential.php pension.php retirement.php (legacy redirect)
  alerts.php reports.php audit.php users.php settings.php
```

---

## Appendix A — Acceptance checklist (A–S)

| # | Check | Expected result | Verified by |
|---|-------|-----------------|-------------|
| A | Shared login | One `/login.php`; no second identity store | Browser + schema inspection |
| B | Mode A | HRMS users land on `/` with full HR navigation | Browser |
| C | Mode B | `file_user` accounts land on `/file/index.php` with no HRMS navigation and no return button | Browser (`fm_demo_ap`) |
| D | Superadmin gate | Sidebar `File Mgmt` entry → Additional Authentication Required screen | Browser |
| E | Verification failure | Wrong password shows error, stays on screen, records `fm_auth_attempts`, enforces lockout | Browser + database |
| F | Elevation lifetime | Session ID rotation, idle and hard expiry, re-verification required | Code + audit entries |
| G | Return to HRAS | Elevation revoked, HRAS session retained, no logout | Browser |
| H | Registries and ranks | Four registries; rank rules enforced at registration | Demo registration |
| I | Confidential copy | Requires original Open file + authorisation reference; link recorded | Demo + Confidential Control |
| J | Pension transfer | Permanent transfer with full `fm_file_registry_history` | Demo + Pension Transfers |
| K | Approval gate | Dispatch before approval rejected | Demo assertion |
| L | Single active movement | Second movement blocked; `acknowledged` still active until return | Demo assertion + DB unique key |
| M | Acknowledgement and return | Acknowledgement recorded; return restores home registry and storage | Demo lifecycle |
| N | Physical hierarchy and QR | Room→Box chain, home/current addresses, QR token resolves | Demo + Storage/QR pages |
| O | Encrypted documents | AES-256-CBC, outside `public/`, round-trip verified, access audited | Demo assertion |
| P | Universal search | Finds files by number, force number, name, registry | Browser search |
| Q | Alerts and daily tasks | Overdue/due-soon/unacknowledged/not-verified alerts from live data | `file_daily.php` + Alerts page |
| R | Reports and exports | Live filters plus `.xls` and native PDF output | Export helper smoke test |
| S | RBAC, settings, audit | Role matrix, per-user overrides, editable settings, full audit trail | Browser + database |

---

*End of document.*
