<?php
declare(strict_types=1);

/**
 * Office forwarding workflow (v27).
 *
 * The registry records why a personnel file is moving, registers the receiving
 * office, and forwards the file without waiting for a personnel file request.
 * Each office records actioned / unactioned / optional plus notes, and may pass
 * the file to another office. The chain stays visible until the file returns
 * to the registry, so the registry always knows the exact current location.
 */

function fm_office_status_label(string $status): string {
    return match ($status) {
        'actioned'   => 'Actioned',
        'unactioned' => 'Unactioned',
        'optional'   => 'Optional — no action',
        default      => ucfirst($status),
    };
}

/** Page guard for the shared office-flow workspace. */
function fm_require_office_access(): array {
    $user = fm_require_access();
    if (!fm_can('fm.office.action') && !fm_can('fm.office.forward') && !fm_can('fm.office.manage')) {
        http_response_code(403);
        exit('Access denied: you are not assigned to the office file workflow.');
    }
    return $user;
}

/** @return array<int,array<string,mixed>> */
function fm_office_flow_reasons(PDO $pdo, bool $activeOnly = true): array {
    $sql = 'SELECT * FROM fm_movement_reasons' . ($activeOnly ? ' WHERE active=1' : '') .
           ' ORDER BY sort_order, label';
    $st = $pdo->query($sql);
    $rows = $st->fetchAll();
    $st->closeCursor();
    return $rows;
}

/** @return array<int,array<string,mixed>> */
function fm_office_flow_offices(PDO $pdo, bool $activeOnly = true): array {
    $sql = "SELECT o.*, d.name AS linked_directorate
            FROM fm_destination_offices o
            LEFT JOIN directorates d ON d.id=o.directorate_id"
            . ($activeOnly ? ' WHERE o.active=1' : '') .
            ' ORDER BY o.directorate_name, o.name';
    $st = $pdo->query($sql);
    $rows = $st->fetchAll();
    $st->closeCursor();
    return $rows;
}

function fm_office_flow_office(int $officeId): ?array {
    if ($officeId <= 0) return null;
    $st = db()->prepare('SELECT * FROM fm_destination_offices WHERE id=?');
    $st->execute([$officeId]);
    $row = $st->fetch();
    $st->closeCursor();
    return $row ?: null;
}

function fm_office_flow_reason(int $reasonId): ?array {
    if ($reasonId <= 0) return null;
    $st = db()->prepare('SELECT * FROM fm_movement_reasons WHERE id=?');
    $st->execute([$reasonId]);
    $row = $st->fetch();
    $st->closeCursor();
    return $row ?: null;
}

function fm_office_flow_is_member(int $officeId, int $userId, string $capability = 'can_action'): bool {
    $column = $capability === 'can_forward' ? 'can_forward' : 'can_action';
    $st = db()->prepare("SELECT 1 FROM fm_office_users WHERE office_id=? AND user_id=? AND {$column}=1");
    $st->execute([$officeId, $userId]);
    $ok = (bool)$st->fetchColumn();
    $st->closeCursor();
    return $ok;
}

function fm_office_flow_event(int $movementId, string $type, string $details, int $userId): void {
    db()->prepare('INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                   VALUES (?,?,?,?,NOW())')
        ->execute([$movementId, $type, $details ?: null, $userId ?: null]);
}

