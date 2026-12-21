<?php
declare(strict_types=1);
require_once __DIR__ . '/schema.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/notifications.php';

/**
 * File Management authentication and authorization.
 *
 * This layer does not create a second identity system. It reads the same
 * users table and the same PHP session created by the HRAS login page, then
 * adds registry-specific role assignments and a short-lived elevated mode for
 * the Super Administrator.
 */

const FM_ROLES = [
    'fm_super_admin'          => 'Super Administrator',
    'fm_hr_records_admin'     => 'HR Records Administrator',
    'fm_registry_incharge'    => 'Overall Registry In-Charge',
    'fm_oc_ap'                => 'OC AP',
    'fm_oc_open'              => 'OC Open Registry',
    'fm_oc_confidential'      => 'OC Confidential',
    'fm_oc_pension'           => 'OC Pension',
    'fm_movement_officer'     => 'File Movement Officer',
    'fm_inventory_officer'    => 'Inventory Officer',
    'fm_readonly'             => 'Authorised Reader (Read-only)',
];

const FM_REGISTRY_CODES = ['ap', 'open', 'confidential', 'pension'];

/** Officer-in-Charge roles tied to one registry. OCs never inherit others. */
const FM_REGISTRY_ROLE_MAP = [
    'fm_oc_ap'           => 'ap',
    'fm_oc_open'         => 'open',
    'fm_oc_confidential' => 'confidential',
    'fm_oc_pension'      => 'pension',
];

/** Older assignments are normalised on read; the migration updates storage. */
const FM_ROLE_ALIASES = [
    'fm_registry_supervisor'  => 'fm_registry_incharge',
    'fm_ap_officer'           => 'fm_oc_ap',
    'fm_open_officer'         => 'fm_oc_open',
    'fm_confidential_officer' => 'fm_oc_confidential',
    'fm_retirement_officer'   => 'fm_oc_pension',
];

const FM_PERMISSION_ALIASES = [
    'fm.registry.retirement' => 'fm.registry.pension',
];

function fm_normalize_role(string $code): string { return FM_ROLE_ALIASES[$code] ?? $code; }
function fm_normalize_registry(string $code): string { return $code === 'retirement' ? 'pension' : $code; }
function fm_normalize_permission(string $code): string { return FM_PERMISSION_ALIASES[$code] ?? $code; }

/** All permission codes understood by the module. */
const FM_PERMISSIONS = [
    'fm.view', 'fm.file.view', 'fm.file.register', 'fm.file.edit', 'fm.file.search',
    'fm.file.qr', 'fm.registry.ap', 'fm.registry.open', 'fm.registry.confidential',
    'fm.registry.pension', 'fm.movement.view', 'fm.movement.create',
    'fm.movement.approve', 'fm.movement.dispatch', 'fm.movement.return',
    'fm.institution.manage', 'fm.storage.view', 'fm.storage.manage',
    'fm.inventory.view', 'fm.inventory.verify', 'fm.document.view',
    'fm.document.upload', 'fm.document.download', 'fm.document.delete',
    'fm.alert.view', 'fm.report.view', 'fm.report.export', 'fm.audit.view',
    'fm.user.manage', 'fm.settings.manage', 'fm.transfer.manage',
    'fm.request.view', 'fm.request.manage', 'fm.request.dispatch', 'fm.request.return',
    'fm.office.manage', 'fm.office.forward', 'fm.office.action',
];

