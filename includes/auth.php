<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/* ─── Role meta ─── */
const ROLE_LABELS = [
    'superadmin'             => 'Super Admin',
    'regional_commander'     => 'Regional Commander',
    'division_commander'     => 'Division Commander',
    'directorate_commander'  => 'Directorate Commander',
    'station_commander'      => 'Station Commander',
    'unit_commander'         => 'Unit Commander',
    'post_commander'         => 'Post Commander',
    'signal_incharge'        => 'Signaler Incharge',
    'officer'                => 'Field Officer',
    'file_user'              => 'File Management User',
];
const ROLE_RANKS = [
    'superadmin' => 6, 'regional_commander' => 5, 'directorate_commander' => 5, 'division_commander' => 4,
    'station_commander' => 3, 'unit_commander' => 3, 'post_commander' => 2, 'signal_incharge' => 1, 'officer' => 1,
    'file_user' => 0,
];

function role_label(string $role): string { return ROLE_LABELS[$role] ?? ucfirst($role); }
function role_rank(string $role): int { return ROLE_RANKS[$role] ?? 0; }

function is_hrm_user(array $user): bool {
    if (($user['role'] ?? '') === 'superadmin') return true;
    $code = strtoupper((string)($user['directorate_code'] ?? ''));
    $name = strtolower(trim((string)($user['directorate_name'] ?? '')));
    return in_array($code, ['HR', 'HRM'], true)
        || in_array($name, ['human resource', 'human resource management'], true);
}

