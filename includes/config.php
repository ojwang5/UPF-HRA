<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Kampala');

define('APP_NAME', 'HUMAN RESOURCE ADMINISTRATION SYSTEM');
define('APP_ORG', 'UGANDA POLICE FORCE');
define('APP_MOTTO', 'PROTECT & SERVE');
define('BASE_PATH', dirname(__DIR__));

/* ═══ Database (MySQL / MariaDB — XAMPP) ═════════════════════════════════
 * Defaults match a standard XAMPP install: database "hras", user "root",
 * no password, on 127.0.0.1:3306. Override without editing this file by
 * copying includes/config.local.php.example to includes/config.local.php
 * (git-ignored) or by setting the DB_* environment variables in Apache
 * (SetEnv DB_PASS "..." in httpd-vhosts.conf).
 */
if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}
if (!defined('DB_HOST')) define('DB_HOST', (string)(getenv('DB_HOST') ?: '127.0.0.1'));
if (!defined('DB_PORT')) define('DB_PORT', (string)(getenv('DB_PORT') ?: '3306'));
if (!defined('DB_NAME')) define('DB_NAME', (string)(getenv('DB_NAME') ?: 'hras'));
if (!defined('DB_USER')) define('DB_USER', (string)(getenv('DB_USER') ?: 'root'));
if (!defined('DB_PASS')) define('DB_PASS', (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
if (!defined('DB_CHARSET')) define('DB_CHARSET', (string)(getenv('DB_CHARSET') ?: 'utf8mb4'));

/* ------------------------------------------------------------------ *
 * Dual database (online / offline)
 *
 * DB_DRIVER=auto   (default) try MySQL, fall back to local SQLite when the
 *                  MySQL server cannot be reached. Offline writes are
 *                  journaled and replayed to MySQL when it comes back.
 * DB_DRIVER=mysql  MySQL only (old behaviour; fails loudly when offline).
 * DB_DRIVER=sqlite Local SQLite only.
 *
 * DB_SQLITE_PATH   Local offline database (must be writable by PHP).
 * DB_MYSQL_TIMEOUT Seconds to wait for the MySQL probe before falling back.
 * DB_MIRROR_TTL    Seconds between MySQL -> SQLite mirror refreshes.
 * ------------------------------------------------------------------ */
if (!defined('DB_DRIVER')) define('DB_DRIVER', strtolower((string)(getenv('DB_DRIVER') ?: 'auto')));
if (!defined('DB_SQLITE_PATH')) define('DB_SQLITE_PATH', (string)(getenv('DB_SQLITE_PATH') ?: BASE_PATH . '/data/hras_offline.sqlite'));
if (!defined('DB_MYSQL_TIMEOUT')) define('DB_MYSQL_TIMEOUT', max(1, (int)(getenv('DB_MYSQL_TIMEOUT') ?: 2)));
if (!defined('DB_MIRROR_TTL')) define('DB_MIRROR_TTL', max(0, (int)(getenv('DB_MIRROR_TTL') ?: 300)));
/* While offline, wait this long before probing MySQL again so every request
 * does not pay the connection timeout. */
if (!defined('DB_OFFLINE_PROBE_COOLDOWN')) define('DB_OFFLINE_PROBE_COOLDOWN', max(1, (int)(getenv('DB_OFFLINE_PROBE_COOLDOWN') ?: 30)));

define('DB_DSN', sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
    DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
));

/**
 * Public URL for a local asset with a filemtime cache-buster, so browsers can
 * cache CSS/images aggressively without ever serving a stale copy after deploy.
 */
function asset_url(string $path): string {
    $path = '/' . ltrim($path, '/');
    $file = BASE_PATH . '/public' . $path;
    $ver  = @filemtime($file);
    return $path . ($ver ? '?v=' . $ver : '');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ═══ Security: sessions, CSRF, idle timeout ═════════════════════════════ */
/* Idle (inactivity) timeout in seconds before the user is signed out and
 * asked to log in again. Override with UPF_SESSION_TIMEOUT for testing. */
define('SESSION_IDLE_TIMEOUT', max(1, (int)(getenv('UPF_SESSION_TIMEOUT') ?: 600))); // 10 minutes

/** Per-session CSRF token (created lazily, rotated on login). */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

/** Hidden form field carrying the CSRF token. */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/* Idle timeout — sign the user out after too long without activity. */
if (!empty($_SESSION['user_id'])) {
    $__last = (int)($_SESSION['last_activity'] ?? time());
    if ((time() - $__last) > SESSION_IDLE_TIMEOUT) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        $_SESSION['last_activity'] = time();
        $_SESSION['_flash']['err'] = 'Your session expired after 10 minutes of inactivity. Please sign in again.';
        if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'login.php') {
            header('Location: /login.php?timeout=1');
            exit;
        }
    } else {
        $_SESSION['last_activity'] = time();
    }
}

/* CSRF enforcement — every state-changing POST must carry the session token. */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $__sent  = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $__known = (string)($_SESSION['csrf_token'] ?? '');
    if ($__known === '' || $__sent === '' || !hash_equals($__known, $__sent)) {
        if (empty($_SESSION['user_id'])) {
            // Session had already lapsed (or a stale page was re-submitted).
            header('Location: /login.php?timeout=1');
            exit;
        }
        http_response_code(419);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!doctype html><html><head><meta charset="utf-8"><title>Security check failed</title></head>'
           . '<body style="font-family:system-ui,-apple-system,Segoe UI,sans-serif;padding:48px;color:#334155">'
           . '<h2 style="color:#b91c1c">Security check failed</h2>'
           . '<p>The request could not be verified (invalid or missing CSRF token). '
           . 'Please go back, refresh the page and try again.</p></body></html>');
    }
}