/** Default grant matrix. Stored in fm_permissions and editable by Super Admin. */
function fm_default_permissions(): array {
    $all = FM_PERMISSIONS;
    $read = [
        'fm.view', 'fm.file.view', 'fm.file.search', 'fm.file.qr',
        'fm.movement.view', 'fm.storage.view', 'fm.inventory.view',
        'fm.document.view', 'fm.alert.view', 'fm.report.view',
        'fm.request.view',
    ];
    /* Registry officers approve, release and receive personnel-file requests
       for the files they hold. Read-only and inventory roles only view them. */
    $requestOfficer = ['fm.request.manage', 'fm.request.dispatch', 'fm.request.return'];
    $officeAction = ['fm.office.forward', 'fm.office.action'];
    return [
        'fm_super_admin' => $all,
        'fm_hr_records_admin' => array_values(array_diff($all, [
            'fm.settings.manage', 'fm.user.manage', 'fm.movement.approve', 'fm.office.manage',
        ])),
        'fm_registry_incharge' => array_values(array_diff($all, [
            // The overall in-charge controls every registry but does not own
            // platform configuration or account administration.
            'fm.settings.manage', 'fm.user.manage',
        ])),
        'fm_oc_ap' => array_merge($read, $requestOfficer, [
            'fm.file.register', 'fm.file.edit', 'fm.registry.ap',
            'fm.movement.create', 'fm.movement.return', 'fm.document.upload',
            'fm.document.download', 'fm.inventory.verify', 'fm.report.export',
        ], $officeAction),
        'fm_oc_open' => array_merge($read, $requestOfficer, [
            'fm.file.register', 'fm.file.edit', 'fm.registry.open',
            'fm.movement.create', 'fm.movement.return', 'fm.document.upload',
            'fm.document.download', 'fm.inventory.verify', 'fm.report.export',
        ], $officeAction),
        'fm_oc_confidential' => array_merge($read, $requestOfficer, [
            'fm.file.register', 'fm.file.edit', 'fm.registry.confidential',
            'fm.movement.create', 'fm.movement.return', 'fm.document.upload',
            'fm.document.download', 'fm.inventory.verify', 'fm.report.export',
        ], $officeAction),
        'fm_oc_pension' => array_merge($read, $requestOfficer, [
            'fm.file.register', 'fm.file.edit', 'fm.registry.pension',
            'fm.movement.create', 'fm.movement.return', 'fm.document.upload',
            'fm.document.download', 'fm.inventory.verify', 'fm.transfer.manage',
            'fm.report.export',
        ], $officeAction),
        'fm_movement_officer' => array_merge($read, [
            'fm.movement.create', 'fm.movement.dispatch', 'fm.movement.return',
            'fm.institution.manage', 'fm.report.export',
            'fm.request.dispatch', 'fm.request.return',
        ], $officeAction),
        'fm_inventory_officer' => array_merge($read, [
            'fm.storage.manage', 'fm.inventory.verify', 'fm.file.edit',
            'fm.file.qr', 'fm.report.export',
        ]),
        'fm_readonly' => $read,
    ];
}

/** Grouped role list for assignment screens, reflecting the reporting line. */
function fm_role_groups(): array {
    return [
        'Platform administration' => ['fm_super_admin', 'fm_hr_records_admin'],
        'Registry hierarchy' => [
            'fm_registry_incharge', 'fm_oc_ap', 'fm_oc_open',
            'fm_oc_confidential', 'fm_oc_pension',
        ],
        'Operational support' => [
            'fm_movement_officer', 'fm_inventory_officer', 'fm_readonly',
        ],
    ];
}

function fm_role_label(string $code): string {
    $code = fm_normalize_role($code);
    return FM_ROLES[$code] ?? $code;
}

/** True only for the HRAS Super Administrator account. */
function fm_is_superadmin(array $user): bool {
    return ($user['role'] ?? '') === 'superadmin';
}

/** An account created solely for registry work has no HRMS dashboard access. */
function fm_is_file_only(array $user): bool {
    return ($user['role'] ?? '') === 'file_user';
}

/**
 * Lightweight check used by the HRAS header to decide whether to show the
 * mode-switch button. Does not install the schema (the module pages do that).
 */