/* ─── Session helpers ─── */
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $stmt = db()->prepare("
        SELECT u.*,
               rg.name AS region_name, rg.code AS region_code,
               dv.name AS division_name,
               st.name AS station_name,
               pt.name AS post_name,
               dr.name AS directorate_name, dr.code AS directorate_code,
               un.name AS unit_name, un.code AS unit_code
        FROM users u
        LEFT JOIN regions   rg ON rg.id = u.region_id
        LEFT JOIN divisions dv ON dv.id = u.division_id
        LEFT JOIN stations  st ON st.id = u.station_id
        LEFT JOIN posts     pt ON pt.id = u.post_id
        LEFT JOIN directorates dr ON dr.id = u.directorate_id
        LEFT JOIN units     un ON un.id = u.unit_id
        WHERE u.id = ?
    ");
    $stmt->execute([(int)$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function require_login(): array {
    $u = current_user();
    if (!$u) { header('Location: /login.php'); exit; }
    return $u;
}

function require_role(array $roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); exit('Access denied.'); }
    return $u;
}

function require_min_rank(string $minRole): array {
    $u = require_login();
    if (role_rank($u['role']) < role_rank($minRole)) { http_response_code(403); exit('Access denied.'); }
    return $u;
}

/* ─── Login throttling ─── */
const MAX_LOGIN_ATTEMPTS    = 5;   // failed tries before lockout
const LOGIN_LOCKOUT_MINUTES = 20;  // cooldown once the limit is reached

/** Records a login outcome. On success the failed-attempt history is cleared. */
function record_login_attempt(string $username, bool $success): void {
    try {
        $pdo = db();
        if ($success) {
            $pdo->prepare("DELETE FROM login_attempts WHERE username = ?")->execute([$username]);
            return;
        }
        $pdo->prepare("INSERT INTO login_attempts (username, ip_address, success, attempted_at) VALUES (?,?,0,NOW())")
            ->execute([$username, $_SERVER['REMOTE_ADDR'] ?? null]);
        // Keep the table small — attempts only matter for a 20-minute window.
        $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    } catch (\Throwable $e) { /* never block login on audit failure */ }
}

/**
 * Minutes the account is still locked for (0 when attempts are allowed).
 * Locks once MAX_LOGIN_ATTEMPTS failures have occurred within the window;
 * unlocks LOGIN_LOCKOUT_MINUTES after the qualifying attempt.
 */
function login_lockout_minutes(string $username): int {
    try {
        $st = db()->prepare("SELECT attempted_at FROM login_attempts
                             WHERE username = ? AND success = 0
                             ORDER BY attempted_at DESC, id DESC
                             LIMIT 1 OFFSET ?");
        $st->execute([$username, MAX_LOGIN_ATTEMPTS - 1]);
        $t = $st->fetchColumn();
        if (!$t) return 0;
        $unlock = strtotime((string)$t) + LOGIN_LOCKOUT_MINUTES * 60;
        $remaining = $unlock - time();
        return $remaining > 0 ? (int)ceil($remaining / 60) : 0;
    } catch (\Throwable $e) {
        return 0;
    }
}

function login(string $username, string $password): bool {
    $stmt = db()->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $u = $stmt->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        // New session id + fresh CSRF token to prevent session fixation/replay.
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        $_SESSION['user_id']       = (int)$u['id'];
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token']    = bin2hex(random_bytes(32));
        // The landing page should be instant; offline replay/mirror can wait
        // until the next request from this session.
        $_SESSION['db_skip_maintenance_once'] = true;
        return true;
    }
    return false;
}

function logout(): void { $_SESSION = []; session_destroy(); }

/* ─── Hierarchy predicates ─── */
function is_superadmin(array $u): bool { return $u['role'] === 'superadmin'; }
function is_commander(array $u): bool  { return role_rank($u['role']) >= role_rank('post_commander'); }
function is_officer(array $u): bool    { return $u['role'] === 'officer'; }

/**
 * Returns [WHERE_clause, params_array] that filters an employees table alias by the user's scope.
 * Functional roles (directorate/unit commander) match employees' TEXT directorate/unit names.
 * @param string $a  Table alias for employees
 */
function scope_where(array $user, string $a = 'e'): array {
    if (($user['role'] ?? '') === 'signal_incharge') {
        return match (true) {
            (int)($user['region_id'] ?? 0) > 0      => ["{$a}.region_id=?", [(int)$user['region_id']]],
            (int)($user['unit_id'] ?? 0) > 0        => ((($user['directorate_name'] ?? '') !== '') && (($user['unit_name'] ?? '') !== ''))
                ? ["{$a}.directorate=? AND {$a}.unit=?", [(string)$user['directorate_name'], (string)$user['unit_name']]]
                : ['0=1', []],
            (int)($user['directorate_id'] ?? 0) > 0 => ((($user['directorate_name'] ?? '') !== ''))
                ? ["{$a}.directorate=?", [(string)$user['directorate_name']]]
                : ['0=1', []],
            default                                  => ['0=1', []],
        };
    }
    return match($user['role']) {
        'superadmin'         => ['1=1', []],
        'regional_commander' => ["{$a}.region_id=?",   [(int)$user['region_id']]],
        'division_commander' => ["{$a}.division_id=?", [(int)$user['division_id']]],
        'station_commander'  => ["{$a}.station_id=?",  [(int)$user['station_id']]],
        'post_commander',
        'officer'            => ["{$a}.post_id=?",     [(int)$user['post_id']]],
        'directorate_commander' => (($user['directorate_name'] ?? '') !== '')
            ? ["{$a}.directorate=?", [(string)$user['directorate_name']]]
            : ['0=1', []],
        'unit_commander' => ((($user['directorate_name'] ?? '') !== '') && (($user['unit_name'] ?? '') !== ''))
            ? ["{$a}.directorate=? AND {$a}.unit=?", [(string)$user['directorate_name'], (string)$user['unit_name']]]
            : ['0=1', []],
        default              => ['0=1', []],
    };
}

/** Returns [WHERE_clause, params] for scoping any table that has region/division/station/post_id columns. */
function scope_where_for(array $user, string $a = 'r'): array {
    if (($user['role'] ?? '') === 'signal_incharge') {
        return match (true) {
            (int)($user['region_id'] ?? 0) > 0      => ["{$a}.region_id=?", [(int)$user['region_id']]],
            (int)($user['unit_id'] ?? 0) > 0        => ["{$a}.unit_id=?", [(int)$user['unit_id']]],
            (int)($user['directorate_id'] ?? 0) > 0 => ["{$a}.directorate_id=?", [(int)$user['directorate_id']]],
            default                                  => ['0=1', []],
        };
    }
    return match($user['role']) {
        'superadmin'         => ['1=1', []],
        'regional_commander' => ["{$a}.region_id=?",   [(int)$user['region_id']]],
        'division_commander' => ["{$a}.division_id=?", [(int)$user['division_id']]],
        'station_commander'  => ["{$a}.station_id=?",  [(int)$user['station_id']]],
        'post_commander',
        'officer'            => ["{$a}.post_id=?",     [(int)$user['post_id']]],
        'directorate_commander' => ["{$a}.directorate_id=?", [(int)$user['directorate_id']]],
        'unit_commander'        => ["{$a}.unit_id=?",        [(int)$user['unit_id']]],
        default              => ['0=1', []],
    };
}

/** Can user manage (create/edit/delete) a target user? */
function can_manage_user(array $actor, array $target): bool {
    if ($actor['role'] === 'superadmin') return true;
    if (role_rank($actor['role']) <= role_rank($target['role'])) return false;
    // Must be in same or sub-scope
    return user_shares_scope($actor, $target);
}

function user_shares_scope(array $actor, array $target): bool {
    return match($actor['role']) {
        'regional_commander' => (int)$actor['region_id']   === (int)$target['region_id'],
        'division_commander' => (int)$actor['division_id'] === (int)$target['division_id'],
        'station_commander'  => (int)$actor['station_id']  === (int)$target['station_id'],
        'post_commander'     => (int)$actor['post_id']     === (int)$target['post_id'],
        'directorate_commander' => (int)$actor['directorate_id'] === (int)$target['directorate_id'],
        'unit_commander'     => (int)$actor['unit_id']     === (int)$target['unit_id'],
        'signal_incharge'    => (
            ((int)($actor['region_id'] ?? 0) > 0 && (int)$actor['region_id'] === (int)($target['region_id'] ?? 0))
            || ((int)($actor['directorate_id'] ?? 0) > 0 && (int)$actor['directorate_id'] === (int)($target['directorate_id'] ?? 0))
            || ((int)($actor['unit_id'] ?? 0) > 0 && (int)$actor['unit_id'] === (int)($target['unit_id'] ?? 0))
        ),
        default              => false,
    };
}

/** Roles a given actor is allowed to create. */
function creatable_roles(array $actor): array {
    $all = ['superadmin','regional_commander','directorate_commander','division_commander','station_commander','unit_commander','post_commander','signal_incharge','officer'];
    $rank = role_rank($actor['role']);
    return array_filter($all, fn($r) => role_rank($r) < $rank);
}

/** Scope display label for topbar */
function user_scope_label(array $u): string {
    if (in_array($u['role'] ?? '', ['directorate_commander','unit_commander','signal_incharge'], true)) {
        return $u['unit_name'] ?? $u['directorate_name'] ?? $u['post_name'] ?? $u['station_name'] ?? $u['division_name'] ?? $u['region_name'] ?? 'HQ';
    }
    return $u['post_name'] ?? $u['station_name'] ?? $u['division_name'] ?? $u['region_name'] ?? 'HQ';
}
