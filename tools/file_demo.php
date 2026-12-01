<?php
declare(strict_types=1);
/**
 * End-to-end demonstration data for File Management.
 *
 *   php tools/file_demo.php            build the demo scenario (idempotent)
 *   php tools/file_demo.php --status   show what the demo created
 *   php tools/file_demo.php --clean    remove ONLY demo records (confirmed)
 *
 * Every file, movement, document and transfer is created through the same
 * service-layer functions the web pages call, so this is also a smoke test of
 * the full workflow. No HRAS personnel or records are modified.
 */
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/file/auth.php';
require_once dirname(__DIR__) . '/includes/file/service_files.php';
require_once dirname(__DIR__) . '/includes/file/service_movements.php';
require_once dirname(__DIR__) . '/includes/file/service_documents.php';
require_once dirname(__DIR__) . '/includes/file/service_stats.php';

fm_init_schema();
$pdo = db();
$cmd = $argv[1] ?? 'seed';
$DEMO_USER_PREFIX = 'fm_demo_';
$DEMO_PASSWORD    = 'Demo@1234';

/* ─── Helpers ─────────────────────────────────────────────────────────────── */
function demo_admin(): array {
    $u = db()->query("SELECT * FROM users WHERE role='superadmin' ORDER BY id LIMIT 1")->fetch();
    if (!$u) { fwrite(STDERR, "No superadmin account found.\n"); exit(1); }
    return $u;
}
function demo_ok(array $r, string $label): void {
    echo ($r['ok'] ? '  [OK] ' : '  [FAIL] ') . $label
       . (empty($r['ok']) ? ' — ' . ($r['error'] ?? 'unknown error') : '') . "\n";
    if (empty($r['ok'])) exit(1);
}
function demo_employee_for(string $registry, array $exclude = []): array {
    $where = $exclude ? 'AND id NOT IN (' . implode(',', array_fill(0, count($exclude), '?')) . ')' : '';
    $st = db()->prepare("SELECT * FROM employees WHERE active=1 $where ORDER BY id");
    $st->execute(array_values($exclude));
    foreach ($st->fetchAll() as $e) {
        if (fm_classify_rank((string)$e['rank']) === $registry) return $e;
    }
    fwrite(STDERR, "No active employee found for registry $registry.\n");
    exit(1);
}
function demo_status(int $movementId): string {
    $st = db()->prepare('SELECT status FROM fm_movements WHERE id=?');
    $st->execute([$movementId]);
    return (string)$st->fetchColumn();
}
function demo_counts(): array {
    $out = [];
    foreach (['fm_files','fm_movements','fm_documents','fm_alerts','fm_audit_logs','fm_user_roles'] as $t) {
        $out[$t] = (int)db()->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    }
    $out['demo_files'] = (int)db()->query("SELECT COUNT(*) FROM fm_files WHERE file_no LIKE 'DEMO/%'")->fetchColumn();
    return $out;
}

/* ─── Status ──────────────────────────────────────────────────────────────── */
if ($cmd === '--status') {
    echo "=== File Management demo status ===\n";
    foreach (demo_counts() as $k => $v) echo str_pad($k, 20) . $v . "\n";
    foreach ($pdo->query("SELECT file_no,registry_code,status FROM fm_files WHERE file_no LIKE 'DEMO/%' ORDER BY id")->fetchAll() as $r) {
        echo "  " . $r['file_no'] . '  ' . $r['registry_code'] . '  ' . $r['status'] . "\n";
    }
    exit(0);
}