function fm_office_flow_current(int $movementId): ?array {
    $st = db()->prepare('SELECT * FROM fm_movement_office_actions
                         WHERE movement_id=? AND is_current=1 ORDER BY id DESC LIMIT 1');
    $st->execute([$movementId]);
    $row = $st->fetch();
    $st->closeCursor();
    return $row ?: null;
}

/** Active forwardings, scoped to the offices the viewer belongs to unless they manage the workflow. */
function fm_office_flow_active(array $user, bool $manageAll = false): array {
    $params = [];
    $scope = '';
    if (!$manageAll) {
        $scope = ' AND EXISTS (SELECT 1 FROM fm_office_users ou
                   WHERE ou.office_id=a.to_office_id AND ou.user_id=? AND ou.can_action=1)';
        $params[] = (int)$user['id'];
    }
    $sql = "SELECT a.*, m.ref, m.status AS movement_status, m.expected_return_date,
                   m.dispatched_at, m.destination_label, m.office_action_status,
                   f.file_no, f.status AS file_status, e.full_name, e.service_no, e.rank,
                   o.name AS office_name, o.code AS office_code,
                   fo.name AS from_office_name, r.label AS reason_name
            FROM fm_movement_office_actions a
            JOIN fm_movements m ON m.id=a.movement_id
            JOIN fm_files f ON f.id=a.file_id
            JOIN employees e ON e.id=f.employee_id
            JOIN fm_destination_offices o ON o.id=a.to_office_id
            LEFT JOIN fm_destination_offices fo ON fo.id=a.from_office_id
            LEFT JOIN fm_movement_reasons r ON r.id=a.reason_id
            WHERE a.is_current=1 AND m.status IN ('dispatched','acknowledged')" . $scope . "
            ORDER BY m.expected_return_date ASC, a.id DESC";
    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    $st->closeCursor();
    return $rows;
}

