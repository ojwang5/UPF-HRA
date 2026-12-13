<?php
declare(strict_types=1);
require_once __DIR__ . '/service_movements.php';

/**
 * Personnel-file requests.
 *
 * A DPC (division commander) or more senior HRAS user asks the File Management
 * in-charge for a personnel file belonging to an officer under their command.
 * The registry staff approve and release it, the requester acknowledges
 * receipt and later confirms that the file has been sent back, and the
 * registry staff receive it back into the registry.
 */

const FM_REQUEST_ACTIVE_STATUSES = ['pending', 'approved', 'dispatched', 'acknowledged'];
const FM_REQUEST_CONDITIONS = ['good', 'fair', 'damaged', 'poor'];

function fm_request_status_label(string $status): string {
    return [
        'pending'      => 'Awaiting File Management',
        'approved'     => 'Approved — not released',
        'dispatched'   => 'Released — awaiting receipt',
        'acknowledged' => 'Received by requester',
        'returned'     => 'Returned to registry',
        'rejected'     => 'Rejected',
        'cancelled'    => 'Cancelled',
    ][$status] ?? ucfirst($status);
}

function fm_request_badge(string $status): string {
    $cls = [
        'pending'      => 'badge-amber',
        'approved'     => 'badge-blue',
        'dispatched'   => 'badge-red',
        'acknowledged' => 'badge-purple',
        'returned'     => 'badge-green',
        'rejected'     => 'badge-slate',
        'cancelled'    => 'badge-slate',
    ][$status] ?? 'badge-slate';
    return '<span class="badge ' . $cls . '">' . e(fm_request_status_label($status)) . '</span>';
}

/** Human-readable posting/command scope for the requesting officer. */
function fm_user_scope_label(array $user): string {
    $pairs = [
        'region_name'      => 'Region',
        'division_name'    => 'Division',
        'station_name'     => 'Station',
        'post_name'        => 'Post',
        'directorate_name' => 'Directorate',
        'unit_name'        => 'Unit',
    ];
    $parts = [];
    foreach ($pairs as $key => $label) {
        $value = trim((string)($user[$key] ?? ''));
        if ($value !== '') $parts[] = $label . ': ' . $value;
    }
    return implode(' · ', array_unique($parts));
}

/* ─── Lookup and listing ────────────────────────────────────────────────── */

