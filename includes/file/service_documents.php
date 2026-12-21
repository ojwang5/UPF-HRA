<?php
declare(strict_types=1);
require_once __DIR__ . '/service_files.php';

define('FM_DOC_DIR', dirname(BASE_PATH) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'fm_documents');
define('FM_DOC_KEY_FILE', dirname(BASE_PATH) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'fm_doc_key.bin');

const FM_DOC_CATEGORIES = [
    'appointment' => 'Appointment Letter',
    'posting' => 'Posting Letter',
    'promotion' => 'Promotion Letter',
    'disciplinary' => 'Disciplinary Document',
    'training' => 'Training Record',
    'leave' => 'Leave Record',
    'pension' => 'Pension Document',
    'correspondence' => 'Other Correspondence',
];

const FM_DOC_MIMES = [
    'pdf'  => 'application/pdf',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
];

/** Encryption key: deployment env wins; otherwise a one-time local key file. */
function fm_doc_key(): string {
    $env = (string)(getenv('UPF_FM_DOC_KEY') ?: '');
    if ($env !== '') {
        $hex = @hex2bin($env);
        if ($hex !== false && strlen($hex) === 32) return $hex;
        if (strlen($env) === 32) return $env;
    }
    if (!is_dir(FM_DOC_DIR)) @mkdir(FM_DOC_DIR, 0700, true);
    if (!is_file(FM_DOC_KEY_FILE)) {
        $key = random_bytes(32);
        if (@file_put_contents(FM_DOC_KEY_FILE, $key, LOCK_EX) === false) {
            throw new RuntimeException('Document encryption key could not be created. Check data/ permissions.');
        }
        @chmod(FM_DOC_KEY_FILE, 0600);
        return $key;
    }
    $key = (string)@file_get_contents(FM_DOC_KEY_FILE);
    if (strlen($key) !== 32) throw new RuntimeException('Document encryption key is invalid.');
    return $key;
}

function fm_encrypt_bytes(string $plain, string &$iv): string {
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'aes-256-cbc', fm_doc_key(), OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) throw new RuntimeException('Encryption failed.');
    return $cipher;
}

function fm_decrypt_bytes(string $cipher, string $iv): string {
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', fm_doc_key(), OPENSSL_RAW_DATA, $iv);
    if ($plain === false) throw new RuntimeException('Document could not be decrypted.');
    return $plain;
}

/**
 * Validates extension, declared MIME, detected MIME and the actual file
 * signature. Executables and disguised uploads are rejected.
 *
 * @return array{ok:bool,error?:string,ext?:string,mime?:string}
 */
