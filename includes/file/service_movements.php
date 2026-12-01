<?php
declare(strict_types=1);
require_once __DIR__ . '/service_files.php';

/* ─── Movement listing / lookup ─────────────────────────────────────────── */

function fm_get_movement(int $id): ?array {
    $st = db()->prepare("SELECT m.*, f.file_no, f.employee_id, f.home_registry_code, f.registry_code AS file_registry,
                                e.service_no, e.full_name, e.rank,
                                i.name AS institution_name, i.category AS institution_category,
                                u.full_name AS receiver_user
                         FROM fm_movements m
                         JOIN fm_files f ON f.id=m.file_id
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
                         LEFT JOIN users u ON u.id=m.receiving_officer_id
                         WHERE m.id=?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function fm_movement_status_label(string $s): string {
    return [
        'pending'=>'Awaiting approval','approved'=>'Approved — not dispatched',
        'dispatched'=>'Dispatched','acknowledged'=>'Acknowledged by recipient',
        'returned'=>'Returned to registry','cancelled'=>'Cancelled','rejected'=>'Rejected',
    ][$s] ?? ucfirst($s);
}

function fm_movement_badge(string $s): string {
    $cls = [
        'pending'=>'badge-amber','approved'=>'badge-blue','dispatched'=>'badge-red',
        'acknowledged'=>'badge-purple','returned'=>'badge-green','cancelled'=>'badge-slate',
        'rejected'=>'badge-slate',
    ][$s] ?? 'badge-slate';
    return '<span class="badge ' . $cls . '">' . e(fm_movement_status_label($s)) . '</span>';
}

function fm_movements_query(array $filters = [], ?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $where = ["f.registry_code IN ($in)"];
    $params = $allowed;

    if (!empty($filters['status'])) { $where[] = 'm.status=?'; $params[] = $filters['status']; }
    if (!empty($filters['type'])) { $where[] = 'm.movement_type=?'; $params[] = $filters['type']; }
    if (!empty($filters['institution_id'])) { $where[] = 'm.institution_id=?'; $params[] = (int)$filters['institution_id']; }
    if (!empty($filters['category']) && $filters['category'] !== 'all') {
        $where[] = 'i.category=?'; $params[] = $filters['category'];
    }
    if (!empty($filters['from'])) { $where[] = 'm.dispatch_date>=?'; $params[] = $filters['from']; }
    if (!empty($filters['to'])) { $where[] = 'm.dispatch_date<=?'; $params[] = $filters['to']; }
    if (!empty($filters['term'])) {
        $t = '%' . trim((string)$filters['term']) . '%';
        $where[] = '(m.ref LIKE ? OR f.file_no LIKE ? OR e.service_no LIKE ? OR e.full_name LIKE ? OR m.destination_label LIKE ?)';
        array_push($params, $t, $t, $t, $t, $t);
    }
    $sql = "SELECT m.*, f.file_no, e.service_no, e.full_name, e.rank, i.name AS institution_name,
                   i.category AS institution_category, u.full_name AS receiver_user
            FROM fm_movements m
            JOIN fm_files f ON f.id=m.file_id
            JOIN employees e ON e.id=f.employee_id
            LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
            LEFT JOIN users u ON u.id=m.receiving_officer_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY m.id DESC";
    if (!empty($filters['limit'])) $sql .= ' LIMIT ' . max(1, min(500, (int)$filters['limit']));
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** True while a file has a pending/approved/dispatched/acknowledged movement. */
function fm_file_has_active_movement(int $fileId, ?int $excludeId = null): bool {
    $sql = "SELECT COUNT(*) FROM fm_movements WHERE file_id=? AND status IN ('pending','approved','dispatched','acknowledged')";
    $params = [$fileId];
    if ($excludeId) { $sql .= ' AND id<>?'; $params[] = $excludeId; }
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn() > 0;
}

/* ─── Movement workflow ─────────────────────────────────────────────────── */

/**
 * Creates a movement request. Nothing is dispatched here — a separate
 * authorised approval step is mandatory.
 *
 * @return array{ok:bool,error?:string,id?:int}
 */
function fm_create_movement(array $in, array $user): array {
    $fileId = (int)($in['file_id'] ?? 0);
    $file = $fileId ? fm_get_file($fileId) : null;
    if (!$file) return ['ok' => false, 'error' => 'Select a registered file.'];
    if (!fm_can('fm.movement.create', $file['registry_code'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to move files in this registry.'];
    }
    $type = (string)($in['movement_type'] ?? 'internal');
    if (!in_array($type, ['internal','external'], true)) return ['ok' => false, 'error' => 'Invalid movement type.'];

    $institutionId = (int)($in['institution_id'] ?? 0);
    $institution = null;
    if ($type === 'external') {
        if ($institutionId <= 0) return ['ok' => false, 'error' => 'Select the external institution.'];
        $ist = db()->prepare("SELECT * FROM fm_external_institutions WHERE id=? AND active=1");
        $ist->execute([$institutionId]);
        $institution = $ist->fetch();
        if (!$institution) return ['ok' => false, 'error' => 'The selected institution is not active.'];
        $destinationType = 'institution';
        $destinationCode = $institution['code'];
        $destinationLabel = $institution['name'];
    } else {
        $destinationType = (string)($in['destination_type'] ?? 'department');
        if (!in_array($destinationType, ['directorate','department','office','officer'], true)) {
            return ['ok' => false, 'error' => 'Invalid internal destination.'];
        }
        $destinationCode = trim((string)($in['destination_code'] ?? ''));
        $destinationLabel = trim((string)($in['destination_label'] ?? $destinationCode));
        if ($destinationLabel === '') return ['ok' => false, 'error' => 'Destination is required.'];
    }

    $recipient = trim((string)($in['recipient_name'] ?? ''));
    $purpose = trim((string)($in['purpose'] ?? ''));
    $dispatchDate = (string)($in['dispatch_date'] ?? date('Y-m-d'));
    $expected = (string)($in['expected_return_date'] ?? '');
    if ($recipient === '' || $purpose === '') return ['ok' => false, 'error' => 'Recipient and purpose are required.'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dispatchDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected) || $expected < $dispatchDate) {
        return ['ok' => false, 'error' => 'A valid dispatch date and expected return date are required.'];
    }
    if (fm_file_has_active_movement($fileId)) {
        return ['ok' => false, 'error' => 'This file already has an active movement. Complete or cancel it first.'];
    }

    $ref = fm_generate_ref('FM/MOV');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("INSERT INTO fm_movements
            (ref,file_id,movement_type,origin_registry,destination_type,destination_code,destination_label,
             institution_id,recipient_name,recipient_designation,purpose,requesting_officer,requested_by,
             dispatch_date,expected_return_date,status,created_by,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'pending',?,NOW())");
        $st->execute([
            $ref, $fileId, $type, $file['registry_code'], $destinationType, $destinationCode,
            $destinationLabel, $institutionId ?: null, $recipient,
            trim((string)($in['recipient_designation'] ?? '')) ?: null, $purpose,
            trim((string)($in['requesting_officer'] ?? $user['full_name'])), (int)$user['id'],
            $dispatchDate, $expected, (int)$user['id'],
        ]);
        $movementId = (int)$pdo->lastInsertId();

        foreach (($in['additional_recipients'] ?? []) as $extra) {
            if (!is_array($extra) || trim((string)($extra['name'] ?? '')) === '') continue;
            $pdo->prepare("INSERT INTO fm_movement_recipients (movement_id,name,designation,phone,email,is_primary)
                           VALUES (?,?,?,?,?,0)")
                ->execute([$movementId, trim((string)$extra['name']), trim((string)($extra['designation'] ?? '')) ?: null,
                           trim((string)($extra['phone'] ?? '')) ?: null, trim((string)($extra['email'] ?? '')) ?: null]);
        }
        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,'requested',?,?,NOW())")
            ->execute([$movementId, 'Movement ' . $ref . ' requested for ' . $destinationLabel, (int)$user['id']]);
        $pdo->commit();
        fm_file_event($fileId, 'movement_requested', $destinationLabel, $ref);
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (str_contains($e->getMessage(), 'uq_fm_movements_one_active')) {
            return ['ok' => false, 'error' => 'This file already has an active movement.'];
        }
        return ['ok' => false, 'error' => 'Could not create the movement: ' . $e->getMessage()];
    }
    fm_audit('Movement requested', 'movement', $movementId, $ref, $destinationLabel);
    return ['ok' => true, 'id' => $movementId, 'ref' => $ref];
}

/** Approve or reject a pending movement. */
function fm_decide_movement(int $movementId, string $decision, array $user, string $notes = ''): array {
    if (!in_array($decision, ['approved','rejected'], true)) return ['ok' => false, 'error' => 'Invalid decision.'];
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!fm_can('fm.movement.approve', (string)$m['file_registry'], $user)) return ['ok' => false, 'error' => 'You are not authorised to approve movements in this registry.'];
    if ($m['status'] !== 'pending') return ['ok' => false, 'error' => 'Only pending movements can be decided.'];

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE fm_movements SET status=?, authorising_officer=?, authorised_by=?, completed_at=?
                       WHERE id=? AND status='pending'")
            ->execute([$decision, $user['full_name'], (int)$user['id'], $decision === 'rejected' ? date('Y-m-d H:i:s') : null, $movementId]);
        $pdo->prepare("INSERT INTO fm_movement_approvals (movement_id,decision,actor_id,actor_name,notes,created_at)
                       VALUES (?,?,?,?,?,NOW())")
            ->execute([$movementId, $decision, (int)$user['id'], $user['full_name'], $notes ?: null]);
        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,?,?,?,NOW())")
            ->execute([$movementId, 'approved', ($decision === 'approved' ? 'Approved' : 'Rejected') . ' — ' . $notes, (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the decision.'];
    }
    fm_file_event((int)$m['file_id'], $decision === 'approved' ? 'movement_approved' : 'movement_rejected',
                  $m['destination_label'] . ' — ' . ($notes ?: ucfirst($decision)), $m['ref']);
    fm_audit('Movement ' . $decision, 'movement', $movementId, $m['ref'], $notes);
    return ['ok' => true];
}

/** Dispatch an approved movement. This is the only point the file leaves the registry. */
function fm_dispatch_movement(int $movementId, array $user, string $dispatchRef, string $dispatchingOfficer = ''): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!fm_can('fm.movement.dispatch', (string)$m['file_registry'], $user)) return ['ok' => false, 'error' => 'You are not authorised to dispatch files in this registry.'];
    if ($m['status'] !== 'approved') {
        return ['ok' => false, 'error' => 'The movement must be approved before dispatch.'];
    }
    if ($dispatchRef === '') return ['ok' => false, 'error' => 'A dispatch reference is required.'];
    if (fm_file_has_active_movement((int)$m['file_id'], $movementId)) {
        return ['ok' => false, 'error' => 'This file has another active movement.'];
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE fm_movements SET status='dispatched', dispatch_ref=?, dispatching_officer=?,
                       dispatched_by=?, dispatched_at=NOW() WHERE id=? AND status='approved'")
            ->execute([$dispatchRef, $dispatchingOfficer ?: $user['full_name'], (int)$user['id'], $movementId]);
        $pdo->prepare("UPDATE fm_files SET status='outside_registry', current_location=?, updated_by=?, updated_at=NOW()
                       WHERE id=?")
            ->execute([$m['destination_label'] . ' (ref ' . $dispatchRef . ')', (int)$user['id'], (int)$m['file_id']]);
        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,'dispatched',?,?,NOW())")
            ->execute([$movementId, 'Dispatched under ' . $dispatchRef, (int)$user['id']]);
        $pdo->commit();
        fm_file_event((int)$m['file_id'], 'dispatched', 'Sent to ' . $m['destination_label'], $dispatchRef);
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not dispatch: ' . $e->getMessage()];
    }
    fm_audit('File dispatched', 'movement', $movementId, $m['ref'], $m['destination_label']);
    return ['ok' => true];
}

/** Recipient acknowledgement (dispatch is complete but the file is still away). */
function fm_acknowledge_movement(int $movementId, array $user, string $ackRef, string $note = ''): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!fm_can('fm.movement.return', (string)$m['file_registry'], $user)) return ['ok' => false, 'error' => 'You are not authorised to acknowledge movements in this registry.'];
    if ($m['status'] !== 'dispatched') return ['ok' => false, 'error' => 'Only a dispatched movement can be acknowledged.'];
    if ($ackRef === '') return ['ok' => false, 'error' => 'Acknowledgement reference is required.'];
    db()->prepare("UPDATE fm_movements SET status='acknowledged', acknowledged_at=NOW(), acknowledgement_ref=?
                   WHERE id=? AND status='dispatched'")->execute([$ackRef, $movementId]);
    fm_movement_event($movementId, 'acknowledged', 'Recipient acknowledged under ' . $ackRef . ' ' . $note);
    fm_file_event((int)$m['file_id'], 'acknowledged', $m['destination_label'] . ' acknowledged receipt', $ackRef);
    fm_audit('Movement acknowledged', 'movement', $movementId, $m['ref'], $ackRef);
    return ['ok' => true];
}

/**
 * Mandatory return-to-home-registry control. Only an authorised receiving
 * registry officer may close a movement, and closing restores the original
 * home registry and storage address.
 */
function fm_return_movement(int $movementId, array $user, array $in): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!fm_can('fm.movement.return', (string)$m['file_registry'], $user)) return ['ok' => false, 'error' => 'You are not authorised to receive files for this registry.'];
    if (!in_array($m['status'], ['dispatched','acknowledged'], true)) {
        return ['ok' => false, 'error' => 'This movement is not ready for return.'];
    }
    $condition = (string)($in['return_condition'] ?? 'good');
    if (!in_array($condition, ['good','fair','damaged','poor'], true)) {
        return ['ok' => false, 'error' => 'Select the file condition on return.'];
    }
    $returnDate = (string)($in['actual_return_date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate)) return ['ok' => false, 'error' => 'Invalid return date.'];

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE fm_movements SET status='returned', actual_return_date=?, receiving_officer_id=?,
                       receiving_officer_name=?, return_condition=?, return_remarks=?, completed_at=NOW()
                       WHERE id=?")
            ->execute([$returnDate, (int)$user['id'], $user['full_name'], $condition,
                       trim((string)($in['return_remarks'] ?? '')) ?: null, $movementId]);

        // The home registry code never changes for a temporary movement.
        $pdo->prepare("UPDATE fm_files SET status='in_registry', file_condition=?, current_location=home_location,
                       current_custodian_id=NULL, updated_by=?, updated_at=NOW() WHERE id=?")
            ->execute([$condition, (int)$user['id'], (int)$m['file_id']]);
        fm_restore_home_location((int)$m['file_id'], $pdo);

        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,'returned',?,?,NOW())")
            ->execute([$movementId, 'Returned to ' . fm_registry_name((string)$m['home_registry_code']) . ' — condition ' . $condition, (int)$user['id']]);
        $pdo->commit();
        fm_file_event((int)$m['file_id'], 'returned_home',
                      'Returned to ' . fm_registry_name((string)$m['home_registry_code']), $m['ref']);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the return: ' . $e->getMessage()];
    }
    fm_audit('File returned home', 'movement', $movementId, $m['ref'], 'Registry: ' . $m['home_registry_code']);
    return ['ok' => true];
}

/** Cancel a pending/approved movement before dispatch. History is retained. */
function fm_cancel_movement(int $movementId, array $user, string $reason): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!in_array($m['status'], ['pending','approved'], true)) return ['ok' => false, 'error' => 'This movement can no longer be cancelled.'];
    if (!fm_can('fm.movement.approve', (string)$m['file_registry'], $user)) return ['ok' => false, 'error' => 'Not authorised to cancel movements in this registry.'];
    db()->prepare("UPDATE fm_movements SET status='cancelled', cancelled_reason=?, completed_at=NOW() WHERE id=?")
        ->execute([$reason, $movementId]);
    fm_movement_event($movementId, 'cancelled', $reason);
    fm_file_event((int)$m['file_id'], 'movement_cancelled', $reason, $m['ref']);
    fm_audit('Movement cancelled', 'movement', $movementId, $m['ref'], $reason);
    return ['ok' => true];
}