/** @return array{ok:bool,error?:string,id?:int} */
function fm_office_flow_save_reason(array $in, array $user): array {
    if (!fm_can('fm.office.manage', null, $user)) return ['ok' => false, 'error' => 'Only the registry in-charge or super administrator can register movement reasons.'];
    $code = strtolower(trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($in['code'] ?? '')) ?: ''));
    $label = trim((string)($in['label'] ?? ''));
    if ($code === '' || $label === '') return ['ok' => false, 'error' => 'A reason code and label are required.'];
    $pdo = db();
    $id = (int)($in['id'] ?? 0);
    $dup = $pdo->prepare('SELECT id FROM fm_movement_reasons WHERE code=?' . ($id ? ' AND id<>?' : ''));
    $dup->execute($id ? [$code, $id] : [$code]);
    $other = (int)$dup->fetchColumn();
    $dup->closeCursor();
    if ($other) return ['ok' => false, 'error' => 'That reason code is already registered.'];

    $values = [
        $code, $label, trim((string)($in['description'] ?? '')) ?: null,
        !empty($in['requires_action']) ? 1 : 0,
        !empty($in['active']) ? 1 : 0,
        (int)($in['sort_order'] ?? 0),
    ];
    if ($id) {
        $pdo->prepare('UPDATE fm_movement_reasons SET code=?,label=?,description=?,requires_action=?,active=?,sort_order=?
                       WHERE id=?')->execute([...$values, $id]);
    } else {
        $pdo->prepare('INSERT INTO fm_movement_reasons
            (code,label,description,requires_action,active,sort_order,created_by)
            VALUES (?,?,?,?,?,?,?)')->execute([...$values, (int)$user['id']]);
        $id = (int)$pdo->lastInsertId();
    }
    fm_audit($id ? 'Movement reason updated' : 'Movement reason registered', 'movement_reason', $id, $label);
    return ['ok' => true, 'id' => $id];
}

/** @return array{ok:bool,error?:string} */
function fm_office_flow_toggle_reason(int $id, array $user): array {
    if (!fm_can('fm.office.manage', null, $user)) return ['ok' => false, 'error' => 'Not authorised.'];
    $reason = fm_office_flow_reason($id);
    if (!$reason) return ['ok' => false, 'error' => 'Reason not found.'];
    db()->prepare('UPDATE fm_movement_reasons SET active=? WHERE id=?')
        ->execute([$reason['active'] ? 0 : 1, $id]);
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string,id?:int} */
function fm_office_flow_save_office(array $in, array $user): array {
    if (!fm_can('fm.office.manage', null, $user)) return ['ok' => false, 'error' => 'Only the registry in-charge or super administrator can register destination offices.'];
    $code = strtoupper(trim((string)($in['code'] ?? '')));
    $name = trim((string)($in['name'] ?? ''));
    if ($code === '' || $name === '') return ['ok' => false, 'error' => 'An office code and name are required.'];
    $pdo = db();
    $id = (int)($in['id'] ?? 0);
    $dup = $pdo->prepare('SELECT id FROM fm_destination_offices WHERE code=?' . ($id ? ' AND id<>?' : ''));
    $dup->execute($id ? [$code, $id] : [$code]);
    $other = (int)$dup->fetchColumn();
    $dup->closeCursor();
    if ($other) return ['ok' => false, 'error' => 'That office code is already registered.'];

    $directorateId = (int)($in['directorate_id'] ?? 0) ?: null;
    $directorateName = trim((string)($in['directorate_name'] ?? ''));
    if ($directorateId) {
        $dst = $pdo->prepare('SELECT name FROM directorates WHERE id=?');
        $dst->execute([$directorateId]);
        $directorateName = (string)($dst->fetchColumn() ?: $directorateName);
        $dst->closeCursor();
    }
    $values = [
        $code, $name, $directorateId, $directorateName ?: null,
        trim((string)($in['contact_person'] ?? '')) ?: null,
        trim((string)($in['phone'] ?? '')) ?: null,
        trim((string)($in['email'] ?? '')) ?: null,
        !empty($in['active']) ? 1 : 0,
    ];
    if ($id) {
        $pdo->prepare('UPDATE fm_destination_offices SET code=?,name=?,directorate_id=?,directorate_name=?,
                       contact_person=?,phone=?,email=?,active=?,updated_by=?,updated_at=NOW() WHERE id=?')
            ->execute([...$values, (int)$user['id'], $id]);
    } else {
        $pdo->prepare('INSERT INTO fm_destination_offices
            (code,name,directorate_id,directorate_name,contact_person,phone,email,active,created_by)
            VALUES (?,?,?,?,?,?,?,?,?)')->execute([...$values, (int)$user['id']]);
        $id = (int)$pdo->lastInsertId();
    }
    fm_audit($id ? 'Destination office updated' : 'Destination office registered', 'destination_office', $id, $name);
    return ['ok' => true, 'id' => $id];
}

/** @return array{ok:bool,error?:string} */
function fm_office_flow_set_users(int $officeId, array $userIds, array $user): array {
    if (!fm_can('fm.office.manage', null, $user)) return ['ok' => false, 'error' => 'Not authorised.'];
    if (!fm_office_flow_office($officeId)) return ['ok' => false, 'error' => 'Office not found.'];
    $pdo = db();
    $ids = [];
    foreach ($userIds as $uid) {
        $uid = (int)$uid;
        if ($uid > 0) $ids[$uid] = $uid;
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM fm_office_users WHERE office_id=?')->execute([$officeId]);
        $st = $pdo->prepare('INSERT INTO fm_office_users (office_id,user_id,can_action,can_forward,created_by)
                             VALUES (?,?,1,1,?)');
        foreach ($ids as $uid) $st->execute([$officeId, $uid, (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not save office users.'];
    }
    fm_audit('Office action users updated', 'destination_office', $officeId, count($ids) . ' user(s)');
    return ['ok' => true];
}

/**
 * Registry-forwarded movement. This deliberately does not require a personnel
 * file request: the registry records the reason and chooses the office itself.
 *
 * @return array{ok:bool,error?:string,id?:int,ref?:string}
 */
function fm_office_flow_start(array $in, array $user): array {
    $fileId = (int)($in['file_id'] ?? 0);
    $file = $fileId ? fm_get_file($fileId) : null;
    if (!$file) return ['ok' => false, 'error' => 'Select a registered personnel file.'];
    $registry = (string)$file['registry_code'];
    if (!fm_can('fm.office.forward', $registry, $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to forward files in this registry.'];
    }
    if ((string)$file['status'] !== 'in_registry') {
        return ['ok' => false, 'error' => 'Only files currently held by the registry can be forwarded.'];
    }
    if (fm_file_has_active_movement($fileId) || fm_file_has_active_request($fileId)) {
        return ['ok' => false, 'error' => 'This file already has an active movement or request.'];
    }

    $reason = fm_office_flow_reason((int)($in['reason_id'] ?? 0));
    if (!$reason || !$reason['active']) return ['ok' => false, 'error' => 'Select a valid movement reason.'];
    $office = fm_office_flow_office((int)($in['office_id'] ?? 0));
    if (!$office || !$office['active']) return ['ok' => false, 'error' => 'Select a valid destination office.'];

    $expected = trim((string)($in['expected_return_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected) || $expected < date('Y-m-d')) {
        return ['ok' => false, 'error' => 'Choose an expected return date of today or later.'];
    }
    $notes = trim((string)($in['notes'] ?? ''));
    $status = (string)($in['status'] ?? ($reason['requires_action'] ? 'unactioned' : 'optional'));
    if (!in_array($status, ['unactioned', 'actioned', 'optional'], true)) $status = 'unactioned';

    $ref = fm_generate_ref('FM/MOV');
    $now = date('Y-m-d H:i:s');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO fm_movements
            (ref,file_id,movement_type,origin_registry,destination_type,destination_code,destination_label,
             recipient_name,recipient_designation,purpose,requesting_officer,requested_by,
             authorising_officer,authorised_by,dispatch_ref,dispatching_officer,dispatched_by,
             dispatch_date,expected_return_date,dispatched_at,status,created_by,created_at,
             reason_id,reason_label,destination_office_id,source_office_id,current_office_id,
             office_action_status,office_action_notes)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([
            $ref, $fileId, 'internal', $registry, 'office', (string)$office['code'], (string)$office['name'],
            trim((string)($office['contact_person'] ?? '')) ?: (string)$office['name'], 'Action office',
            $reason['label'] . ($notes !== '' ? ' — ' . $notes : ''),
            (string)$user['full_name'], (int)$user['id'],
            (string)$user['full_name'], (int)$user['id'], $ref . '/FWD', (string)$user['full_name'], (int)$user['id'],
            date('Y-m-d'), $expected, $now, 'dispatched', (int)$user['id'], $now,
            (int)$reason['id'], $reason['label'], (int)$office['id'], null, (int)$office['id'],
            $status, $notes ?: null,
        ]);
        $movementId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,'approved',?,?,NOW())")
            ->execute([$movementId, 'Approved automatically by registry office forwarding: ' . $reason['label'], (int)$user['id']]);
        $pdo->prepare("INSERT INTO fm_movement_events (movement_id,event_type,details,actor_id,created_at)
                       VALUES (?,'dispatched',?,?,NOW())")
            ->execute([$movementId, 'Forwarded directly to ' . $office['name'] . ' under ' . $ref . '/FWD', (int)$user['id']]);
        $pdo->prepare("UPDATE fm_files SET status='outside_registry', current_location=?,
                       updated_by=?, updated_at=NOW() WHERE id=?")
            ->execute([$office['name'] . ' (ref ' . $ref . ')', (int)$user['id'], $fileId]);
        $pdo->prepare('UPDATE fm_movements SET reason_id=?,reason_label=?,destination_office_id=?,
                       source_office_id=NULL,current_office_id=?,office_action_status=?,office_action_notes=?
                       WHERE id=?')->execute([
            (int)$reason['id'], $reason['label'], (int)$office['id'], (int)$office['id'],
            $status, $notes ?: null, $movementId,
        ]);
        $pdo->prepare('UPDATE fm_movement_office_actions SET is_current=0 WHERE movement_id=?')->execute([$movementId]);
        $pdo->prepare('INSERT INTO fm_movement_office_actions
            (movement_id,file_id,from_office_id,to_office_id,reason_id,reason_label,status,notes,
             expected_return_date,forwarded_by,forwarded_at,is_current)
            VALUES (?,?,NULL,?,?,?,?,?,?,?,NOW(),1)')->execute([
            $movementId, $fileId, (int)$office['id'], (int)$reason['id'], $reason['label'],
            $status, $notes ?: null, $expected, (int)$user['id'],
        ]);
        $pdo->prepare('UPDATE fm_files SET current_location=? WHERE id=?')
            ->execute([$office['name'] . ' (ref ' . $ref . ')', $fileId]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the office forwarding: ' . $e->getMessage()];
    }

    fm_file_event($fileId, 'office_forwarded', $office['name'] . ' — ' . $reason['label'], $ref);
    fm_audit('File forwarded to office', 'movement', $movementId, $ref, $office['name'] . ' · ' . $reason['label']);
    fm_notify_office_action($fileId, (int)$office['id'], 'office_forwarded',
        $reason['label'] . ' — ' . ($notes ?: 'Action required'), $ref,
        (int)$user['id'], (string)$user['full_name'], $movementId);
    return ['ok' => true, 'id' => $movementId, 'ref' => $ref];
}

/** Record the current office's action status and notes. */
function fm_office_flow_record_action(int $movementId, string $status, string $notes, array $user): array {
    if (!in_array($status, ['unactioned', 'actioned', 'optional'], true)) {
        return ['ok' => false, 'error' => 'Choose a valid action status.'];
    }
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!in_array((string)$m['status'], ['dispatched', 'acknowledged'], true)) {
        return ['ok' => false, 'error' => 'This file is no longer with an action office.'];
    }
    $act = fm_office_flow_current($movementId);
    if (!$act) return ['ok' => false, 'error' => 'No office action is pending.'];
    $officeId = (int)$act['to_office_id'];
    if (!fm_can('fm.office.action', (string)$m['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to record office actions.'];
    }
    if (!fm_can('fm.office.manage', null, $user) && !fm_office_flow_is_member($officeId, (int)$user['id'])) {
        return ['ok' => false, 'error' => 'You are not assigned to the office currently holding this file.'];
    }

    db()->prepare('UPDATE fm_movement_office_actions SET status=?,notes=?,actioned_by=?,actioned_at=NOW()
                   WHERE id=?')->execute([$status, $notes ?: null, (int)$user['id'], (int)$act['id']]);
    db()->prepare('UPDATE fm_movements SET office_action_status=?,office_action_notes=? WHERE id=?')
        ->execute([$status, $notes ?: null, $movementId]);
    fm_office_flow_event($movementId, 'office_action', fm_office_status_label($status) . ' — ' . $notes, (int)$user['id']);
    fm_file_event((int)$m['file_id'], 'office_action_recorded', $act['reason_label'] . ' — ' . fm_office_status_label($status), $m['ref']);
    fm_audit('Office action recorded', 'movement', $movementId, $m['ref'], $status . ' — ' . $notes);
    fm_notify_file_action((int)$m['file_id'], 'office_action_recorded',
        fm_office_status_label($status) . ($notes !== '' ? ': ' . $notes : ''), $m['ref'],
        (int)$user['id'], (string)$user['full_name']);
    return ['ok' => true];
}

/** Pass the file from the current office to another registered office. */
function fm_office_flow_forward_on(int $movementId, array $in, array $user): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    if (!in_array((string)$m['status'], ['dispatched', 'acknowledged'], true)) {
        return ['ok' => false, 'error' => 'This file is no longer with an action office.'];
    }
    $act = fm_office_flow_current($movementId);
    if (!$act) return ['ok' => false, 'error' => 'No office action is pending.'];
    $fromOfficeId = (int)$act['to_office_id'];
    if (!fm_can('fm.office.forward', (string)$m['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to forward files between offices.'];
    }
    if (!fm_can('fm.office.manage', null, $user) && !fm_office_flow_is_member($fromOfficeId, (int)$user['id'], 'can_forward')) {
        return ['ok' => false, 'error' => 'Your office is not the current holder and cannot forward this file.'];
    }
    $toOffice = fm_office_flow_office((int)($in['office_id'] ?? 0));
    if (!$toOffice || !$toOffice['active']) return ['ok' => false, 'error' => 'Select a valid destination office.'];
    if ((int)$toOffice['id'] === $fromOfficeId) return ['ok' => false, 'error' => 'Choose a different destination office.'];

    $leaveStatus = (string)($in['status'] ?? 'actioned');
    if (!in_array($leaveStatus, ['unactioned', 'actioned', 'optional'], true)) $leaveStatus = 'actioned';
    $notes = trim((string)($in['notes'] ?? ''));
    $nextStatus = (string)($in['next_status'] ?? 'unactioned');
    if (!in_array($nextStatus, ['unactioned', 'optional'], true)) $nextStatus = 'unactioned';
    $expected = trim((string)($in['expected_return_date'] ?? (string)$m['expected_return_date']));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expected)) $expected = (string)$m['expected_return_date'];

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE fm_movement_office_actions SET status=?,notes=?,actioned_by=?,actioned_at=NOW(),is_current=0
                       WHERE id=?')->execute([$leaveStatus, $notes ?: null, (int)$user['id'], (int)$act['id']]);
        $pdo->prepare('INSERT INTO fm_movement_office_actions
            (movement_id,file_id,from_office_id,to_office_id,reason_id,reason_label,status,notes,
             expected_return_date,forwarded_by,forwarded_at,is_current)
            VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),1)')->execute([
            $movementId, (int)$m['file_id'], $fromOfficeId, (int)$toOffice['id'],
            $act['reason_id'] ?: null, $act['reason_label'], $nextStatus, null,
            $expected, (int)$user['id'],
        ]);
        $pdo->prepare('UPDATE fm_movements SET source_office_id=?,current_office_id=?,destination_office_id=?,
                       destination_code=?,destination_label=?,office_action_status=?,office_action_notes=?
                       WHERE id=?')->execute([
            $fromOfficeId, (int)$toOffice['id'], (int)$toOffice['id'], $toOffice['code'], $toOffice['name'],
            $nextStatus, null, $movementId,
        ]);
        $pdo->prepare('UPDATE fm_files SET current_location=? WHERE id=?')
            ->execute([$toOffice['name'] . ' (ref ' . $m['ref'] . ')', (int)$m['file_id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not forward the file: ' . $e->getMessage()];
    }

    $fromOffice = fm_office_flow_office($fromOfficeId);
    fm_office_flow_event($movementId, 'forwarded_on', 'Forwarded from ' . ($fromOffice['name'] ?? '') . ' to ' . $toOffice['name'] . ' — ' . $notes, (int)$user['id']);
    fm_file_event((int)$m['file_id'], 'office_forwarded_on', 'Forwarded to ' . $toOffice['name'], $m['ref']);
    fm_audit('File forwarded between offices', 'movement', $movementId, $m['ref'], $toOffice['name']);
    fm_notify_office_action((int)$m['file_id'], (int)$toOffice['id'], 'office_forwarded_on',
        'Forwarded from ' . (string)($fromOffice['name'] ?? '') . '. ' . $notes, $m['ref'],
        (int)$user['id'], (string)$user['full_name'], $movementId);
    return ['ok' => true];
}

/** Close the chain and return the file to its home registry. */
function fm_office_flow_return(int $movementId, array $in, array $user): array {
    $m = fm_get_movement($movementId);
    if (!$m) return ['ok' => false, 'error' => 'Movement not found.'];
    $result = fm_return_movement($movementId, $user, $in);
    if (!$result['ok']) return $result;

    $act = fm_office_flow_current($movementId);
    $status = $act ? (string)$act['status'] : 'actioned';
    if ($act) {
        db()->prepare('UPDATE fm_movement_office_actions SET returned_at=NOW(),is_current=0 WHERE id=?')
            ->execute([(int)$act['id']]);
    }
    db()->prepare('UPDATE fm_movements SET current_office_id=NULL,source_office_id=NULL,
                   office_action_status=?,office_action_notes=? WHERE id=?')
        ->execute([$status, $act['notes'] ?? null, $movementId]);
    fm_file_event((int)$m['file_id'], 'office_returned', 'Returned to registry', $m['ref']);
    fm_notify_file_action((int)$m['file_id'], 'office_returned', 'File returned to registry', $m['ref'],
        (int)$user['id'], (string)$user['full_name']);
    return ['ok' => true];
}

/** Registry bulk forwarding: the same direct forwarding workflow for each selected file. */
function fm_office_flow_bulk_start(array $in, array $user): array {
    $fileIds = array_values(array_unique(array_filter(array_map('intval', (array)($in['file_ids'] ?? [])))));
    if (!$fileIds) return ['ok' => false, 'error' => 'Select at least one file to forward.'];
    $forwarded = 0;
    $errors = [];
    foreach ($fileIds as $fileId) {
        $result = fm_office_flow_start([
            'file_id' => $fileId,
            'reason_id' => (int)($in['reason_id'] ?? 0),
            'office_id' => (int)($in['office_id'] ?? 0),
            'expected_return_date' => (string)($in['expected_return_date'] ?? ''),
            'status' => (string)($in['status'] ?? 'unactioned'),
            'notes' => (string)($in['notes'] ?? ''),
        ], $user);
        if (!empty($result['ok'])) ++$forwarded;
        else $errors[] = 'File #' . $fileId . ': ' . (string)($result['error'] ?? 'Could not forward');
    }
    if ($forwarded === 0) return ['ok' => false, 'error' => implode(' ', array_slice($errors, 0, 5))];
    return ['ok' => true, 'forwarded' => $forwarded, 'errors' => $errors];
}

/** Apply one action status and notes to several office movements. */
function fm_office_flow_bulk_action(array $in, array $user): array {
    $movementIds = array_values(array_unique(array_filter(array_map('intval', (array)($in['movement_ids'] ?? [])))));
    if (!$movementIds) return ['ok' => false, 'error' => 'Select at least one movement.'];
    $updated = 0;
    $errors = [];
    foreach ($movementIds as $movementId) {
        $result = fm_office_flow_record_action(
            $movementId,
            (string)($in['status'] ?? 'unactioned'),
            trim((string)($in['notes'] ?? '')),
            $user
        );
        if (!empty($result['ok'])) ++$updated;
        else $errors[] = 'Movement #' . $movementId . ': ' . (string)($result['error'] ?? 'Could not update');
    }
    if ($updated === 0) return ['ok' => false, 'error' => implode(' ', array_slice($errors, 0, 5))];
    return ['ok' => true, 'updated' => $updated, 'errors' => $errors];
}

/** Forward several current movements to the same next office. */
function fm_office_flow_bulk_forward(array $in, array $user): array {
    $movementIds = array_values(array_unique(array_filter(array_map('intval', (array)($in['movement_ids'] ?? [])))));
    if (!$movementIds) return ['ok' => false, 'error' => 'Select at least one movement.'];
    $forwarded = 0;
    $errors = [];
    foreach ($movementIds as $movementId) {
        $result = fm_office_flow_forward_on($movementId, [
            'office_id' => (int)($in['office_id'] ?? 0),
            'status' => (string)($in['status'] ?? 'actioned'),
            'notes' => (string)($in['notes'] ?? ''),
            'next_status' => (string)($in['next_status'] ?? 'unactioned'),
            'expected_return_date' => (string)($in['expected_return_date'] ?? ''),
        ], $user);
        if (!empty($result['ok'])) ++$forwarded;
        else $errors[] = 'Movement #' . $movementId . ': ' . (string)($result['error'] ?? 'Could not forward');
    }
    if ($forwarded === 0) return ['ok' => false, 'error' => implode(' ', array_slice($errors, 0, 5))];
    return ['ok' => true, 'forwarded' => $forwarded, 'errors' => $errors];
}