function fm_validate_upload(array $file): array {
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No file was uploaded or the upload failed.'];
    }
    $max = (int)fm_setting('fm_document_max_bytes', '10485760');
    if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $max) {
        return ['ok' => false, 'error' => 'File must be between 1 byte and ' . round($max / 1048576) . ' MB.'];
    }
    $tmp = (string)$file['tmp_name'];
    if (!is_uploaded_file($tmp)) return ['ok' => false, 'error' => 'Invalid upload source.'];

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!isset(FM_DOC_MIMES[$ext])) {
        return ['ok' => false, 'error' => 'Only PDF, PNG, JPG and JPEG documents are accepted.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detected = (string)$finfo->file($tmp);
    if ($detected !== FM_DOC_MIMES[$ext]) {
        return ['ok' => false, 'error' => 'The file content does not match its extension (' . $detected . ').'];
    }
    $head = (string)@file_get_contents($tmp, false, null, 0, 16);
    $valid = match ($ext) {
        'pdf' => str_starts_with($head, '%PDF-'),
        'png' => str_starts_with($head, "\x89PNG\r\n\x1a\n"),
        'jpg', 'jpeg' => str_starts_with($head, "\xff\xd8\xff"),
        default => false,
    };
    if (!$valid) return ['ok' => false, 'error' => 'The uploaded file is not a valid document image/PDF.'];
    return ['ok' => true, 'ext' => $ext, 'mime' => FM_DOC_MIMES[$ext]];
}

/**
 * Stores a validated document encrypted at rest under a randomised name.
 * Uploading a new document of the same category creates a new version and
 * marks previous versions as not current.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function fm_store_document(array $file, array $in, array $user): array {
    $fileId = (int)($in['file_id'] ?? 0);
    $fileRow = $fileId ? fm_get_file($fileId) : null;
    if (!$fileRow) return ['ok' => false, 'error' => 'File not found.'];
    if (!fm_can('fm.document.upload', $fileRow['registry_code'], $user)) {
        return ['ok' => false, 'error' => 'You may not upload documents to this registry.'];
    }
    $category = (string)($in['category'] ?? 'correspondence');
    if (!isset(FM_DOC_CATEGORIES[$category])) return ['ok' => false, 'error' => 'Invalid document category.'];
    $title = trim((string)($in['title'] ?? '')) ?: FM_DOC_CATEGORIES[$category];
    $check = fm_validate_upload($file);
    if (!$check['ok']) return $check;

    $raw = (string)@file_get_contents((string)$file['tmp_name']);
    if ($raw === '') return ['ok' => false, 'error' => 'The uploaded file is empty.'];
    try {
        $iv = '';
        $cipher = fm_encrypt_bytes($raw, $iv);
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
    $stored = date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.enc';
    if (!is_dir(FM_DOC_DIR)) @mkdir(FM_DOC_DIR, 0700, true);
    if (@file_put_contents(FM_DOC_DIR . DIRECTORY_SEPARATOR . $stored, $cipher, LOCK_EX) === false) {
        return ['ok' => false, 'error' => 'Could not store the document on the server.'];
    }
    @chmod(FM_DOC_DIR . DIRECTORY_SEPARATOR . $stored, 0600);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $prev = $pdo->prepare("SELECT id FROM fm_documents WHERE file_id=? AND category=? AND is_current=1 ORDER BY id DESC LIMIT 1");
        $prev->execute([$fileId, $category]);
        $previousId = (int)$prev->fetchColumn();
        if ($previousId) {
            $pdo->prepare("UPDATE fm_documents SET is_current=0 WHERE id=?")->execute([$previousId]);
        }
        $verStmt = $pdo->prepare("SELECT COALESCE(MAX(version),0)+1 FROM fm_documents WHERE file_id=? AND category=?");
        $verStmt->execute([$fileId, $category]);
        $version = (int)$verStmt->fetchColumn();

        $documentUid = fm_new_document_uid();
        $st = $pdo->prepare("INSERT INTO fm_documents
            (document_uid,file_id,category,title,description,version,original_name,stored_name,mime_type,size_bytes,sha256,iv,
             is_current,supersedes_id,uploaded_by,uploaded_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?,NOW())");
        $st->execute([
            $documentUid, $fileId, $category, $title, trim((string)($in['description'] ?? '')) ?: null, $version,
            mb_substr((string)$file['name'], 0, 250), $stored, $check['mime'], (int)$file['size'],
            hash('sha256', $raw), bin2hex($iv), $previousId ?: null, (int)$user['id'],
        ]);
        $docId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @unlink(FM_DOC_DIR . DIRECTORY_SEPARATOR . $stored);
        return ['ok' => false, 'error' => 'Could not save the document record.'];
    }
    fm_file_event($fileId, 'document_uploaded', $title . ' (v' . $version . ')', $stored);
    fm_audit('Document uploaded', 'document', $docId, $title, 'File #' . $fileRow['file_no'] . ' · version ' . $version);
    return ['ok' => true, 'id' => $docId];
}

/** Total documents ever added to a file (all versions), plus current count. */
function fm_document_counts(int $fileId): array {
    $st = db()->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN is_current=1 THEN 1 ELSE 0 END) AS current_count
                         FROM fm_documents WHERE file_id=?');
    $st->execute([$fileId]);
    $row = $st->fetch();
    $st->closeCursor();
    return ['total' => (int)($row['total'] ?? 0), 'current' => (int)($row['current_count'] ?? 0)];
}

function fm_documents_for(int $fileId, bool $currentOnly = false): array {
    $sql = "SELECT d.*, u.full_name AS uploader, f.registry_code
            FROM fm_documents d
            JOIN fm_files f ON f.id=d.file_id
            LEFT JOIN users u ON u.id=d.uploaded_by
            WHERE d.file_id=?" . ($currentOnly ? ' AND d.is_current=1' : '') . "
            ORDER BY d.category, d.version DESC";
    $st = db()->prepare($sql);
    $st->execute([$fileId]);
    return $st->fetchAll();
}