/* ─── Permanent registry transfer (pension / authorised reclassification) ── */

function fm_request_transfer(int $fileId, string $toRegistry, string $authRef, array $user): array {
    $file = fm_get_file($fileId);
    if (!$file) return ['ok' => false, 'error' => 'File not found.'];
    $toRegistry = fm_normalize_registry($toRegistry);
    if (!in_array($toRegistry, FM_REGISTRY_CODES, true)) return ['ok' => false, 'error' => 'Invalid destination registry.'];
    if (!$authRef) return ['ok' => false, 'error' => 'Transfer authorisation reference is required.'];
    $fromRegistry = fm_normalize_registry((string)$file['registry_code']);
    if (!fm_can('fm.file.view', $fromRegistry, $user)
        || !fm_can('fm.transfer.manage', $toRegistry, $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to transfer files into this registry.'];
    }
    if ($fromRegistry === $toRegistry) return ['ok' => false, 'error' => 'The file is already in that registry.'];
    if (fm_file_has_active_movement($fileId)) {
        return ['ok' => false, 'error' => 'Close the active movement before transferring the file.'];
    }
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO fm_file_registry_history
                       (file_id,from_registry,to_registry,change_type,authorisation_ref,authorised_by,note,created_at)
                       VALUES (?,?,?,'transfer_pending',?,?,?,NOW())")
            ->execute([$fileId, $file['registry_code'], $toRegistry, $authRef, (int)$user['id'],
                       'Authorised transfer requested to ' . fm_registry_name($toRegistry)]);
        $pdo->commit();
        fm_file_event($fileId, 'transfer_requested', 'Transfer to ' . fm_registry_name($toRegistry), $authRef);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not request the transfer.'];
    }
    fm_audit('Registry transfer requested', 'file', $fileId, $file['file_no'], $authRef);
    return ['ok' => true];
}

