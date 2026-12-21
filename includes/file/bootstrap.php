<?php
declare(strict_types=1);

/**
 * Single entry point for every File Management page. It reuses the HRAS
 * session, database, CSRF and helper layer — there is no second login.
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/service_files.php';
require_once __DIR__ . '/service_movements.php';
require_once __DIR__ . '/service_requests.php';
require_once __DIR__ . '/service_documents.php';
require_once __DIR__ . '/service_office_flow.php';
require_once __DIR__ . '/service_stats.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/shell.php';

/** Convenience: output a flash message stored under the given key. */
function fm_flash_html(string $key = 'ok'): string {
    $msg = flash($key);
    if (!$msg) return '';
    $class = $key === 'err' ? 'fm-alert fm-alert-error' : 'fm-alert fm-alert-success';
    return '<div class="' . $class . '" role="alert">' . e($msg) . '</div>';
}

/** Read and clear both flash channels. */
function fm_flash_all(): string {
    return fm_flash_html('err') . fm_flash_html('ok');
}

/** Redirect helper that preserves a flash message. */
function fm_redirect(string $path, string $ok = '', string $err = ''): void {
    if ($ok !== '') flash('ok', $ok);
    if ($err !== '') flash('err', $err);
    header('Location: ' . $path);
    exit;
}

/** Normalise a result array from a service call into a redirect with flash. */
function fm_result_redirect(array $result, string $ok, string $failPath): void {
    if (!empty($result['ok'])) {
        fm_redirect($failPath, $ok);
    }
    fm_redirect($failPath, '', (string)($result['error'] ?? 'The operation could not be completed.'));
}
