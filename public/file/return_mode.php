<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

/** Securely drop the elevated file-mode authorization without ending the HRAS session. */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /file/index.php');
    exit;
}
$user = current_user();
if (!$user) {
    header('Location: /login.php');
    exit;
}
if (fm_is_file_only($user)) {
    // File-only accounts have no HRAS mode to return to.
    header('Location: /file/index.php');
    exit;
}

$wasElevated = fm_clear_elevation();
fm_audit('Returned to HRAS mode', 'session', (int)$user['id'], (string)($user['full_name'] ?? ''),
         'File Management authorization revoked; HRAS session retained', 'file');
log_activity('Returned to HRAS mode', 'user', (string)($user['username'] ?? ''), (int)$user['id'],
             'File Management elevated session revoked without logout');
flash('ok', 'You have returned to HRAS mode. Your session remains signed in.');
header('Location: /');
exit;