function fm_has_assigned_roles(int $userId): bool {
    try {
        $st = db()->prepare("SELECT 1 FROM fm_user_roles WHERE user_id=? LIMIT 1");
        $st->execute([$userId]);
        return (bool)$st->fetchColumn();
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Only the HRAS Super Administrator (after elevation) and accounts explicitly
 * assigned a File Management role may enter the portal. Ordinary HRAS users
 * never receive a mode switch.
 */
function fm_can_access_portal(?array $user = null): bool {
    $user = $user ?: current_user();
    if (!$user) return false;
    if (fm_is_superadmin($user)) return true;
    return fm_has_assigned_roles((int)$user['id']) && fm_user_roles($user) !== [];
}

/** Role assignments stored against the existing users.id. */
function fm_user_role_rows(int $userId): array {
    fm_init_schema();
    $st = db()->prepare("SELECT role_code, registry_code FROM fm_user_roles WHERE user_id=? ORDER BY role_code");
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** Effective role codes. The HRAS superadmin always holds the FM super role. */
function fm_user_roles(?array $user = null): array {
    $user = $user ?: current_user();
    if (!$user) return [];
    $roles = array_map('fm_normalize_role', array_column(fm_user_role_rows((int)$user['id']), 'role_code'));
    if (fm_is_superadmin($user)) $roles[] = 'fm_super_admin';
    return array_values(array_unique($roles));
}

/**
 * Registry codes this user may handle.
 *
 * The Overall Registry In-Charge controls all four registries, including
 * Confidential. Officer-in-Charge roles are strictly scoped to their own
 * registry; no other role inherits Confidential access implicitly.
 */
function fm_user_registries(?array $user = null): array {
    $user = $user ?: current_user();
    if (!$user) return [];
    $roles = fm_user_roles($user);
    if (fm_is_superadmin($user) || in_array('fm_registry_incharge', $roles, true)) return FM_REGISTRY_CODES;

    $rows = fm_user_role_rows((int)$user['id']);
    $codes = [];
    foreach ($rows as $r) {
        $role = fm_normalize_role((string)$r['role_code']);
        if (isset(FM_REGISTRY_ROLE_MAP[$role])) $codes[] = FM_REGISTRY_ROLE_MAP[$role];
        $registry = fm_normalize_registry((string)($r['registry_code'] ?? ''));
        if ($registry !== '' && in_array($registry, FM_REGISTRY_CODES, true)) $codes[] = $registry;
    }
    // Administrators see the ordinary registries; Confidential still needs
    // its dedicated OC role unless the user is the overall in-charge.
    if (in_array('fm_hr_records_admin', $roles, true)) {
        $codes = array_merge($codes, ['ap', 'open', 'pension']);
    }
    return array_values(array_unique($codes));
}

/** Read the effective grant from role defaults, per-user overrides and DB edits. */
function fm_permission_allowed(string $role, string $permission): ?bool {
    fm_init_schema();
    $role = fm_normalize_role($role);
    $permission = fm_normalize_permission($permission);
    $st = db()->prepare("SELECT allowed FROM fm_permissions WHERE role_code=? AND permission_code=?");
    $st->execute([$role, $permission]);
    $v = $st->fetchColumn();
    return $v === false ? null : ((int)$v === 1);
}

function fm_can(string $permission, ?string $registry = null, ?array $user = null): bool {
    $user = $user ?: current_user();
    if (!$user) return false;
    $permission = fm_normalize_permission($permission);
    $registry = $registry === null ? null : fm_normalize_registry($registry);
    if (!in_array($permission, FM_PERMISSIONS, true)) return false;

    // A registry restriction always applies, whatever the permission matrix says.
    if ($registry !== null && !in_array($registry, fm_user_registries($user), true)) return false;

    $over = db()->prepare("SELECT allowed FROM fm_user_permissions WHERE user_id=? AND permission_code=?");
    $over->execute([(int)$user['id'], $permission]);
    $override = $over->fetchColumn();
    if ($override !== false) return (int)$override === 1;

    foreach (fm_user_roles($user) as $role) {
        $allowed = fm_permission_allowed($role, $permission);
        if ($allowed === null) {
            $allowed = in_array($permission, fm_default_permissions()[$role] ?? [], true);
        }
        if ($allowed) return true;
    }
    return false;
}

function fm_has_role(string $role, ?array $user = null): bool {
    return in_array(fm_normalize_role($role), fm_user_roles($user), true);
}

/** Where a user lands after the shared HRAS login. */
function fm_landing_path(array $user): string {
    if (fm_is_file_only($user)) return '/file/index.php';
    return '/';
}

/* ─── Elevated File Management session ─────────────────────────────────── */

function fm_elevated_lifetime(): int {
    return max(60, (int)(fm_setting('fm_elevated_lifetime', '7200')));
}
function fm_elevated_idle(): int {
    return max(60, (int)(fm_setting('fm_elevated_idle', '900')));
}

function fm_setting(string $key, string $default = ''): string {
    fm_init_schema();
    $st = db()->prepare("SELECT `value` FROM fm_settings WHERE `key`=?");
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function fm_set_setting(string $key, string $value): void {
    fm_init_schema();
    db()->prepare("INSERT INTO fm_settings (`key`,`value`,updated_at) VALUES (?,?,NOW())
                   ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), updated_at=NOW()")
        ->execute([$key, $value]);
}

/** Clears elevated state and returns true if anything was active. */
function fm_clear_elevation(): bool {
    $was = !empty($_SESSION['fm_elevated']);
    unset($_SESSION['fm_elevated']);
    return $was;
}

/** Validates the short-lived, session-bound File Management authorization. */
function fm_elevated_valid(bool $touch = true): bool {
    if (empty($_SESSION['fm_elevated']) || !is_array($_SESSION['fm_elevated'])) return false;
    $e   = $_SESSION['fm_elevated'];
    $uid = (int)($_SESSION['user_id'] ?? 0);

    if ((int)($e['user_id'] ?? 0) !== $uid
        || !isset($e['sid'], $e['token'])
        || !hash_equals((string)$e['sid'], session_id())
        || empty($e['expires_at'])
        || empty($e['last_activity'])) {
        fm_clear_elevation();
        return false;
    }
    $now = time();
    if ($now > (int)$e['expires_at'] || ($now - (int)$e['last_activity']) > fm_elevated_idle()) {
        fm_audit('Elevated session expired', 'session', $uid, 'File Management authorization expired',
                 'Elevated access ended automatically; password verification is required again.');
        fm_clear_elevation();
        return false;
    }
    if ($touch) {
        $_SESSION['fm_elevated']['last_activity'] = $now;
    }
    return true;
}

/** Grants elevated authorization after successful password re-verification. */
function fm_grant_elevation(int $userId): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
    $now = time();
    $_SESSION['fm_elevated'] = [
        'user_id'      => $userId,
        'sid'          => session_id(),
        'token'        => bin2hex(random_bytes(24)),
        'granted_at'   => $now,
        'last_activity'=> $now,
        'expires_at'   => $now + fm_elevated_lifetime(),
    ];
    // Rotate the CSRF token together with the session identifier.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ─── Verification throttling ──────────────────────────────────────────── */

function fm_record_verification(string $username, int $userId, bool $success, string $reason = ''): void {
    try {
        db()->prepare("INSERT INTO fm_auth_attempts (username,user_id,ip_address,success,failure_reason,created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([$username, $userId ?: null, $_SERVER['REMOTE_ADDR'] ?? null, $success ? 1 : 0, $reason ?: null]);
        db()->exec("DELETE FROM fm_auth_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    } catch (\Throwable $e) { /* audit must never block authentication */ }
}

function fm_verification_lockout(string $username): int {
    try {
        $max = max(1, (int)fm_setting('fm_verify_max_attempts', '5'));
        $minutes = max(1, (int)fm_setting('fm_verify_lockout_minutes', '15'));
        $st = db()->prepare("SELECT created_at FROM fm_auth_attempts
                             WHERE username=? AND success=0
                             ORDER BY created_at DESC, id DESC LIMIT 1 OFFSET ?");
        $st->execute([$username, $max - 1]);
        $t = $st->fetchColumn();
        if (!$t) return 0;
        $remaining = strtotime((string)$t) + $minutes * 60 - time();
        return $remaining > 0 ? (int)ceil($remaining / 60) : 0;
    } catch (\Throwable $e) {
        return 0;
    }
}

/** Verify a password against the existing HRAS password hash. */
function fm_check_password(string $password, array $user): bool {
    return password_verify($password, (string)($user['password_hash'] ?? ''));
}

/* ─── Guards ───────────────────────────────────────────────────────────── */

/** Every File Management page starts here. */
function fm_require_access(): array {
    fm_init_schema();
    $user = current_user();
    if (!$user) {
        header('Location: /login.php');
        exit;
    }
    if (fm_is_superadmin($user) && !fm_elevated_valid()) {
        header('Location: /file/verify.php');
        exit;
    }
    if (!fm_can_access_portal($user)) {
        fm_audit('Portal access denied', 'permission', (int)$user['id'], 'File Management portal',
                 'Account has no authorised File Management role', 'file');
        http_response_code(403);
        exit('<!doctype html><html><head><meta charset="utf-8"><title>Access denied</title></head>'
            . '<body style="font-family:system-ui;padding:48px;color:#334155"><h2>Access denied</h2>'
            . '<p>This account is not authorised to use File Management. Ask the Super Administrator to assign a File Management role.</p>'
            . '<p><a href="/">Return to HRAS</a></p></body></html>');
    }
    return $user;
}

function fm_require_permission(string $permission, ?string $registry = null): array {
    $user = fm_require_access();
    if (!fm_can($permission, $registry, $user)) {
        fm_audit('Permission denied', 'permission', 0, $permission . ($registry ? ' / ' . $registry : ''),
                 'Access to a protected File Management function was refused.');
        http_response_code(403);
        exit('<!doctype html><html><head><meta charset="utf-8"><title>Access denied</title></head>'
            . '<body style="font-family:system-ui;padding:48px;color:#334155"><h2>Access denied</h2>'
            . '<p>Your File Management role does not permit this action.</p>'
            . '<p><a href="/file/index.php">Return to File Dashboard</a></p></body></html>');
    }
    return $user;
}

/** Access to a single registry page, including the confidential safeguard. */
function fm_require_registry(string $registry): array {
    $registry = fm_normalize_registry($registry);
    if (!in_array($registry, FM_REGISTRY_CODES, true)) {
        http_response_code(404);
        exit('Unknown registry.');
    }
    return fm_require_permission('fm.registry.' . $registry, $registry);
}

/* ─── Auditing ─────────────────────────────────────────────────────────── */

/** Sensitive actions are recorded in both the module log and HRAS activity log. */
function fm_audit(string $action, string $entityType = '', int $entityId = 0, string $entityLabel = '', string $details = '', string $mode = 'file'): void {
    try {
        $u = current_user();
        db()->prepare("INSERT INTO fm_audit_logs
            (user_id,user_name,action,entity_type,entity_id,entity_label,details,ip_address,user_agent,mode,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,NOW())")
            ->execute([
                $u ? (int)$u['id'] : null,
                $u ? (string)$u['full_name'] : 'System',
                $action, $entityType ?: null, $entityId ?: null, $entityLabel ?: null,
                $details ?: null, $_SERVER['REMOTE_ADDR'] ?? null,
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500), $mode,
            ]);
    } catch (\Throwable $e) { /* never break the operation over an audit write */ }
}

/** Human-readable label for a tracked file action. */
function fm_file_action_label(string $type): string {
    $labels = [
        'registered' => 'File registered',
        'confidential_copy_linked' => 'Confidential copy linked',
        'storage_assigned' => 'Home storage assigned',
        'file_relocated' => 'Physical location changed',
        'condition_changed' => 'Condition updated',
        'marked_missing' => 'File marked missing',
        'movement_requested' => 'Movement requested',
        'movement_approved' => 'Movement approved',
        'movement_rejected' => 'Movement rejected',
        'dispatched' => 'File dispatched',
        'acknowledged' => 'Receipt acknowledged',
        'returned_home' => 'Returned to home registry',
        'movement_cancelled' => 'Movement cancelled',
        'transfer_requested' => 'Registry transfer requested',
        'transfer_completed' => 'Registry transfer completed',
        'document_uploaded' => 'Digital document uploaded',
        'document_previewed' => 'Digital document viewed',
        'document_downloaded' => 'Digital document downloaded',
        'document_deleted' => 'Digital document removed',
        'qr_verified' => 'QR label verified',
        'inventory_verified' => 'Inventory item verified',
        'alert_resolved' => 'Alert resolved',
        'request_created' => 'Personnel file requested',
        'request_approved' => 'File request approved',
        'request_rejected' => 'File request rejected',
        'request_dispatched' => 'File released on request',
        'request_received' => 'Requester acknowledged receipt',
        'request_return_confirmed' => 'Requester confirmed return',
        'request_returned' => 'File returned from request',
        'request_cancelled' => 'File request cancelled',
        'office_forwarded' => 'File forwarded to office',
        'office_action_recorded' => 'Office action recorded',
        'office_forwarded_on' => 'File forwarded to another office',
        'office_returned' => 'File returned to registry',
        'movement_reason_added' => 'Movement reason registered',
        'destination_office_added' => 'Destination office registered',
    ];
    return $labels[$type] ?? ucwords(str_replace('_', ' ', $type));
}

/**
 * Accounts allowed to receive action notifications for a registry. This uses
 * the same role/registry rules as the portal itself; the acting user is
 * excluded so their own action is not duplicated in their notification list.
 *
 * @return int[]
 */
function fm_file_notification_recipients(string $registry, int $actorId): array {
    try {
        $st = db()->query("SELECT DISTINCT u.* FROM users u
                           LEFT JOIN fm_user_roles ur ON ur.user_id=u.id
                           WHERE u.role='superadmin' OR ur.user_id IS NOT NULL
                           ORDER BY u.id");
        $global = ['fm_super_admin', 'fm_hr_records_admin', 'fm_registry_incharge',
                   'fm_movement_officer', 'fm_inventory_officer', 'fm_readonly'];
        $out = [];
        foreach ($st->fetchAll() as $row) {
            $uid = (int)$row['id'];
            if ($uid === $actorId) continue;
            $roles = fm_user_roles($row);
            if (!$roles) continue;
            if (!array_intersect($global, $roles)
                && !in_array($registry, fm_user_registries($row), true)) continue;
            $out[] = $uid;
        }
        return $out;
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Publishes every tracked file action to authorised users. Notifications are
 * linked directly to the file's permanent tracking/history page.
 */
function fm_notify_file_action(int $fileId, string $type, string $details, ?string $reference, int $actorId, string $actorName): void {
    try {
        $st = db()->prepare("SELECT f.file_no, f.registry_code, e.full_name
                             FROM fm_files f JOIN employees e ON e.id=f.employee_id WHERE f.id=?");
        $st->execute([$fileId]);
        $file = $st->fetch();
        if (!$file) return;

        $label = fm_file_action_label($type);
        $subject = $file['file_no'] . ' — ' . $file['full_name'];
        $message = $label . ' by ' . ($actorName ?: 'System') . ' on ' . $subject;
        if ($details !== '') $message .= '. ' . $details;
        if ($reference !== null && $reference !== '') $message .= ' (Ref: ' . $reference . '.)';

        foreach (fm_file_notification_recipients(fm_normalize_registry((string)$file['registry_code']), $actorId) as $uid) {
            notify('File tracking: ' . $label . ' — ' . (string)$file['file_no'], $message, 'user', [
                'target_user_id' => $uid,
                'kind' => 'file_action',
                'link' => '/file/file.php?id=' . $fileId,
                'created_by' => $actorId ?: null,
            ]);
        }
    } catch (\Throwable $e) { /* notifications never block a file action */ }
}

/** Users assigned to act on files held by an office. */
function fm_office_recipients(int $officeId, int $actorId): array {
    try {
        $st = db()->prepare("SELECT DISTINCT u.id, u.full_name FROM fm_office_users ou
                             JOIN users u ON u.id=ou.user_id
                             WHERE ou.office_id=? AND ou.can_action=1 ORDER BY u.id");
        $st->execute([$officeId]);
        $out = [];
        foreach ($st->fetchAll() as $row) {
            if ((int)$row['id'] !== $actorId) $out[] = (int)$row['id'];
        }
        return $out;
    } catch (\Throwable $e) {
        return [];
    }
}

/**
 * Notify the office that currently owns the next action on a forwarded file.
 * When no office contact has been assigned, the registry in-charge and
 * superadmins receive the notification instead.
 */
function fm_notify_office_action(int $fileId, int $officeId, string $type, string $details,
                                 ?string $reference, int $actorId, string $actorName, ?int $movementId = null): void {
    try {
        $st = db()->prepare("SELECT f.file_no, f.registry_code, e.full_name, o.name AS office_name
                             FROM fm_files f
                             JOIN employees e ON e.id=f.employee_id
                             LEFT JOIN fm_destination_offices o ON o.id=?
                             WHERE f.id=?");
        $st->execute([$officeId, $fileId]);
        $row = $st->fetch();
        if (!$row) return;
        $st->closeCursor();

        $recipients = fm_office_recipients($officeId, $actorId);
        if (!$recipients) {
            $fallback = db()->prepare("SELECT DISTINCT u.id FROM users u
                                       LEFT JOIN fm_user_roles ur ON ur.user_id=u.id
                                       WHERE u.role='superadmin' OR ur.role_code='fm_registry_incharge'
                                       ORDER BY u.id");
            $fallback->execute();
            foreach ($fallback->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $uid = (int)$uid;
                if ($uid !== $actorId) $recipients[] = $uid;
            }
            $fallback->closeCursor();
        }

        $label = fm_file_action_label($type);
        $subject = (string)$row['file_no'] . ' — ' . (string)$row['full_name'];
        $message = $label . ' by ' . ($actorName ?: 'System') . ' on ' . $subject;
        if (!empty($row['office_name'])) $message .= ' for ' . $row['office_name'];
        if ($details !== '') $message .= '. ' . $details;
        if ($reference !== null && $reference !== '') $message .= ' (Ref: ' . $reference . '.)';
        $link = $movementId ? '/file/office-flow.php?movement=' . $movementId : '/file/file.php?id=' . $fileId;

        foreach (array_unique($recipients) as $uid) {
            notify('Office action required: ' . $label . ' — ' . (string)$row['file_no'], $message, 'user', [
                'target_user_id' => $uid,
                'kind' => 'file_action',
                'link' => $link,
                'created_by' => $actorId ?: null,
            ]);
        }
    } catch (\Throwable $e) { /* notifications never block a file action */ }
}

/** Notifications attached to one file's tracking page, newest first. */
function fm_file_notifications(int $fileId, array $user): array {
    $link = '/file/file.php?id=' . $fileId;
    try {
        $st = db()->prepare("SELECT n.*, r.read_at AS read_at_user, u.full_name AS actor
                             FROM notifications n
                             LEFT JOIN notification_reads r ON r.notification_id=n.id AND r.user_id=:uid
                             LEFT JOIN users u ON u.id=n.created_by
                             WHERE n.kind='file_action' AND n.link=:link
                               AND (n.audience='all' OR (n.audience='user' AND n.target_user_id=:uid))
                             ORDER BY n.created_at DESC, n.id DESC LIMIT 30");
        $st->execute([':uid' => (int)$user['id'], ':link' => $link]);
        $rows = $st->fetchAll();
        foreach ($rows as $row) {
            if (empty($row['read_at_user'])) mark_notification_read((int)$row['id'], (int)$user['id']);
        }
        return $rows;
    } catch (\Throwable $e) {
        return [];
    }
}

/** Records a file timeline event, audit trail and tracking notification. */
function fm_file_event(int $fileId, string $type, string $details = '', ?string $reference = null): void {
    $actorId = (int)($_SESSION['user_id'] ?? 0);
    $actorName = (string)($_SESSION['user_name'] ?? '');
    if ($actorId > 0 && $actorName === '') {
        $st = db()->prepare("SELECT full_name FROM users WHERE id=?");
        $st->execute([$actorId]);
        $actorName = (string)$st->fetchColumn();
    }
    try {
        db()->prepare("INSERT INTO fm_file_events (file_id,event_type,details,reference,actor_id,created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([$fileId, $type, $details ?: null, $reference, $actorId ?: null]);
    } catch (\Throwable $e) { /* timeline must never block the action */ }
    fm_notify_file_action($fileId, $type, $details, $reference, $actorId, $actorName);
}

/** Movement audit events (separate from general file events). */
function fm_movement_event(int $movementId, string $type, string $details = ''): void {
    try {
        db()->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,?,?,?,NOW())")
            ->execute([$movementId, $type, $details ?: null, (int)($_SESSION['user_id'] ?? 0) ?: null]);
    } catch (\Throwable $e) {}
}
