<?php
declare(strict_types=1);
/**
 * Transfer reporting compliance.
 *
 * A transferred officer is expected to report at the new place of work within
 * TRANSFER_REPORT_GRACE_DAYS (14) days of the transfer being executed. This
 * watcher finds overdue transfers, sends warning signals to the destination
 * commanders and the Super Admin, and declares the officer AWOL on the daily
 * status board.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/notifications.php';

const TRANSFER_REPORT_GRACE_DAYS = 14;

/** Timestamp by which an executed transfer should have been reported. */
function transfer_report_deadline(array $t): ?string
{
    $base = (string)($t['executed_at'] ?? '');
    if ($base === '') return null;
    $ts = strtotime($base);
    if ($ts === false) return null;
    return date('Y-m-d H:i:s', $ts + TRANSFER_REPORT_GRACE_DAYS * 86400);
}

/** True when an executed transfer is still unreported after the grace period. */
function transfer_report_overdue(array $t): bool
{
    if (($t['status'] ?? '') !== 'executed') return false;
    if (($t['report_status'] ?? 'pending') === 'reported') return false;
    $due = transfer_report_deadline($t);
    return $due !== null && strtotime($due) <= time();
}

/** Human-readable destination for notifications (joined hierarchy labels). */
function transfer_destination_label(array $t): string
{
    $parts = [];
    if (($t['transfer_scope'] ?? 'hierarchy') === 'hierarchy') {
        foreach (['to_region_name', 'to_division_name', 'to_station_name', 'to_post_name'] as $key) {
            if (!empty($t[$key])) $parts[] = (string)$t[$key];
        }
    } else {
        foreach (['to_dir_name', 'to_unit_name'] as $key) {
            if (!empty($t[$key])) $parts[] = (string)$t[$key];
        }
    }
    return $parts ? implode(' › ', $parts) : 'the new place of work';
}

/** User ids of the commanders responsible for the destination posting. */
function transfer_destination_commanders(PDO $pdo, array $t): array
{
    $ids = [];
    $add = function (string $sql, int $id) use ($pdo, &$ids): void {
        if ($id <= 0) return;
        try {
            $st = $pdo->prepare($sql);
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                $ids[] = (int)$uid;
            }
        } catch (\Throwable $e) {
            // Never let a notification lookup break the watch.
        }
    };

    if (($t['transfer_scope'] ?? 'hierarchy') === 'hierarchy') {
        $add("SELECT id FROM users WHERE role='regional_commander' AND region_id=?", (int)($t['to_region_id'] ?? 0));
        $add("SELECT id FROM users WHERE role='division_commander' AND division_id=?", (int)($t['to_division_id'] ?? 0));
        $add("SELECT id FROM users WHERE role='station_commander' AND station_id=?", (int)($t['to_station_id'] ?? 0));
        $add("SELECT id FROM users WHERE role='post_commander' AND post_id=?", (int)($t['to_post_id'] ?? 0));
    } else {
        $add("SELECT id FROM users WHERE role='directorate_commander' AND directorate_id=?", (int)($t['to_directorate_id'] ?? 0));
        $add("SELECT id FROM users WHERE role='unit_commander' AND unit_id=?", (int)($t['to_unit_id'] ?? 0));
    }

    return array_values(array_unique(array_filter($ids)));
}

/**
 * Declare overdue transfers AWOL and send the warning signal to commanders.
 * Safe to call on every request: the `awol_at` guard makes it idempotent.
 *
 * @return int number of transfers newly declared AWOL
 */
function run_transfer_reporting_watch(PDO $pdo): int
{
    try {
        $grace = TRANSFER_REPORT_GRACE_DAYS;
        $stmt = $pdo->query("
            SELECT t.*, e.service_no, e.rank, e.full_name,
                   rg.name AS to_region_name, dv.name AS to_division_name,
                   st.name AS to_station_name, pt.name AS to_post_name,
                   dr.name AS to_dir_name, un.name AS to_unit_name
            FROM transfers t
            JOIN employees e ON e.id=t.employee_id
            LEFT JOIN regions      rg ON rg.id=t.to_region_id
            LEFT JOIN divisions    dv ON dv.id=t.to_division_id
            LEFT JOIN stations     st ON st.id=t.to_station_id
            LEFT JOIN posts        pt ON pt.id=t.to_post_id
            LEFT JOIN directorates dr ON dr.id=t.to_directorate_id
            LEFT JOIN units        un ON un.id=t.to_unit_id
            WHERE t.status='executed'
              AND t.movement_type='transfer'
              AND t.report_status='pending'
              AND t.awol_at IS NULL
              AND t.executed_at IS NOT NULL
              AND t.executed_at <= (NOW() - INTERVAL {$grace} DAY)
            ORDER BY t.executed_at ASC, t.id ASC
            LIMIT 100
        ");
    } catch (\Throwable $e) {
        return 0;
    }

    $rows = $stmt->fetchAll();
    if (!$rows) return 0;

    $mark = $pdo->prepare("UPDATE transfers
                           SET awol_at=NOW(), awol_reason=?
                           WHERE id=? AND awol_at IS NULL");
    $status = $pdo->prepare("
        INSERT INTO daily_status (employee_id, `date`, status, notes, auto_status)
        VALUES (?, ?, 'awol', ?, 0)
        ON DUPLICATE KEY UPDATE
            status = IF(recorded_by IS NULL, 'awol', status),
            notes  = IF(recorded_by IS NULL, VALUES(notes), notes),
            auto_status = IF(recorded_by IS NULL, 0, auto_status)
    ");

    $declared = 0;
    foreach ($rows as $t) {
        $label = personnel_label($t);
        $dest  = transfer_destination_label($t);
        $reason = 'Did not report within ' . TRANSFER_REPORT_GRACE_DAYS . ' days of transfer (executed '
                . date('j M Y', strtotime((string)$t['executed_at'])) . ').';
        $title = 'AWOL — ' . $label . ' did not report';
        $msg = $label . ' was transferred to ' . $dest . ' but did not report within '
             . TRANSFER_REPORT_GRACE_DAYS . ' days. The officer has been declared AWOL. '
             . 'Contact the officer and confirm their whereabouts.';

        try {
            $mark->execute([$reason, (int)$t['id']]);
            if ($mark->rowCount() === 0) continue; // handled by another request
        } catch (\Throwable $e) {
            continue;
        }

        try {
            $status->execute([(int)$t['employee_id'], date('Y-m-d'), $reason]);
        } catch (\Throwable $e) {
            // Daily status is informative; the transfer record still stands.
        }

        $opts = [
            'kind'       => 'warning',
            'link'       => '/transfers.php?view=not_reported',
            'created_by' => null,
        ];

        foreach (transfer_destination_commanders($pdo, $t) as $uid) {
            try {
                notify($title, $msg, 'user', $opts + ['target_user_id' => $uid]);
            } catch (\Throwable $e) { /* notification failures must not stop the sweep */ }
        }

        try {
            notify_superadmins('AWOL declaration — ' . $label, $msg, $opts);
            if (!empty($t['requested_by'])) {
                notify($title, $msg, 'user', $opts + ['target_user_id' => (int)$t['requested_by']]);
            }
        } catch (\Throwable $e) { /* ignore */ }

        log_activity('Declared AWOL after transfer', 'transfer', (string)$t['id'], (int)$t['id'], $label . ' — ' . $dest);
        $declared++;
    }

    return $declared;
}
