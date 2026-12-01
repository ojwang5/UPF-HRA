<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

/* ─── Registries and rank classification ───────────────────────────────── */

function fm_registry_name(string $code): string {
    $code = fm_normalize_registry($code);
    $names = [
        'ap' => 'AP Registry', 'open' => 'Open Registry',
        'confidential' => 'Confidential Registry', 'pension' => 'Pension Registry',
    ];
    return $names[$code] ?? $code;
}

/**
 * Physical arrangement rule for a registry.
 * AP and Pension are filed by force number; Open and Confidential are grouped
 * alphabetically by officer name and then ascending within each letter.
 */
function fm_registry_order_sql(string $code): string {
    $code = fm_normalize_registry($code);
    return match ($code) {
        // Force numbers can contain letters and digits; compare their numeric
        // part first so UPF/9 sorts before UPF/10, then break ties naturally.
        'ap', 'pension' => "CAST(REGEXP_REPLACE(e.service_no, '[^0-9]', '') AS UNSIGNED) ASC,
                            e.service_no ASC, e.full_name ASC, f.id DESC",
        'open', 'confidential' => 'e.full_name ASC, e.service_no ASC, f.id DESC',
        default => 'f.id DESC',
    };
}

/** The HRAS rank bands have fixed registry assignments. */
function fm_fixed_registry_for_rank(string $rank): ?string {
    $upper = strtoupper(trim($rank));
    $ap = ['CIVILIAN','SPC','PPC','PC','L/CPL','CPL','SGT','S/SGT','HC','HCM',
           'PRIVATE','CONSTABLE','CORPORAL','SERGEANT'];
    $open = ['AIP','IP','ASP','SP','SSP','ACP','CP','SCP','AIGP','CJS','DIGP','IGP','INSPECTOR'];
    if (in_array($upper, $ap, true)) return 'ap';
    if (in_array($upper, $open, true)) return 'open';
    return null;
}