/** Approves and executes a pending transfer; original file reference is preserved. */
function fm_complete_transfer(int $historyId, array $user): array {
    $st = db()->prepare("SELECT h.*, f.file_no FROM fm_file_registry_history h
                         JOIN fm_files f ON f.id=h.file_id WHERE h.id=? AND h.change_type='transfer_pending'");
    $st->execute([$historyId]);
    $h = $st->fetch();
    if (!$h) return ['ok' => false, 'error' => 'Pending transfer not found.'];
    $h['from_registry'] = fm_normalize_registry((string)$h['from_registry']);
    $h['to_registry'] = fm_normalize_registry((string)$h['to_registry']);
    $file = fm_get_file((int)$h['file_id']);
    if (!$file || !in_array($h['from_registry'], FM_REGISTRY_CODES, true)
        || !in_array($h['to_registry'], FM_REGISTRY_CODES, true)
        || $h['from_registry'] === $h['to_registry']
        || fm_normalize_registry((string)$file['registry_code']) !== $h['from_registry']
        || !fm_can('fm.transfer.manage', (string)$h['to_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to approve this transfer or its source registry has changed.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $fileUpdate = $pdo->prepare("UPDATE fm_files SET registry_code=?, home_registry_code=?, status='in_registry',
                       current_location=home_location, updated_by=?, updated_at=NOW()
                       WHERE id=? AND registry_code=?");
        $fileUpdate->execute([$h['to_registry'], $h['to_registry'], (int)$user['id'],
                              (int)$h['file_id'], $h['from_registry']]);
        if ($fileUpdate->rowCount() !== 1) {
            throw new RuntimeException('The source registry changed before the transfer was completed.');
        }
        $historyUpdate = $pdo->prepare("UPDATE fm_file_registry_history SET change_type='transfer', authorised_by=?, note=CONCAT(COALESCE(note,''),' — approved and executed')
                                       WHERE id=? AND change_type='transfer_pending'");
        $historyUpdate->execute([(int)$user['id'], $historyId]);
        if ($historyUpdate->rowCount() !== 1) {
            throw new RuntimeException('The transfer request was already completed.');
        }
        $pdo->prepare("INSERT INTO fm_file_registry_history
                       (file_id,from_registry,to_registry,change_type,authorisation_ref,note,created_at)
                       VALUES (?,?,?,'transfer_completed',?,?,NOW())")
            ->execute([(int)$h['file_id'], $h['from_registry'], $h['to_registry'], $h['authorisation_ref'],
                       'File now held by ' . fm_registry_name((string)$h['to_registry'])]);
        $pdo->commit();
        fm_file_event((int)$h['file_id'], 'transfer_completed',
                      'Transferred from ' . fm_registry_name((string)$h['from_registry']) . ' to ' . fm_registry_name((string)$h['to_registry']),
                      (string)$h['authorisation_ref']);
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not complete the transfer.'];
    }
    fm_audit('Registry transfer completed', 'file', (int)$h['file_id'], (string)$h['file_no'], (string)$h['authorisation_ref']);
    return ['ok' => true];
}

function fm_pending_transfers(?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = array_values(array_filter(fm_user_registries($user), function(string $registry) use ($user): bool {
        return fm_can('fm.transfer.manage', $registry, $user);
    }));
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $st = db()->prepare("SELECT h.*, f.file_no, e.service_no, e.full_name, e.rank, u.full_name AS requested_by
                         FROM fm_file_registry_history h
                         JOIN fm_files f ON f.id=h.file_id
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN users u ON u.id=h.authorised_by
                         WHERE h.change_type='transfer_pending' AND h.to_registry IN ($in)
                         ORDER BY h.id DESC");
    $st->execute($allowed);
    return $st->fetchAll();
}