function fm_get_request(int $id): ?array {
    $st = db()->prepare("SELECT r.*, f.file_no, f.employee_id, f.registry_code AS file_registry,
                                f.home_registry_code, f.status AS file_status,
                                e.service_no, e.rank, e.full_name, e.division_id,
                                du.full_name AS decided_by_name,
                                iu.full_name AS dispatched_by_name,
                                ru.full_name AS received_by_name
                         FROM fm_file_requests r
                         JOIN fm_files f ON f.id=r.file_id
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN users du ON du.id=r.decided_by
                         LEFT JOIN users iu ON iu.id=r.dispatched_by
                         LEFT JOIN users ru ON ru.id=r.received_by
                         WHERE r.id=?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function fm_request_events(int $requestId): array {
    $st = db()->prepare("SELECT ev.*, u.full_name AS actor
                         FROM fm_file_request_events ev
                         LEFT JOIN users u ON u.id=ev.actor_id
                         WHERE ev.request_id=? ORDER BY ev.id ASC");
    $st->execute([$requestId]);
    return $st->fetchAll();
}

/**
 * Lists requests. `mine` limits the result to the current user's own requests,
 * which is what the HRAS requester page shows. Otherwise the list is filtered
 * to the files the user is authorised to process.
 */
function fm_requests_query(array $filters = [], ?array $user = null): array {
    $user = $user ?: current_user();
    if (!$user) return [];

    $where = [];
    $params = [];
    if (!empty($filters['mine'])) {
        $where[] = 'r.requested_by=?';
        $params[] = (int)$user['id'];
    }
    if (!empty($filters['status'])) {
        $where[] = 'r.status=?';
        $params[] = (string)$filters['status'];
    }
    if (!empty($filters['term'])) {
        $t = '%' . trim((string)$filters['term']) . '%';
        $where[] = '(r.ref LIKE ? OR r.requester_name LIKE ? OR f.file_no LIKE ? OR e.service_no LIKE ? OR e.full_name LIKE ?)';
        array_push($params, $t, $t, $t, $t, $t);
    }

    $sql = "SELECT r.*, f.file_no, f.registry_code AS file_registry, f.status AS file_status,
                   e.service_no, e.rank, e.full_name
            FROM fm_file_requests r
            JOIN fm_files f ON f.id=r.file_id
            JOIN employees e ON e.id=f.employee_id";
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY r.id DESC';
    if (!empty($filters['limit'])) $sql .= ' LIMIT ' . max(1, min(500, (int)$filters['limit']));

    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    if (empty($filters['mine'])) {
        $rows = array_values(array_filter($rows, static function (array $r) use ($user): bool {
            if ((int)$r['requested_by'] === (int)$user['id']) return true;
            return fm_can('fm.request.view', (string)$r['file_registry'], $user);
        }));
    }
    return $rows;
}

/** True while a file is out on an open request. */
function fm_file_has_active_request(int $fileId, ?int $excludeId = null): bool {
    $sql = "SELECT COUNT(*) FROM fm_file_requests
            WHERE file_id=? AND status IN ('pending','approved','dispatched','acknowledged')";
    $params = [$fileId];
    if ($excludeId) { $sql .= ' AND id<>?'; $params[] = $excludeId; }
    $st = db()->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn() > 0;
}

/**
 * Staff who can process a request for a registry. The requester is excluded
 * so they are not notified about their own action.
 *
 * @return int[]
 */
function fm_request_staff_recipients(string $registry, int $actorId): array {
    try {
        $rows = db()->query("SELECT DISTINCT u.* FROM users u
                             WHERE u.role='superadmin'
                                OR u.id IN (SELECT user_id FROM fm_user_roles)
                             ORDER BY u.id")->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            if ((int)$row['id'] === $actorId) continue;
            foreach (['fm.request.manage', 'fm.request.dispatch', 'fm.request.return'] as $perm) {
                if (fm_can($perm, $registry, $row)) { $out[] = (int)$row['id']; break; }
            }
        }
        return $out;
    } catch (\Throwable $e) {
        return [];
    }
}

/** Notification for either the requester or the registry staff. */
function fm_notify_request(array $request, string $event, int $actorId = 0): void {
    $labels = [
        'created'           => 'New personnel file request',
        'approved'          => 'Your file request was approved',
        'rejected'          => 'Your file request was rejected',
        'dispatched'        => 'Your personnel file has been released',
        'acknowledged'      => 'Requester acknowledged receipt',
        'return_confirmed'  => 'Requester confirmed the file was returned',
        'returned'          => 'Personnel file returned to the registry',
        'cancelled'         => 'Personnel file request cancelled',
    ];
    $label = $labels[$event] ?? ucfirst(str_replace('_', ' ', $event));
    $subject = (string)$request['file_no'] . ' — ' . (string)$request['full_name'];
    $message = $label . ' · ' . $subject . ' (Ref: ' . (string)$request['ref'] . ').';
    if (!empty($request['requester_name'])) {
        $message .= ' Requested by ' . (string)$request['requester_name'] . '.';
    }

    $staffEvents = ['created', 'acknowledged', 'return_confirmed', 'cancelled'];
    try {
        if (in_array($event, $staffEvents, true)) {
            foreach (fm_request_staff_recipients((string)$request['file_registry'], $actorId) as $uid) {
                notify($label . ' — ' . (string)$request['file_no'], $message, 'user', [
                    'target_user_id' => $uid,
                    'kind'           => 'file_request',
                    'link'           => '/file/requests.php?request=' . (int)$request['id'],
                    'created_by'     => $actorId ?: null,
                ]);
            }
        } else {
            notify($label . ' — ' . (string)$request['file_no'], $message, 'user', [
                'target_user_id' => (int)$request['requested_by'],
                'kind'           => 'file_request',
                'link'           => '/file-requests.php?request=' . (int)$request['id'],
                'created_by'     => $actorId ?: null,
            ]);
        }
    } catch (\Throwable $e) { /* notifications never block the workflow */ }
}

/* ─── Workflow ──────────────────────────────────────────────────────────── */

/**
 * Creates a request for one personnel file under the requester's command.
 *
 * @return array{ok:bool,error?:string,id?:int,ref?:string}
 */
function fm_create_file_request(array $in, array $user): array {
    if (role_rank((string)($user['role'] ?? '')) < (ROLE_RANKS['division_commander'] ?? 4)) {
        return ['ok' => false, 'error' => 'Only officers from DPC (Division Commander) upwards can request personnel files.'];
    }

    $fileId = (int)($in['file_id'] ?? 0);
    $file = $fileId ? fm_get_file($fileId) : null;
    if (!$file) return ['ok' => false, 'error' => 'Select a registered personnel file.'];

    // The file must belong to an officer within the requester's command.
    [$scopeSql, $scopeParams] = scope_where($user, 'e');
    $st = db()->prepare("SELECT COUNT(*) FROM employees e WHERE e.id=? AND ($scopeSql)");
    $st->execute(array_merge([(int)$file['employee_id']], $scopeParams));
    if ((int)$st->fetchColumn() === 0) {
        return ['ok' => false, 'error' => 'That officer is not under your command.'];
    }
    if (fm_normalize_registry((string)$file['registry_code']) === 'confidential') {
        return ['ok' => false, 'error' => 'Confidential files cannot be requested through this module.'];
    }

    $purpose = trim((string)($in['purpose'] ?? ''));
    if ($purpose === '') return ['ok' => false, 'error' => 'State the reason for requesting the file.'];
    if (mb_strlen($purpose) > 2000) return ['ok' => false, 'error' => 'Keep the reason under 2,000 characters.'];

    $neededBy = trim((string)($in['needed_by'] ?? ''));
    if ($neededBy !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $neededBy)) {
        return ['ok' => false, 'error' => 'Enter a valid date for when the file is needed.'];
    }
    if ($neededBy !== '' && $neededBy < date('Y-m-d')) {
        return ['ok' => false, 'error' => 'The needed-by date cannot be in the past.'];
    }
    if (fm_file_has_active_movement($fileId)) {
        return ['ok' => false, 'error' => 'This file already has an active movement. Request it once it is back in the registry.'];
    }
    if (fm_file_has_active_request($fileId)) {
        return ['ok' => false, 'error' => 'This file already has an open personnel-file request.'];
    }
    if ((string)$file['status'] !== 'in_registry') {
        return ['ok' => false, 'error' => 'This file is not currently held in the registry.'];
    }

    $ref = fm_generate_ref('FM/REQ');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO fm_file_requests
            (ref,file_id,requested_by,requester_name,requester_role,requester_scope,purpose,needed_by,status,created_at)
            VALUES (?,?,?,?,?,?,?,?,'pending',NOW())")
            ->execute([
                $ref, $fileId, (int)$user['id'],
                (string)($user['full_name'] ?? 'Unknown'),
                role_label((string)($user['role'] ?? '')),
                fm_user_scope_label($user) ?: null,
                $purpose, $neededBy ?: null,
            ]);
        $requestId = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_created',?,?,NOW())")
            ->execute([$requestId, 'Requested by ' . (string)$user['full_name'] . ': ' . $purpose, (int)$user['id']]);
        $pdo->commit();
    } catch (\PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (str_contains($e->getMessage(), 'uq_fm_file_requests_active')) {
            return ['ok' => false, 'error' => 'This file already has an open personnel-file request.'];
        }
        return ['ok' => false, 'error' => 'Could not create the request: ' . $e->getMessage()];
    }

    $request = fm_get_request($requestId);
    if ($request) {
        fm_file_event($fileId, 'request_created', 'Personnel file requested by ' . (string)$user['full_name'], $ref);
        fm_notify_request($request, 'created', (int)$user['id']);
    }
    fm_audit('Personnel file requested', 'file_request', $requestId, $ref, $purpose);
    return ['ok' => true, 'id' => $requestId, 'ref' => $ref];
}

/** Approve or reject a pending request. */
function fm_decide_file_request(int $requestId, string $decision, array $user, string $notes = ''): array {
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        return ['ok' => false, 'error' => 'Invalid decision.'];
    }
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    if (!fm_can('fm.request.manage', (string)$request['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to decide this request.'];
    }
    if ($request['status'] !== 'pending') {
        return ['ok' => false, 'error' => 'Only a pending request can be decided.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET status=?, decided_by=?, decided_at=NOW(),
                       decision_notes=?, updated_at=NOW() WHERE id=? AND status='pending'");
        $update->execute([$decision, (int)$user['id'], $notes ?: null, $requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been processed.'];
        }
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,?,?,?,NOW())")
            ->execute([$requestId, 'request_' . $decision, ucfirst($decision) . ($notes !== '' ? ' — ' . $notes : ''), (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the decision.'];
    }

    fm_file_event((int)$request['file_id'], $decision === 'approved' ? 'request_approved' : 'request_rejected',
                  $notes ?: ucfirst($decision), (string)$request['ref']);
    fm_notify_request($request, $decision, (int)$user['id']);
    fm_audit('Personnel file request ' . $decision, 'file_request', $requestId, (string)$request['ref'], $notes);
    return ['ok' => true];
}

/** Release an approved file to the requester. */
function fm_dispatch_file_request(int $requestId, array $user, string $dispatchRef): array {
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    if (!fm_can('fm.request.dispatch', (string)$request['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to release files for this request.'];
    }
    if ($request['status'] !== 'approved') {
        return ['ok' => false, 'error' => 'The request must be approved before the file is released.'];
    }
    if (trim($dispatchRef) === '') return ['ok' => false, 'error' => 'A release/dispatch reference is required.'];
    if ((string)$request['file_status'] !== 'in_registry') {
        return ['ok' => false, 'error' => 'This file is not currently held in the registry and cannot be released.'];
    }
    if (fm_file_has_active_movement((int)$request['file_id'])) {
        return ['ok' => false, 'error' => 'This file has an active movement and cannot be released.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET status='dispatched', dispatched_by=?, dispatched_at=NOW(),
                       dispatch_ref=?, updated_at=NOW() WHERE id=? AND status='approved'");
        $update->execute([(int)$user['id'], $dispatchRef, $requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been processed.'];
        }
        $fileUpdate = $pdo->prepare("UPDATE fm_files SET status='outside_registry', current_location=?, updated_by=?, updated_at=NOW()
                       WHERE id=? AND status='in_registry'");
        $fileUpdate->execute([
            'Held by ' . (string)$request['requester_name'] . ' (request ' . (string)$request['ref'] . ')',
            (int)$user['id'], (int)$request['file_id'],
        ]);
        if ($fileUpdate->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'The file is no longer held in the registry and cannot be released.'];
        }
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_dispatched',?,?,NOW())")
            ->execute([$requestId, 'Released under ' . $dispatchRef, (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not release the file: ' . $e->getMessage()];
    }

    fm_file_event((int)$request['file_id'], 'request_dispatched',
                  'Released to ' . (string)$request['requester_name'], $dispatchRef);
    fm_notify_request($request, 'dispatched', (int)$user['id']);
    fm_audit('Personnel file released', 'file_request', $requestId, (string)$request['ref'], $dispatchRef);
    return ['ok' => true];
}

/** Requester confirms they have physically received the file. */
function fm_acknowledge_file_request(int $requestId, array $user, string $note = ''): array {
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    if ((int)$request['requested_by'] !== (int)$user['id']) {
        return ['ok' => false, 'error' => 'Only the officer who made the request can acknowledge receipt.'];
    }
    if ($request['status'] !== 'dispatched') {
        return ['ok' => false, 'error' => 'Only a released file can be acknowledged.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET status='acknowledged', acknowledged_at=NOW(),
                       acknowledgement_note=?, updated_at=NOW() WHERE id=? AND status='dispatched'");
        $update->execute([$note ?: null, $requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been acknowledged.'];
        }
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_received',?,?,NOW())")
            ->execute([$requestId, $note ?: 'Receipt confirmed by requester', (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the acknowledgement.'];
    }

    fm_file_event((int)$request['file_id'], 'request_received', 'Receipt acknowledged by requester', (string)$request['ref']);
    fm_notify_request($request, 'acknowledged', (int)$user['id']);
    fm_audit('Personnel file receipt acknowledged', 'file_request', $requestId, (string)$request['ref'], $note);
    return ['ok' => true];
}

/** Requester confirms that the file has been sent back to the registry. */
function fm_confirm_file_request_return(int $requestId, array $user, string $note = ''): array {
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    if ((int)$request['requested_by'] !== (int)$user['id']) {
        return ['ok' => false, 'error' => 'Only the officer who made the request can confirm its return.'];
    }
    if ($request['status'] !== 'acknowledged') {
        return ['ok' => false, 'error' => 'Acknowledge receipt before confirming the return.'];
    }
    if (!empty($request['return_confirmed_at'])) {
        return ['ok' => false, 'error' => 'The return has already been confirmed.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET return_confirmed_at=NOW(), return_note=?, updated_at=NOW()
                   WHERE id=? AND status='acknowledged' AND return_confirmed_at IS NULL");
        $update->execute([$note ?: null, $requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'The return has already been confirmed.'];
        }
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_return_confirmed',?,?,NOW())")
            ->execute([$requestId, $note ?: 'Return confirmed by requester', (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not record the return confirmation.'];
    }

    fm_file_event((int)$request['file_id'], 'request_return_confirmed',
                  'Return confirmed by requester', (string)$request['ref']);
    fm_notify_request($request, 'return_confirmed', (int)$user['id']);
    fm_audit('Personnel file return confirmed', 'file_request', $requestId, (string)$request['ref'], $note);
    return ['ok' => true];
}

/** Registry staff receive the file back and close the request. */
function fm_receive_file_request(int $requestId, array $user, array $in): array {
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    if (!fm_can('fm.request.return', (string)$request['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to receive this file.'];
    }
    if ($request['status'] !== 'acknowledged') {
        return ['ok' => false, 'error' => 'Only a file acknowledged by the requester can be received.'];
    }
    if (empty($request['return_confirmed_at'])) {
        return ['ok' => false, 'error' => 'The requester must confirm the return before the file can be received.'];
    }
    $condition = (string)($in['return_condition'] ?? 'good');
    if (!in_array($condition, FM_REQUEST_CONDITIONS, true)) {
        return ['ok' => false, 'error' => 'Select the condition of the returned file.'];
    }
    $note = trim((string)($in['return_note'] ?? ''));

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET status='returned', received_by=?, received_at=NOW(),
                       return_condition=?, return_note=COALESCE(return_note, ?), updated_at=NOW()
                       WHERE id=? AND status='acknowledged'");
        $update->execute([(int)$user['id'], $condition, $note ?: null, $requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been closed.'];
        }
        $pdo->prepare("UPDATE fm_files SET status='in_registry', file_condition=?, current_location=home_location,
                       current_custodian_id=NULL, updated_by=?, updated_at=NOW() WHERE id=?")
            ->execute([$condition, (int)$user['id'], (int)$request['file_id']]);
        fm_restore_home_location((int)$request['file_id'], $pdo);
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_returned',?,?,NOW())")
            ->execute([$requestId, 'Received back — condition ' . $condition . ($note !== '' ? '. ' . $note : ''), (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not receive the file: ' . $e->getMessage()];
    }

    fm_file_event((int)$request['file_id'], 'request_returned',
                  'Personnel file returned to ' . fm_registry_name((string)$request['file_registry']), (string)$request['ref']);
    fm_notify_request($request, 'returned', (int)$user['id']);
    fm_audit('Personnel file received back', 'file_request', $requestId, (string)$request['ref'], 'Condition: ' . $condition);
    return ['ok' => true];
}

/** Cancel a request that has not yet been released. */
function fm_cancel_file_request(int $requestId, array $user, string $reason = ''): array {
    $request = fm_get_request($requestId);
    if (!$request) return ['ok' => false, 'error' => 'Request not found.'];
    $isOwner = (int)$request['requested_by'] === (int)$user['id'];
    if (!$isOwner && !fm_can('fm.request.manage', (string)$request['file_registry'], $user)) {
        return ['ok' => false, 'error' => 'You are not authorised to cancel this request.'];
    }
    if (!in_array($request['status'], ['pending', 'approved'], true)) {
        return ['ok' => false, 'error' => 'This request can no longer be cancelled.'];
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE fm_file_requests SET status='cancelled', updated_at=NOW()
                                 WHERE id=? AND status IN ('pending','approved')");
        $update->execute([$requestId]);
        if ($update->rowCount() === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been processed.'];
        }
        $pdo->prepare("INSERT INTO fm_file_request_events (request_id,event_type,details,actor_id,created_at)
                       VALUES (?,'request_cancelled',?,?,NOW())")
            ->execute([$requestId, $reason ?: 'Cancelled', (int)$user['id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => 'Could not cancel the request.'];
    }

    fm_file_event((int)$request['file_id'], 'request_cancelled', $reason, (string)$request['ref']);
    fm_notify_request($request, 'cancelled', (int)$user['id']);
    fm_audit('Personnel file request cancelled', 'file_request', $requestId, (string)$request['ref'], $reason);
    return ['ok' => true];
}