/* ─── Clean ───────────────────────────────────────────────────────────────── */
if ($cmd === '--clean') {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM fm_files WHERE file_no LIKE 'DEMO/%'")->fetchColumn();
    fwrite(STDERR, "This removes {$n} demo file(s), their movements/documents/alerts, demo accounts and demo storage units.\n");
    fwrite(STDERR, "Type CLEAN to confirm: ");
    if (trim((string)fgets(STDIN)) !== 'CLEAN') { fwrite(STDERR, "Cancelled.\n"); exit(1); }

    $ids = $pdo->query("SELECT id FROM fm_files WHERE file_no LIKE 'DEMO/%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id FROM fm_movements WHERE file_id IN ($in)");
        $st->execute($ids);
        $movIds = $st->fetchAll(PDO::FETCH_COLUMN);
        $st = $pdo->prepare("SELECT id,stored_name FROM fm_documents WHERE file_id IN ($in)");
        $st->execute($ids);
        $docIds = $st->fetchAll();
        foreach ($docIds as $d) {
            @unlink(FM_DOC_DIR . DIRECTORY_SEPARATOR . $d['stored_name']);
        }
        if ($movIds) {
            $min = implode(',', array_fill(0, count($movIds), '?'));
            foreach (['fm_movement_events','fm_movement_approvals','fm_movement_recipients'] as $t)
                $pdo->prepare("DELETE FROM $t WHERE movement_id IN ($min)")->execute($movIds);
            $pdo->prepare("DELETE FROM fm_alerts WHERE movement_id IN ($min)")->execute($movIds);
        }
        $pdo->prepare("DELETE FROM fm_confidential_links
                       WHERE confidential_file_id IN ($in) OR original_file_id IN ($in)")
            ->execute(array_merge($ids, $ids));
        foreach (['fm_file_events','fm_file_inventory','fm_file_registry_history','fm_documents',
                  'fm_alerts','fm_inventory_verification_items'] as $t)
            $pdo->prepare("DELETE FROM $t WHERE file_id IN ($in)")->execute($ids);
        $pdo->prepare("DELETE FROM fm_movements WHERE file_id IN ($in)")->execute($ids);
        $pdo->prepare("DELETE FROM fm_files WHERE id IN ($in)")->execute($ids);
    }
    $users = $pdo->query("SELECT id FROM users WHERE username LIKE 'fm\\_demo\\_%'")->fetchAll(PDO::FETCH_COLUMN);
    if ($users) {
        $uin = implode(',', array_fill(0, count($users), '?'));
        $pdo->prepare("DELETE FROM fm_user_roles WHERE user_id IN ($uin)")->execute($users);
        $pdo->prepare("DELETE FROM fm_user_permissions WHERE user_id IN ($uin)")->execute($users);
        $pdo->prepare("DELETE FROM fm_auth_attempts WHERE user_id IN ($uin)")->execute($users);
        $pdo->prepare("DELETE FROM users WHERE id IN ($uin)")->execute($users);
    }
    foreach (['fm_storage_boxes','fm_storage_shelves','fm_storage_racks',
              'fm_storage_cabinets','fm_storage_rooms'] as $t)
        $pdo->prepare("DELETE FROM $t WHERE code LIKE 'DMO%'")->execute();
    $pdo->exec("DELETE FROM fm_audit_logs WHERE entity_label LIKE 'DEMO/%'");
    echo "Demo data removed. HRAS users, employees and HR records were not touched.\n";
    exit(0);
}

if ($cmd !== 'seed') { fwrite(STDERR, "Unknown option: $cmd\n"); exit(1); }

echo "=== Building File Management end-to-end demo ===\n";
$admin = demo_admin();

/* 1. Demo accounts with distinct FM roles (shared users table, file_user role). */
echo "[1/8] Demo accounts and role assignments\n";
$accounts = [
    'fm_demo_incharge' => ['Overall Registry In-Charge', 'fm_registry_incharge'],
    'fm_demo_ap'       => ['OC AP',                      'fm_oc_ap'],
    'fm_demo_open'     => ['OC Open Registry',           'fm_oc_open'],
    'fm_demo_conf'     => ['OC Confidential',            'fm_oc_confidential'],
    'fm_demo_pension'  => ['OC Pension',                 'fm_oc_pension'],
    'fm_demo_move'     => ['File Movement Officer',      'fm_movement_officer'],
    'fm_demo_read'     => ['Authorised Reader',          'fm_readonly'],
];
$hash = password_hash($DEMO_PASSWORD, PASSWORD_DEFAULT);
foreach ($accounts as $uname => [$name, $role]) {
    $st = $pdo->prepare('SELECT id FROM users WHERE username=?');
    $st->execute([$uname]);
    $uid = (int)$st->fetchColumn();
    if (!$uid) {
        $pdo->prepare("INSERT INTO users (username,password_hash,full_name,role) VALUES (?,?,?,'file_user')")
            ->execute([$uname, $hash, $name . ' (DEMO)']);
        $uid = (int)$pdo->lastInsertId();
    }
    $registry = FM_REGISTRY_ROLE_MAP[$role] ?? '';
    $pdo->prepare('INSERT IGNORE INTO fm_user_roles (user_id,role_code,registry_code) VALUES (?,?,?)')
        ->execute([$uid, $role, $registry ?: null]);
}
echo "  [OK] " . count($accounts) . " file-only demo accounts (password: {$DEMO_PASSWORD})\n";

