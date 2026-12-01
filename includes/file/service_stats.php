<?php
declare(strict_types=1);
require_once __DIR__ . '/service_documents.php';
require_once dirname(__DIR__) . '/notifications.php';

/* ─── Dashboard figures — every number comes from MySQL ─────────────────── */

function fm_dashboard_stats(?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    $stats = [
        'total' => 0, 'ap' => 0, 'open' => 0, 'confidential' => 0, 'pension' => 0,
        'outside' => 0, 'overdue' => 0, 'missing' => 0, 'awaiting_approval' => 0,
        'awaiting_return' => 0, 'unacknowledged' => 0, 'damaged' => 0,
        'documents' => 0, 'verified' => 0, 'registry_total' => 0,
    ];
    if (!$allowed) return $stats;
    $in = implode(',', array_fill(0, count($allowed), '?'));

    $st = db()->prepare("SELECT registry_code, COUNT(*) n FROM fm_files WHERE registry_code IN ($in) GROUP BY registry_code");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) {
        $code = fm_normalize_registry((string)$r['registry_code']);
        if (isset($stats[$code])) $stats[$code] = (int)$r['n'];
        $stats['total'] += (int)$r['n'];
    }
    $st = db()->prepare("SELECT
            SUM(CASE WHEN f.status IN ('outside_registry','in_transit') THEN 1 ELSE 0 END) outside,
            SUM(CASE WHEN f.status='missing' THEN 1 ELSE 0 END) missing,
            SUM(CASE WHEN f.file_condition IN ('damaged','poor') THEN 1 ELSE 0 END) damaged,
            SUM(CASE WHEN inv.last_verified_at IS NOT NULL THEN 1 ELSE 0 END) verified
            FROM fm_files f LEFT JOIN fm_file_inventory inv ON inv.file_id=f.id
            WHERE f.registry_code IN ($in)");
    $st->execute($allowed);
    foreach ($st->fetch() ?: [] as $k => $v) if (isset($stats[$k])) $stats[$k] = (int)$v;

    $st = db()->prepare("SELECT
            SUM(CASE WHEN m.status='pending' THEN 1 ELSE 0 END) awaiting_approval,
            SUM(CASE WHEN m.status IN ('dispatched','acknowledged') THEN 1 ELSE 0 END) awaiting_return,
            SUM(CASE WHEN m.status IN ('dispatched','acknowledged') AND m.expected_return_date < CURDATE() THEN 1 ELSE 0 END) overdue,
            SUM(CASE WHEN m.status='dispatched' AND m.acknowledged_at IS NULL AND m.dispatch_date < DATE_SUB(CURDATE(), INTERVAL 3 DAY) THEN 1 ELSE 0 END) unacknowledged
            FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
            WHERE f.registry_code IN ($in)");
    $st->execute($allowed);
    foreach ($st->fetch() ?: [] as $k => $v) if (isset($stats[$k])) $stats[$k] = (int)$v;

    $st = db()->prepare("SELECT COUNT(*) n FROM fm_documents d JOIN fm_files f ON f.id=d.file_id
                         WHERE f.registry_code IN ($in)");
    $st->execute($allowed);
    $stats['documents'] = (int)$st->fetchColumn();

    $st = db()->prepare("SELECT COUNT(*) n FROM fm_storage_rooms WHERE registry_code IN ($in)");
    $st->execute($allowed);
    $stats['registry_total'] = (int)$st->fetchColumn();
    return $stats;
}

/** All dashboard visualisation series, computed from live records. */
function fm_chart_data(?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $db = db();

    $byRegistry = [];
    $st = $db->prepare("SELECT registry_code, COUNT(*) n FROM fm_files WHERE registry_code IN ($in) GROUP BY registry_code");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $byRegistry[fm_normalize_registry((string)$r['registry_code'])] = (int)$r['n'];

    $byRank = [];
    $st = $db->prepare("SELECT e.rank, COUNT(*) n FROM fm_files f JOIN employees e ON e.id=f.employee_id
                        WHERE f.registry_code IN ($in) GROUP BY e.rank ORDER BY n DESC LIMIT 12");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $byRank[(string)$r['rank']] = (int)$r['n'];

    $monthlyReg = [];
    $st = $db->prepare("SELECT DATE_FORMAT(opened_on,'%Y-%m') ym, COUNT(*) n FROM fm_files
                        WHERE registry_code IN ($in) AND opened_on >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                        GROUP BY ym ORDER BY ym");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $monthlyReg[(string)$r['ym']] = (int)$r['n'];

    $monthlyMov = [];
    $st = $db->prepare("SELECT DATE_FORMAT(m.dispatch_date,'%Y-%m') ym,
                        SUM(CASE WHEN m.movement_type='internal' THEN 1 ELSE 0 END) internal_n,
                        SUM(CASE WHEN m.movement_type='external' THEN 1 ELSE 0 END) external_n
                        FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                        WHERE f.registry_code IN ($in) AND m.dispatch_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                        GROUP BY ym ORDER BY ym");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) {
        $monthlyMov[(string)$r['ym']] = ['internal' => (int)$r['internal_n'], 'external' => (int)$r['external_n']];
    }

    $external = [];
    $st = $db->prepare("SELECT COALESCE(i.category,'other') category, COUNT(*) n
                        FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                        LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
                        WHERE f.registry_code IN ($in) AND m.movement_type='external'
                        GROUP BY category");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $external[(string)$r['category']] = (int)$r['n'];

    $storage = [];
    $storageSql = "SELECT rm.registry_code,
                        COUNT(DISTINCT rm.id) rooms, COUNT(DISTINCT cb.id) cabinets,
                        COUNT(DISTINCT rk.id) racks, COUNT(DISTINCT sh.id) shelves,
                        COUNT(DISTINCT b.id) boxes, SUM(COALESCE(b.capacity,0)) total_capacity,
                        COUNT(inv.file_id) occupied
                   FROM fm_storage_rooms rm
                   LEFT JOIN fm_storage_cabinets cb ON cb.room_id=rm.id
                   LEFT JOIN fm_storage_racks rk ON rk.cabinet_id=cb.id
                   LEFT JOIN fm_storage_shelves sh ON sh.rack_id=rk.id
                   LEFT JOIN fm_storage_boxes b ON b.shelf_id=sh.id
                   LEFT JOIN fm_file_inventory inv ON inv.current_box_id=b.id
                   WHERE rm.registry_code IN ($in)
                   GROUP BY rm.registry_code";
    $st = $db->prepare($storageSql);
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $storage[fm_normalize_registry((string)$r['registry_code'])] = $r;

    $overdueDest = [];
    $st = $db->prepare("SELECT m.destination_label, COUNT(*) n FROM fm_movements m
                        JOIN fm_files f ON f.id=m.file_id
                        WHERE f.registry_code IN ($in)
                          AND m.status IN ('dispatched','acknowledged')
                          AND m.expected_return_date < CURDATE()
                        GROUP BY m.destination_label ORDER BY n DESC LIMIT 10");
    $st->execute($allowed);
    foreach ($st->fetchAll() as $r) $overdueDest[(string)$r['destination_label']] = (int)$r['n'];

    return [
        'by_registry' => $byRegistry, 'by_rank' => $byRank,
        'monthly_registrations' => $monthlyReg, 'monthly_movements' => $monthlyMov,
        'external' => $external, 'storage' => $storage, 'overdue_destinations' => $overdueDest,
    ];
}

function fm_recent_activities(?array $user = null, int $limit = 8): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $st = db()->prepare("SELECT ev.event_type, ev.details, ev.reference, ev.created_at,
                                f.file_no, e.service_no, e.full_name, f.registry_code
                         FROM fm_file_events ev JOIN fm_files f ON f.id=ev.file_id
                         JOIN employees e ON e.id=f.employee_id
                         WHERE f.registry_code IN ($in)
                         ORDER BY ev.created_at DESC, ev.id DESC LIMIT " . (int)$limit);
    $st->execute($allowed);
    return $st->fetchAll();
}

function fm_pending_approvals(?array $user = null): array {
    $user = $user ?: current_user();
    return fm_movements_query(['status' => 'pending', 'limit' => 20], $user);
}

/* ─── Overdue / alert engine ────────────────────────────────────────────── */

/**
 * Scans live records and writes one alert per file/type/day. Never modifies
 * movement history. Safe to run on dashboard load and from the daily cron.
 *
 * @return int number of new alerts written
 */
function fm_run_alert_scan(): int {
    $pdo = db();
    $today = date('Y-m-d');
    $soon = date('Y-m-d', strtotime('+' . max(1, (int)fm_setting('fm_alert_approaching_days', '7')) . ' days'));
    $staleDays = max(1, (int)fm_setting('fm_inventory_stale_days', '90'));
    $written = 0;

    $insert = function(int $fileId, ?int $movementId, string $type, string $severity, string $title,
                       string $message, ?string $due) use ($pdo, $today, &$written): void {
        try {
            $st = $pdo->prepare("INSERT IGNORE INTO fm_alerts
                (file_id,movement_id,alert_date,alert_type,severity,title,message,due_date,status,created_at)
                VALUES (?,?,?,?,?,?,?,?,'open',NOW())");
            $st->execute([$fileId, $movementId, $today, $type, $severity, $title, $message, $due]);
            if ($st->rowCount() > 0) ++$written;
        } catch (\Throwable $e) {}
    };

    foreach ($pdo->query("SELECT m.id, m.file_id, m.ref, m.status, m.dispatch_date,
                                 m.destination_label, m.expected_return_date,
                                 f.file_no, e.full_name, e.service_no
                          FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                          JOIN employees e ON e.id=f.employee_id
                          WHERE m.status IN ('dispatched','acknowledged')") as $r) {
        $label = $r['file_no'] . ' — ' . $r['full_name'];
        if ($r['expected_return_date'] < $today) {
            $days = (int)round((strtotime($today) - strtotime((string)$r['expected_return_date'])) / 86400);
            $insert((int)$r['file_id'], (int)$r['id'], 'overdue', 'critical', 'Overdue file — ' . $label,
                    'File sent to ' . $r['destination_label'] . ' under ' . $r['ref'] . ' is ' . $days . ' day(s) overdue.',
                    (string)$r['expected_return_date']);
        } elseif ($r['expected_return_date'] <= $soon) {
            $insert((int)$r['file_id'], (int)$r['id'], 'due_soon', 'warning', 'Return date approaching — ' . $label,
                    'Expected back from ' . $r['destination_label'] . ' on ' . $r['expected_return_date'] . '.',
                    (string)$r['expected_return_date']);
        }
        if ($r['status'] === 'dispatched' && $r['dispatch_date'] < date('Y-m-d', strtotime('-3 days'))) {
            $insert((int)$r['file_id'], (int)$r['id'], 'unacknowledged', 'warning', 'Acknowledgement outstanding — ' . $label,
                    'No recipient acknowledgement has been recorded for ' . $r['ref'] . '.', null);
        }
    }

    foreach ($pdo->query("SELECT f.id, f.file_no, f.file_condition, f.status, e.full_name
                          FROM fm_files f JOIN employees e ON e.id=f.employee_id
                          WHERE f.status='missing' OR f.file_condition IN ('damaged','poor')") as $r) {
        $type = $r['status'] === 'missing' ? 'missing' : 'damaged';
        $insert((int)$r['id'], null, $type, $type === 'missing' ? 'critical' : 'warning',
                ucfirst($type) . ' file — ' . $r['file_no'],
                $r['full_name'] . ' — physical file condition: ' . $r['file_condition'] . '.', null);
    }

    foreach ($pdo->query("SELECT m.id, m.file_id, m.ref, f.file_no, m.created_at
                          FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                          WHERE m.status='pending' AND m.created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)") as $r) {
        $insert((int)$r['file_id'], (int)$r['id'], 'pending_approval', 'warning',
                'Movement awaiting approval — ' . $r['file_no'], 'Request ' . $r['ref'] . ' is pending authorisation.', null);
    }

    foreach ($pdo->query("SELECT f.id, f.file_no, e.full_name, inv.last_verified_at
                          FROM fm_files f JOIN employees e ON e.id=f.employee_id
                          LEFT JOIN fm_file_inventory inv ON inv.file_id=f.id
                          WHERE f.status='in_registry'
                            AND (inv.last_verified_at IS NULL OR inv.last_verified_at < DATE_SUB(NOW(), INTERVAL {$staleDays} DAY))") as $r) {
        $insert((int)$r['id'], null, 'not_verified', 'info', 'Physical verification due — ' . $r['file_no'],
                $r['full_name'] . ' has not been physically verified within ' . $staleDays . ' days.', null);
    }
    return $written;
}

/** Push open alerts to accounts that may act on them (once per alert). */
function fm_notify_alerts(): void {
    $rows = db()->query("SELECT a.*, f.registry_code, f.file_no FROM fm_alerts a
                         JOIN fm_files f ON f.id=a.file_id
                         WHERE a.status='open' AND a.alert_date=CURDATE()
                           AND NOT EXISTS (SELECT 1 FROM fm_alert_escalations e WHERE e.alert_id=a.id AND e.escalation_level=1)
                         LIMIT 200")->fetchAll();
    foreach ($rows as $a) {
        try {
            $registry = fm_normalize_registry((string)$a['registry_code']);
            foreach (fm_file_notification_recipients($registry, 0) as $uid) {
                notify('File Management: ' . (string)$a['title'], (string)$a['message'], 'user', [
                    'target_user_id' => $uid, 'kind' => 'file_alert', 'link' => '/file/alerts.php',
                ]);
            }
            db()->prepare("INSERT INTO fm_alert_escalations (alert_id,escalation_level,channel,note,created_at)
                           VALUES (?,1,'dashboard','Notified authorised registry users',NOW())")
                ->execute([(int)$a['id']]);
        } catch (\Throwable $e) {}
    }
}

function fm_alerts(?array $user = null, string $status = 'open'): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $params = $allowed;
    $where = "f.registry_code IN ($in)";
    if ($status !== 'all') { $where .= ' AND a.status=?'; $params[] = $status; }
    $st = db()->prepare("SELECT a.*, f.file_no, f.registry_code, e.service_no, e.full_name, m.ref
                         FROM fm_alerts a
                         JOIN fm_files f ON f.id=a.file_id
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN fm_movements m ON m.id=a.movement_id
                         WHERE $where ORDER BY a.status='open' DESC, a.alert_date DESC, a.id DESC LIMIT 300");
    $st->execute($params);
    return $st->fetchAll();
}

function fm_resolve_alert(int $alertId, array $user, string $note = ''): bool {
    $row = db()->prepare("SELECT a.file_id, a.title, a.status, f.registry_code
                          FROM fm_alerts a JOIN fm_files f ON f.id=a.file_id WHERE a.id=?");
    $row->execute([$alertId]);
    $alert = $row->fetch();
    if (!$alert || $alert['status'] === 'resolved'
        || !fm_can('fm.alert.view', (string)$alert['registry_code'], $user)) return false;
    $updated = db()->prepare("UPDATE fm_alerts SET status='resolved', resolved_at=NOW()
                              WHERE id=? AND status<>'resolved'");
    $updated->execute([$alertId]);
    if ($updated->rowCount() !== 1) return false;
    db()->prepare("INSERT INTO fm_alert_escalations (alert_id,escalation_level,channel,note,created_at)
                   VALUES (?,2,'dashboard',?,NOW())")->execute([$alertId, $note ?: 'Resolved by ' . $user['full_name']]);
    fm_file_event((int)$alert['file_id'], 'alert_resolved', (string)$alert['title'] . ' — ' . ($note ?: 'Resolved'));
    fm_audit('Alert resolved', 'alert', $alertId, '', $note);
    return true;
}

/* ─── Universal search ──────────────────────────────────────────────────── */

/** One query across personnel, files, movements, institutions and locations. */
function fm_universal_search(string $term, array $filters, ?array $user = null): array {
    $user = $user ?: current_user();
    $allowed = fm_user_registries($user);
    if (!$allowed) return [];
    $term = trim($term);
    if ($term === '') return [];
    $in = implode(',', array_fill(0, count($allowed), '?'));
    $params = array_merge($allowed, ["%{$term}%", "%{$term}%", "%{$term}%", "%{$term}%",
                                     "%{$term}%", "%{$term}%", "%{$term}%", "%{$term}%",
                                     "%{$term}%", "%{$term}%"]);
    $where = "f.registry_code IN ($in) AND (
        e.service_no LIKE ? OR f.file_no LIKE ? OR e.full_name LIKE ? OR e.rank LIKE ?
        OR f.registry_code LIKE ? OR e.directorate LIKE ? OR rg.name LIKE ?
        OR m.ref LIKE ? OR i.name LIKE ? OR CONCAT_WS('/', rm.code, cb.code, rk.code, sh.code, b.code) LIKE ?
    )";
    if (!empty($filters['registry']) && in_array($filters['registry'], $allowed, true)) {
        $where .= ' AND f.registry_code=?';
        $params[] = $filters['registry'];
    }
    if (!empty($filters['status'])) { $where .= ' AND f.status=?'; $params[] = $filters['status']; }
    $sql = "SELECT DISTINCT f.id, f.file_no, f.registry_code, f.status, e.service_no, e.full_name, e.rank,
                   e.directorate, rg.name AS region_name, m.ref AS movement_ref, i.name AS institution_name,
                   CONCAT_WS(' / ', rm.code, cb.code, rk.code, sh.code, b.code) AS storage_address
            FROM fm_files f
            JOIN employees e ON e.id=f.employee_id
            LEFT JOIN regions rg ON rg.id=e.region_id
            LEFT JOIN fm_movements m ON m.file_id=f.id
            LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
            LEFT JOIN fm_file_inventory inv ON inv.file_id=f.id
            LEFT JOIN fm_storage_boxes b ON b.id=inv.current_box_id
            LEFT JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
            LEFT JOIN fm_storage_racks rk ON rk.id=sh.rack_id
            LEFT JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
            LEFT JOIN fm_storage_rooms rm ON rm.id=cb.room_id
            WHERE $where ORDER BY f.id DESC LIMIT 200";
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