/** Rank → registry; only non-standard ranks use the configurable rule table. */
function fm_classify_rank(string $rank): string {
    $rank = trim($rank);
    if ($rank === '') return '';
    $fixedRegistry = fm_fixed_registry_for_rank($rank);
    if ($fixedRegistry !== null) return $fixedRegistry;
    $st = db()->prepare("SELECT registry_code FROM fm_rank_registry_rules
                         WHERE active=1 AND UPPER(rank)=UPPER(?) LIMIT 1");
    $st->execute([$rank]);
    $code = $st->fetchColumn();
    return $code ? fm_normalize_registry((string)$code) : '';
}

function fm_status_label(string $status): string {
    return [
        'in_registry' => 'In Registry', 'outside_registry' => 'Outside Registry',
        'in_transit' => 'In Transit', 'missing' => 'Missing',
        'retired' => 'Retired', 'transferred' => 'Transferred',
    ][$status] ?? ucfirst($status);
}

function fm_condition_label(string $c): string {
    return ['good'=>'Good','fair'=>'Fair','damaged'=>'Damaged','poor'=>'Poor'][$c] ?? ucfirst($c);
}

function fm_status_badge(string $status): string {
    $class = [
        'in_registry' => 'badge-green', 'outside_registry' => 'badge-amber',
        'in_transit' => 'badge-blue', 'missing' => 'badge-red',
        'retired' => 'badge-slate', 'transferred' => 'badge-purple',
    ][$status] ?? 'badge-slate';
    return '<span class="badge ' . $class . '">' . e(fm_status_label($status)) . '</span>';
}

/* ─── Employee lookup (never inserts a personnel record) ────────────────── */

function fm_lookup_employee(string $serviceNo): ?array {
    $serviceNo = strtoupper(trim($serviceNo));
    if ($serviceNo === '') return null;
    $st = db()->prepare("SELECT e.*, rg.name AS region_name, st.name AS station_name,
                                dv.name AS division_name, dr.name AS directorate_name
                         FROM employees e
                         LEFT JOIN regions rg ON rg.id=e.region_id
                         LEFT JOIN divisions dv ON dv.id=e.division_id
                         LEFT JOIN stations st ON st.id=e.station_id
                         LEFT JOIN directorates dr ON dr.name=e.directorate
                         WHERE UPPER(e.service_no)=? LIMIT 1");
    $st->execute([$serviceNo]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Employees whose most recent recorded daily status is `retired`. The HRAS
 * core stores status transitions in daily_status; employees.active is also
 * checked so an officer who was never given a status row is not missed.
 */
function fm_retired_employees(): array {
    return db()->query("SELECT e.*, ds.status AS latest_status, ds.date AS status_date,
                               rg.name AS region_name, dv.name AS division_name
                        FROM employees e
                        JOIN daily_status ds ON ds.id = (
                            SELECT MAX(d2.id) FROM daily_status d2 WHERE d2.employee_id = e.id
                        )
                        LEFT JOIN regions rg ON rg.id = e.region_id
                        LEFT JOIN divisions dv ON dv.id = e.division_id
                        WHERE ds.status = 'retired' OR e.active = 0
                        ORDER BY e.full_name")->fetchAll();
}

function fm_is_employee_retired(int $employeeId): bool {
    $st = db()->prepare("SELECT ds.status FROM daily_status ds
                         WHERE ds.employee_id=? ORDER BY ds.id DESC LIMIT 1");
    $st->execute([$employeeId]);
    return (string)$st->fetchColumn() === 'retired';
}

function fm_generate_file_no(): string {
    $prefix = fm_setting('fm_file_no_prefix', 'UPF/FM');
    $year = date('Y');
    $st = db()->prepare("SELECT COUNT(*) FROM fm_files WHERE file_no LIKE ?");
    $st->execute([$prefix . '/' . $year . '/%']);
    $next = (int)$st->fetchColumn() + 1;
    return sprintf('%s/%s/%05d', $prefix, $year, $next);
}

function fm_generate_ref(string $prefix): string {
    return $prefix . '/' . date('Y') . '/' . strtoupper(bin2hex(random_bytes(4)));
}

/* ─── Single file record ────────────────────────────────────────────────── */

function fm_get_file(int $id): ?array {
    $st = db()->prepare("SELECT f.*, e.service_no, e.full_name, e.rank, e.gender, e.phone,
                                e.directorate, e.unit, e.email,
                                rg.name AS region_name, dv.name AS division_name,
                                st.name AS station_name, pt.name AS post_name,
                                u.full_name AS custodian_name
                         FROM fm_files f
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN regions rg ON rg.id=e.region_id
                         LEFT JOIN divisions dv ON dv.id=e.division_id
                         LEFT JOIN stations st ON st.id=e.station_id
                         LEFT JOIN posts pt ON pt.id=e.post_id
                         LEFT JOIN users u ON u.id=f.current_custodian_id
                         WHERE f.id=?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function fm_get_file_by_qr(string $token): ?array {
    $st = db()->prepare("SELECT id FROM fm_files WHERE qr_token=? LIMIT 1");
    $st->execute([trim($token)]);
    $id = $st->fetchColumn();
    return $id ? fm_get_file((int)$id) : null;
}

/** Files visible to the current user, with optional filters. */
function fm_files_query(array $filters = [], ?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $where = ["f.registry_code IN ($in)"];
    $params = $allowed;

    $singleRegistry = '';
    if (!empty($filters['registry'])) {
        $registry = fm_normalize_registry((string)$filters['registry']);
        if (in_array($registry, $allowed, true)) {
            $where[] = 'f.registry_code=?';
            $params[] = $registry;
            $singleRegistry = $registry;
        }
    }
    if (!empty($filters['status'])) { $where[] = 'f.status=?'; $params[] = $filters['status']; }
    if (!empty($filters['term'])) {
        $t = '%' . trim((string)$filters['term']) . '%';
        $where[] = '(f.file_no LIKE ? OR e.service_no LIKE ? OR e.full_name LIKE ? OR e.rank LIKE ?)';
        array_push($params, $t, $t, $t, $t);
    }
    if (!empty($filters['rank'])) { $where[] = 'e.rank=?'; $params[] = $filters['rank']; }
    if (!empty($filters['from'])) { $where[] = 'f.opened_on>=?'; $params[] = $filters['from']; }
    if (!empty($filters['to'])) { $where[] = 'f.opened_on<=?'; $params[] = $filters['to']; }

    $sql = "SELECT f.*, e.service_no, e.full_name, e.rank, e.directorate, e.unit,
                   rg.name AS region_name, u.full_name AS custodian_name,
                   inv.current_box_id, b.code AS box_code, sh.code AS shelf_code,
                   rk.code AS rack_code, cb.code AS cabinet_code, rm.code AS room_code
            FROM fm_files f
            JOIN employees e ON e.id=f.employee_id
            LEFT JOIN regions rg ON rg.id=e.region_id
            LEFT JOIN users u ON u.id=f.current_custodian_id
            LEFT JOIN fm_file_inventory inv ON inv.file_id=f.id
            LEFT JOIN fm_storage_boxes b ON b.id=inv.current_box_id
            LEFT JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
            LEFT JOIN fm_storage_racks rk ON rk.id=sh.rack_id
            LEFT JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
            LEFT JOIN fm_storage_rooms rm ON rm.id=cb.room_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY " . ($singleRegistry !== ''
                ? fm_registry_order_sql($singleRegistry)
                : "FIELD(f.registry_code,'ap','open','confidential','pension'), e.full_name ASC, f.id DESC");
    if (!empty($filters['limit'])) {
        $sql .= ' LIMIT ' . max(1, min(500, (int)$filters['limit']));
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/* ─── Registration ──────────────────────────────────────────────────────── */

/**
 * Registers a physical personnel file. The employee row is only read; it is
 * never duplicated. Atomic so two officers cannot register the same original.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function fm_register_file(array $in, array $user): array {
    $serviceNo = strtoupper(trim((string)($in['service_no'] ?? '')));
    $registry  = fm_normalize_registry((string)($in['registry_code'] ?? ''));
    $fileNo    = trim((string)($in['file_no'] ?? ''));
    $openedOn  = (string)($in['opened_on'] ?? date('Y-m-d'));
    $condition = (string)($in['file_condition'] ?? 'good');
    $remarks   = trim((string)($in['remarks'] ?? ''));

    if ($serviceNo === '') return ['ok' => false, 'error' => 'Force number is required.'];
    if (!in_array($registry, fm_user_registries($user), true) || !fm_can('fm.file.register', $registry, $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to register files in this registry.'];
    }
    if (!in_array($registry, FM_REGISTRY_CODES, true)) return ['ok' => false, 'error' => 'Invalid registry.'];
    if ($registry === 'pension') {
        return ['ok' => false, 'error' => 'Pension files must be transferred through the authorised registry-transfer workflow.'];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $openedOn) || !checkdate((int)substr($openedOn,5,2), (int)substr($openedOn,8,2), (int)substr($openedOn,0,4))) {
        return ['ok' => false, 'error' => 'A valid file opening date is required.'];
    }
    if (!in_array($condition, ['good','fair','damaged','poor'], true)) {
        return ['ok' => false, 'error' => 'Invalid file condition.'];
    }
    $emp = fm_lookup_employee($serviceNo);
    if (!$emp) return ['ok' => false, 'error' => 'No personnel record found for force number ' . $serviceNo . '.'];

    $derived = fm_classify_rank((string)$emp['rank']);
    if ($derived === '') {
        return ['ok' => false, 'error' => 'No registry rule is configured for rank ' . $emp['rank'] . '. Contact the File Management administrator.'];
    }
    if ($registry === 'ap' && $derived !== 'ap') {
        return ['ok' => false, 'error' => 'Rank ' . $emp['rank'] . ' belongs in the Open Registry, not AP Registry.'];
    }
    if ($registry === 'open' && $derived !== 'open') {
        return ['ok' => false, 'error' => 'Rank ' . $emp['rank'] . ' belongs in the AP Registry, not Open Registry.'];
    }
    if ($registry === 'confidential') {
        $originalId = (int)($in['original_file_id'] ?? 0);
        if ($originalId <= 0) {
            return ['ok' => false, 'error' => 'A confidential copy must reference an original Open Registry file.'];
        }
        $orig = fm_get_file($originalId);
        if (!$orig || $orig['registry_code'] !== 'open') {
            return ['ok' => false, 'error' => 'The original file must be an Open Registry file.'];
        }
        if ((int)$orig['employee_id'] !== (int)$emp['id']) {
            return ['ok' => false, 'error' => 'The original file belongs to a different officer.'];
        }
        $authRef = trim((string)($in['authorisation_ref'] ?? ''));
        if ($authRef === '') return ['ok' => false, 'error' => 'Authorisation reference is required for a confidential copy.'];
    }

    $boxId = (int)($in['box_id'] ?? 0);
    if ($boxId > 0) {
        $address = fm_box_address($boxId);
        if (!$address || $address['registry_code'] !== $registry) {
            return ['ok' => false, 'error' => 'The selected storage box must belong to the selected registry.'];
        }
    }
    $custodianId = (int)(($in['custodian_id'] ?? 0) ?: $user['id']);
    $custodianStmt = db()->prepare('SELECT id, role FROM users WHERE id=?');
    $custodianStmt->execute([$custodianId]);
    $custodian = $custodianStmt->fetch();
    if (!$custodian || !in_array($registry, fm_user_registries($custodian), true)) {
        return ['ok' => false, 'error' => 'The selected custodian is not authorised for this registry.'];
    }

    if ($fileNo === '') $fileNo = fm_generate_file_no();

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("INSERT INTO fm_files
            (file_no,employee_id,qr_token,registry_code,home_registry_code,opened_on,file_condition,
             status,current_location,home_location,current_custodian_id,remarks,created_by,created_at)
            VALUES (?,?,?,?,?,?,?,'in_registry',?,?,?,?,?,NOW())");
        $location = trim((string)($in['current_location'] ?? '')) ?: fm_registry_name($registry) . ' — main store';
        $st->execute([
            $fileNo, (int)$emp['id'], bin2hex(random_bytes(16)), $registry, $registry, $openedOn,
            $condition, $location, $location, $custodianId,
            $remarks ?: null, (int)$user['id'],
        ]);
        $fileId = (int)$pdo->lastInsertId();

        $pdo->prepare("INSERT INTO fm_file_registry_history
                       (file_id,from_registry,to_registry,change_type,note,created_at)
                       VALUES (?,NULL,?,'register',?,NOW())")
            ->execute([$fileId, $registry, 'Original file registered']);

        if ($registry === 'confidential') {
            $pdo->prepare("INSERT INTO fm_confidential_links
                (confidential_file_id,original_file_id,authorisation_ref,authorised_by,reason,created_at)
                VALUES (?,?,?,?,?,NOW())")
                ->execute([$fileId, (int)$in['original_file_id'], $authRef, (int)$user['id'], $remarks ?: null]);
        }

        if ($boxId > 0) {
            fm_assign_storage($fileId, $boxId, true, $pdo);
        }
        $pdo->commit();
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = $e->getMessage();
        if (str_contains($msg, 'uq_fm_files_no')) return ['ok' => false, 'error' => 'File number ' . $fileNo . ' is already in use.'];
        if (str_contains($msg, 'uq_fm_files_employee_registry')) return ['ok' => false, 'error' => 'This officer already has an original file in ' . fm_registry_name($registry) . '.'];
        return ['ok' => false, 'error' => 'Could not register the file: ' . $msg];
    }

    if ($registry === 'confidential') {
        fm_file_event((int)$in['original_file_id'], 'confidential_copy_linked',
                      'Confidential copy ' . $fileNo . ' linked under ' . $authRef, $fileNo);
    }
    fm_file_event($fileId, 'registered', $serviceNo . ' — ' . fm_registry_name($registry), $fileNo);
    fm_audit('File registered', 'file', $fileId, $fileNo, 'Registry: ' . fm_registry_name($registry));
    return ['ok' => true, 'id' => $fileId];
}

/* ─── Storage hierarchy ─────────────────────────────────────────────────── */

/** Resolve a box to its full REGISTRY → ROOM → CABINET → RACK → SHELF → BOX address. */
function fm_box_address(int $boxId): array {
    $st = db()->prepare("SELECT b.id AS box_id, b.code AS box_code, sh.id AS shelf_id, sh.code AS shelf_code,
                                rk.id AS rack_id, rk.code AS rack_code, cb.id AS cabinet_id, cb.code AS cabinet_code,
                                rm.id AS room_id, rm.code AS room_code, rm.name AS room_name,
                                rm.registry_code
                         FROM fm_storage_boxes b
                         JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
                         JOIN fm_storage_racks rk ON rk.id=sh.rack_id
                         JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                         JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                         WHERE b.id=?");
    $st->execute([$boxId]);
    return $st->fetch() ?: [];
}

function fm_address_label(array $a): string {
    if (!$a) return '—';
    return implode(' / ', array_filter([
        fm_registry_name((string)($a['registry_code'] ?? '')),
        'Room ' . ($a['room_code'] ?? '?'), 'Cabinet ' . ($a['cabinet_code'] ?? '?'),
        'Rack ' . ($a['rack_code'] ?? '?'), 'Shelf ' . ($a['shelf_code'] ?? '?'),
        'Box ' . ($a['box_code'] ?? '?'),
    ]));
}

/** Assign or relocate a file. Home location is written only on first assignment. */
function fm_assign_storage(int $fileId, int $boxId, bool $asHome = false, ?PDO $pdo = null): bool {
    $pdo = $pdo ?: db();
    $addr = fm_box_address($boxId);
    if (!$addr) return false;
    $label = fm_address_label($addr);
    $cols = "file_id, current_room_id, current_cabinet_id, current_rack_id, current_shelf_id, current_box_id";
    $vals = "?,?,?,?,?,?";
    $params = [$fileId, $addr['room_id'], $addr['cabinet_id'], $addr['rack_id'], $addr['shelf_id'], $boxId];
    if ($asHome) {
        $cols .= ", home_room_id, home_cabinet_id, home_rack_id, home_shelf_id, home_box_id";
        $vals .= ",?,?,?,?,?";
        array_push($params, $addr['room_id'], $addr['cabinet_id'], $addr['rack_id'], $addr['shelf_id'], $boxId);
    }
    $pdo->prepare("INSERT INTO fm_file_inventory ($cols) VALUES ($vals)
                   ON DUPLICATE KEY UPDATE
                     current_room_id=VALUES(current_room_id), current_cabinet_id=VALUES(current_cabinet_id),
                     current_rack_id=VALUES(current_rack_id), current_shelf_id=VALUES(current_shelf_id),
                     current_box_id=VALUES(current_box_id)"
                   . ($asHome ? ', home_room_id=VALUES(home_room_id), home_cabinet_id=VALUES(home_cabinet_id),
                       home_rack_id=VALUES(home_rack_id), home_shelf_id=VALUES(home_shelf_id), home_box_id=VALUES(home_box_id)' : ''))
        ->execute($params);
    $pdo->prepare("UPDATE fm_files SET current_location=? WHERE id=?")->execute([$label, $fileId]);
    if ($asHome) $pdo->prepare("UPDATE fm_files SET home_location=? WHERE id=?")->execute([$label, $fileId]);
    fm_file_event($fileId, $asHome ? 'storage_assigned' : 'file_relocated', $label);
    return true;
}

/** Restores the recorded home address after a movement is returned. */
function fm_restore_home_location(int $fileId, ?PDO $pdo = null): void {
    $pdo = $pdo ?: db();
    $st = $pdo->prepare("SELECT * FROM fm_file_inventory WHERE file_id=?");
    $st->execute([$fileId]);
    $inv = $st->fetch();
    if (!$inv) return;
    if (!empty($inv['home_box_id'])) {
        fm_assign_storage($fileId, (int)$inv['home_box_id'], false, $pdo);
    } else {
        $pdo->prepare("UPDATE fm_files SET current_location=home_location WHERE id=?")->execute([$fileId]);
    }
    $pdo->prepare("UPDATE fm_file_inventory SET current_room_id=home_room_id, current_cabinet_id=home_cabinet_id,
                   current_rack_id=home_rack_id, current_shelf_id=home_shelf_id, current_box_id=home_box_id
                   WHERE file_id=?")->execute([$fileId]);
}

function fm_file_timeline(int $fileId): array {
    $out = [];
    foreach (db()->query("SELECT * FROM fm_file_events WHERE file_id={$fileId} ORDER BY created_at DESC, id DESC LIMIT 40") as $r) {
        $out[] = ['at' => $r['created_at'], 'type' => $r['event_type'], 'details' => $r['details'], 'ref' => $r['reference']];
    }
    foreach (db()->query("SELECT ref,status,dispatch_date,expected_return_date,actual_return_date,destination_label
                          FROM fm_movements WHERE file_id={$fileId} ORDER BY id DESC") as $r) {
        $out[] = [
            'at' => $r['dispatch_date'], 'type' => 'movement_' . $r['status'],
            'details' => $r['destination_label'] . ' · expected ' . $r['expected_return_date'],
            'ref' => $r['ref'],
        ];
    }
    usort($out, fn($a, $b) => strcmp((string)$b['at'], (string)$a['at']));
    return $out;
}

/** Records a missing/damaged condition change with a full audit trail. */
function fm_set_file_condition(int $fileId, string $condition, string $note, array $user): bool {
    if (!in_array($condition, ['good','fair','damaged','poor','missing'], true)) return false;
    $stored = $condition === 'missing' ? 'poor' : $condition;
    $status = $condition === 'missing' ? 'missing' : null;
    $sql = "UPDATE fm_files SET file_condition=?" . ($status ? ', status=?' : '') . ", updated_by=?, updated_at=NOW() WHERE id=?";
    $params = [$stored];
    if ($status) $params[] = $status;
    array_push($params, (int)$user['id'], $fileId);
    db()->prepare($sql)->execute($params);
    fm_file_event($fileId, $condition === 'missing' ? 'marked_missing' : 'condition_changed', $note);
    fm_audit('File condition changed', 'file', $fileId, (string)fm_get_file($fileId)['file_no'], $note);
    return true;
}