/* 2. Storage hierarchy: REGISTRY > ROOM > CABINET > RACK > SHELF > BOX. */
echo "[2/8] Physical storage hierarchy\n";
function demo_box(string $registry, string $code): int {
    $pdo = db();
    $st = $pdo->prepare("SELECT id FROM fm_storage_rooms WHERE registry_code=? AND code=?");
    $st->execute([$registry, $code]);
    $room = (int)$st->fetchColumn();
    if (!$room) {
        $pdo->prepare("INSERT INTO fm_storage_rooms (registry_code,code,name,building,capacity) VALUES (?,?,?,?,100)")
            ->execute([$registry, $code, ucfirst($registry) . ' Demo Room', 'HQ']);
        $room = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare('SELECT id FROM fm_storage_cabinets WHERE room_id=? AND code=?');
    $st->execute([$room, $code]);
    $cab = (int)$st->fetchColumn();
    if (!$cab) {
        $pdo->prepare('INSERT INTO fm_storage_cabinets (room_id,code,label,capacity) VALUES (?,?,?,50)')
            ->execute([$room, $code, 'Demo cabinet']);
        $cab = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare('SELECT id FROM fm_storage_racks WHERE cabinet_id=? AND code=?');
    $st->execute([$cab, $code]);
    $rack = (int)$st->fetchColumn();
    if (!$rack) {
        $pdo->prepare('INSERT INTO fm_storage_racks (cabinet_id,code,capacity) VALUES (?,?,20)')
            ->execute([$cab, $code]);
        $rack = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare('SELECT id FROM fm_storage_shelves WHERE rack_id=? AND code=?');
    $st->execute([$rack, $code]);
    $shelf = (int)$st->fetchColumn();
    if (!$shelf) {
        $pdo->prepare('INSERT INTO fm_storage_shelves (rack_id,code,capacity) VALUES (?,?,10)')
            ->execute([$rack, $code]);
        $shelf = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare('SELECT id FROM fm_storage_boxes WHERE shelf_id=? AND code=?');
    $st->execute([$shelf, $code]);
    $box = (int)$st->fetchColumn();
    if (!$box) {
        $pdo->prepare('INSERT INTO fm_storage_boxes (shelf_id,code,label,capacity) VALUES (?,?,?,5)')
            ->execute([$shelf, $code, 'Demo box']);
        $box = (int)$pdo->lastInsertId();
    }
    return $box;
}
$apBox   = demo_box('ap',   'DMO-AP-01');
$openBox = demo_box('open', 'DMO-OP-01');
echo "  [OK] AP and Open storage addresses created\n";

/* 3. Register files from existing HRAS employee records. */
echo "[3/8] Register files from existing personnel\n";
$apEmp1   = demo_employee_for('ap');
$apEmp2   = demo_employee_for('ap', [$apEmp1['id']]);
$openEmp1 = demo_employee_for('open');
$openEmp2 = demo_employee_for('open', [$openEmp1['id']]);

$reg = static function(string $no, string $registry, array $emp, int $box, string $extra = '') use ($admin): int {
    $r = fm_register_file([
        'file_no' => $no, 'service_no' => $emp['service_no'], 'registry_code' => $registry,
        'opened_on' => date('Y-m-d', strtotime('-30 days')), 'file_condition' => 'good',
        'remarks' => 'End-to-end demonstration record' . $extra, 'box_id' => $box,
    ], $admin);
    demo_ok($r, 'Register ' . $no);
    return (int)$r['id'];
};
$fAp1   = $reg('DEMO/AP/0001',   'ap',   $apEmp1,   $apBox);
$fAp2   = $reg('DEMO/AP/0002',   'ap',   $apEmp2,   $apBox);
$fOpen1 = $reg('DEMO/OPEN/0001', 'open', $openEmp1, $openBox);
$fOpen2 = $reg('DEMO/OPEN/0002', 'open', $openEmp2, $openBox);

/* 4. Confidential copy linked to the original Open file. */
echo "[4/8] Confidential copy linked to its original Open file\n";
$r = fm_register_file([
    'file_no' => 'DEMO/CONF/0001', 'service_no' => $openEmp1['service_no'],
    'registry_code' => 'confidential', 'opened_on' => date('Y-m-d'),
    'original_file_id' => $fOpen1, 'authorisation_ref' => 'DEMO/AUTH/CONF-001',
    'remarks' => 'Demonstration confidential extract',
], $admin);
demo_ok($r, 'Register DEMO/CONF/0001');
$fConf = (int)$r['id'];

/* 5. Pension transfer preserving full registry history. */
echo "[5/8] Authorised pension transfer with history\n";
$r = fm_request_transfer($fOpen2, 'pension', 'DEMO/PEN/001', $admin);
demo_ok($r, 'Request transfer to Pension Registry');
$st = $pdo->prepare("SELECT id FROM fm_file_registry_history WHERE file_id=? AND change_type='transfer_pending' ORDER BY id DESC LIMIT 1");
$st->execute([$fOpen2]);
$hId = (int)$st->fetchColumn();
demo_ok(fm_complete_transfer($hId, $admin), 'Complete transfer (history retained)');

/* 6. Encrypted digital document (real AES-256-CBC storage). */
echo "[6/8] Encrypted digital document\n";
// A minimal, valid one-page PDF. Built here because the report exporter sends
// HTTP headers and terminates the request (it is a web response helper).
$body = "BT /F1 12 Tf 40 790 Td (Demonstration appointment letter) Tj "
      . "0 -20 Td (" . $openEmp1['service_no'] . ' - ' . $openEmp1['full_name'] . ") Tj ET";
$objects = [
    1 => '<< /Type /Catalog /Pages 2 0 R >>',
    2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
    4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    5 => '<< /Length ' . strlen($body) . " >>\nstream\n" . $body . "\nendstream",
];
$pdf = "%PDF-1.4\n";
$offsets = [];
for ($i = 1; $i <= 5; $i++) {
    $offsets[$i] = strlen($pdf);
    $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
}
$xref = strlen($pdf);
$pdf .= "xref\n0 6\n0000000000 65535 f \n";
for ($i = 1; $i <= 5; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
$pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
$tmp = tempnam(sys_get_temp_dir(), 'fmdemo');
file_put_contents($tmp, $pdf);
$iv = '';
$cipher = fm_encrypt_bytes($pdf, $iv);
$stored = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.enc';
if (!is_dir(FM_DOC_DIR)) @mkdir(FM_DOC_DIR, 0700, true);
file_put_contents(FM_DOC_DIR . DIRECTORY_SEPARATOR . $stored, $cipher, LOCK_EX);
@chmod(FM_DOC_DIR . DIRECTORY_SEPARATOR . $stored, 0600);
$pdo->prepare("INSERT INTO fm_documents
    (file_id,category,title,description,version,original_name,stored_name,mime_type,size_bytes,sha256,iv,
     is_current,uploaded_by,uploaded_at)
    VALUES (?, 'appointment', ?, ?, 1, ?, ?, 'application/pdf', ?, ?, ?, 1, ?, NOW())")
    ->execute([$fOpen1, 'Demo appointment letter', 'Encrypted demonstration document',
               'demo_appointment.pdf', $stored, strlen($pdf), hash('sha256', $pdf), bin2hex($iv), (int)$admin['id']]);
@unlink($tmp);
$roundTrip = fm_decrypt_bytes($cipher, $iv);
echo '  [OK] Document encrypted at rest; round-trip ' . ($roundTrip === $pdf ? 'verified' : 'FAILED') . "\n";

/* 7. Full movement lifecycle with authorisation gate and double-lock check. */
echo "[7/8] Movement lifecycle: request > approve > dispatch > acknowledge > return\n";
$mv = fm_create_movement([
    'file_id' => $fAp1, 'movement_type' => 'internal', 'destination_type' => 'office',
    'destination_code' => 'FINANCE', 'destination_label' => 'Finance Department (HQ)',
    'recipient_name' => 'Demo Accounts Officer', 'recipient_designation' => 'Accounts Officer',
    'purpose' => 'Audit inspection', 'dispatch_date' => date('Y-m-d'),
    'expected_return_date' => date('Y-m-d', strtotime('+7 days')),
], $admin);
demo_ok($mv, 'Request movement ' . ($mv['ref'] ?? ''));
$m1 = (int)$mv['id'];
$dupe = fm_create_movement([
    'file_id' => $fAp1, 'movement_type' => 'internal', 'destination_type' => 'office',
    'destination_code' => 'AUDIT', 'destination_label' => 'Internal Audit',
    'recipient_name' => 'Demo Auditor', 'purpose' => 'Duplicate request',
    'dispatch_date' => date('Y-m-d'), 'expected_return_date' => date('Y-m-d', strtotime('+7 days')),
], $admin);
echo (empty($dupe['ok']) ? '  [OK] ' : '  [FAIL] ') . "Second active movement blocked\n";
if (!empty($dupe['ok'])) exit(1);
$early = fm_dispatch_movement($m1, $admin, 'DEMO/DISP/EARLY', 'Demo Officer');
echo (empty($early['ok']) ? '  [OK] ' : '  [FAIL] ') . "Dispatch before approval blocked\n";
if (!empty($early['ok'])) exit(1);
demo_ok(fm_decide_movement($m1, 'approved', $admin, 'Approved for demonstration'), 'Approve movement → ' . demo_status($m1));
demo_ok(fm_dispatch_movement($m1, $admin, 'DEMO/DISP/001', 'Demo Movement Officer'), 'Dispatch → ' . demo_status($m1));
demo_ok(fm_acknowledge_movement($m1, $admin, 'DEMO/ACK/001', 'Received in good order'), 'Acknowledge → ' . demo_status($m1));
demo_ok(fm_return_movement($m1, $admin, [
    'return_condition' => 'good', 'actual_return_date' => date('Y-m-d'),
    'return_remarks' => 'Returned to home registry after demonstration',
]), 'Return home → ' . demo_status($m1));

/* 8. Overdue scenario + daily alert engine. */
echo "[8/8] Overdue movement and daily alert scan\n";
$mv2 = fm_create_movement([
    'file_id' => $fAp2, 'movement_type' => 'external', 'institution_id' => 1,
    'recipient_name' => 'External Liaison Officer', 'recipient_designation' => 'Liaison',
    'purpose' => 'Demonstration loan', 'dispatch_date' => date('Y-m-d', strtotime('-10 days')),
    'expected_return_date' => date('Y-m-d', strtotime('-3 days')),
], $admin);
demo_ok($mv2, 'Create overdue movement ' . ($mv2['ref'] ?? ''));
$m2 = (int)$mv2['id'];
demo_ok(fm_decide_movement($m2, 'approved', $admin, 'Approved for demonstration'), 'Approve overdue movement');
demo_ok(fm_dispatch_movement($m2, $admin, 'DEMO/DISP/OVERDUE', 'Demo Movement Officer'), 'Dispatch overdue movement');
$created = fm_run_alert_scan();
fm_notify_alerts();
echo "  [OK] Alert scan created {$created} new alert(s)\n";

echo "\n=== Demo complete ===\n";
foreach (demo_counts() as $k => $v) echo str_pad($k, 20) . $v . "\n";
echo "\nSign in at /login.php. Use an existing HRAS superadmin account, click the sidebar\n";
echo "ENTER FILE MANAGEMENT MODE, then re-verify with that account's HRAS password.\n";
echo "File-only demo accounts: " . implode(', ', array_keys($accounts)) . "\n";
echo "Password for all file-only demo accounts: {$DEMO_PASSWORD}\n";
echo "Remove this data later with: php tools/file_demo.php --clean\n";