/** Every document read goes through this permission check and is logged. */
function fm_document_access(int $docId, string $action, array $user): ?array {
    $st = db()->prepare("SELECT d.*, f.registry_code, f.file_no, f.qr_token, e.full_name, e.service_no
                         FROM fm_documents d
                         JOIN fm_files f ON f.id=d.file_id
                         JOIN employees e ON e.id=f.employee_id
                         WHERE d.id=?");
    $st->execute([$docId]);
    $doc = $st->fetch();
    if (!$doc) return null;
    $needed = $action === 'download' ? 'fm.document.download' : 'fm.document.view';
    if (!fm_can($needed, $doc['registry_code'], $user)) return null;

    db()->prepare("INSERT INTO fm_document_access_logs (document_id,file_id,user_id,action,ip_address,user_agent,created_at)
                   VALUES (?,?,?,?,?,?,NOW())")
        ->execute([$docId, (int)$doc['file_id'], (int)$user['id'], $action,
                   $_SERVER['REMOTE_ADDR'] ?? null, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500)]);
    fm_audit('Document ' . $action, 'document', $docId, (string)$doc['title'], 'File #' . $doc['file_no']);
    if (in_array($action, ['preview', 'download'], true)) {
        fm_file_event((int)$doc['file_id'], $action === 'download' ? 'document_downloaded' : 'document_previewed',
                      (string)$doc['title']);
    }
    return $doc;
}

/** Streams the decrypted document. Never exposes a public URL or the key. */
function fm_stream_document(array $doc, bool $forceDownload = true): void {
    $path = FM_DOC_DIR . DIRECTORY_SEPARATOR . $doc['stored_name'];
    if (!is_file($path)) { http_response_code(404); exit('Stored document is missing.'); }
    try {
        $ivHex = (string)$doc['iv'];
        if (preg_match('/\A[0-9a-f]{32}\z/i', $ivHex) !== 1) {
            throw new RuntimeException('Document IV is invalid.');
        }
        $iv = hex2bin($ivHex);
        if ($iv === false) throw new RuntimeException('Document IV is invalid.');
        $plain = fm_decrypt_bytes((string)@file_get_contents($path), $iv);
    } catch (\Throwable $e) {
        http_response_code(500);
        exit('Document could not be opened.');
    }
    if (hash('sha256', $plain) !== $doc['sha256']) {
        http_response_code(500);
        exit('Document integrity check failed.');
    }
    $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string)$doc['original_name']) ?: 'document';
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Length: ' . strlen($plain));
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'; sandbox');
    header('Cache-Control: private, no-store, max-age=0');
    header('Content-Disposition: ' . ($forceDownload ? 'attachment' : 'inline') . '; filename="' . $safeName . '"');
    echo $plain;
    exit;
}

function fm_document_access_log(int $docId): array {
    $st = db()->prepare("SELECT a.*, u.full_name FROM fm_document_access_logs a
                         LEFT JOIN users u ON u.id=a.user_id WHERE a.document_id=?
                         ORDER BY a.created_at DESC, a.id DESC LIMIT 100");
    $st->execute([$docId]);
    return $st->fetchAll();
}

function fm_delete_document(int $docId, array $user): array {
    $st = db()->prepare("SELECT d.*, f.registry_code FROM fm_documents d JOIN fm_files f ON f.id=d.file_id WHERE d.id=?");
    $st->execute([$docId]);
    $doc = $st->fetch();
    if (!$doc) return ['ok' => false, 'error' => 'Document not found.'];
    if (!fm_can('fm.document.delete', $doc['registry_code'], $user)) return ['ok' => false, 'error' => 'Not authorised.'];
    if (!$doc['is_current']) return ['ok' => false, 'error' => 'Only the current version can be removed.'];
    db()->prepare("UPDATE fm_documents SET is_current=0 WHERE id=?")->execute([$docId]);
    fm_file_event((int)$doc['file_id'], 'document_deleted', (string)$doc['title']);
    fm_audit('Document removed', 'document', $docId, (string)$doc['title'], 'Marked as not current; encrypted copy retained.');
    return ['ok' => true];
}
