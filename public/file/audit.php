<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.audit.view');

$filters = [
    'term' => (string)($_GET['term'] ?? ''),
    'action' => (string)($_GET['action'] ?? ''),
    'user_id' => (int)($_GET['user_id'] ?? 0),
    'from' => (string)($_GET['from'] ?? ''),
    'to' => (string)($_GET['to'] ?? ''),
];
$where = ["mode='file'"];
$params = [];
if ($filters['term'] !== '') {
    $where[] = '(a.action LIKE ? OR a.entity_label LIKE ? OR a.details LIKE ? OR a.user_name LIKE ?)';
    $like = '%' . $filters['term'] . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($filters['action'] !== '') { $where[] = 'a.action=?'; $params[] = $filters['action']; }
if ($filters['user_id'] > 0) { $where[] = 'a.user_id=?'; $params[] = $filters['user_id']; }
if ($filters['from'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['from'])) {
    $where[] = 'a.created_at>=?'; $params[] = $filters['from'] . ' 00:00:00';
}
if ($filters['to'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['to'])) {
    $where[] = 'a.created_at<=?'; $params[] = $filters['to'] . ' 23:59:59';
}
// Only show actions attached to records in registries the user may access.
$allowed = fm_user_registries($user);
if (!$allowed) $allowed = ['__none__'];
$in = implode(',', array_fill(0, count($allowed), '?'));
$scope = "( (a.entity_type='file' AND a.entity_id IN
                 (SELECT id FROM fm_files WHERE registry_code IN ($in)))
            OR (a.entity_type='movement' AND a.entity_id IN
                 (SELECT m.id FROM fm_movements m JOIN fm_files f ON f.id=m.file_id WHERE f.registry_code IN ($in)))
            OR (a.entity_type='document' AND a.entity_id IN
                 (SELECT d.id FROM fm_documents d JOIN fm_files f ON f.id=d.file_id WHERE f.registry_code IN ($in)))
            OR (a.entity_type='alert' AND a.entity_id IN
                 (SELECT al.id FROM fm_alerts al JOIN fm_files f ON f.id=al.file_id WHERE f.registry_code IN ($in))) )";
$where[] = $scope;
$scopeParams = array_merge($allowed, $allowed, $allowed, $allowed);
$params = array_merge($params, $scopeParams);

$st = db()->prepare("SELECT a.*, u.full_name AS linked_user
                     FROM fm_audit_logs a LEFT JOIN users u ON u.id=a.user_id
                     WHERE " . implode(' AND ', $where) . " ORDER BY a.id DESC LIMIT 400");
$st->execute($params);
$rows = $st->fetchAll();

$actionsStmt = db()->prepare("SELECT DISTINCT a.action FROM fm_audit_logs a
                              WHERE a.mode='file' AND $scope ORDER BY a.action LIMIT 200");
$actionsStmt->execute($scopeParams);
$actions = $actionsStmt->fetchAll();
$usersStmt = db()->prepare("SELECT DISTINCT u.id, u.full_name
                            FROM fm_audit_logs a JOIN users u ON u.id=a.user_id
                            WHERE a.mode='file' AND $scope ORDER BY u.full_name LIMIT 500");
$usersStmt->execute($scopeParams);
$users = $usersStmt->fetchAll();

fm_page_start('Audit Trail', 'audit', $user);
fm_heading('Security & Activity Audit Trail',
    'Includes file-mode verification, registration, movement decisions, document access, exports and administrative changes.');
?>

<form method="get" action="/file/audit.php" class="fm-card">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field"><label for="term">Search</label><input class="fm-control" id="term" name="term" value="<?= e($filters['term']) ?>" placeholder="Action, reference, details, user…"></div>
      <div class="fm-field"><label for="action">Action</label>
        <select class="fm-control" id="action" name="action"><option value="">All actions</option>
          <?php foreach ($actions as $a): ?><option value="<?= e((string)$a['action']) ?>" <?= $filters['action']===$a['action']?'selected':'' ?>><?= e((string)$a['action']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="fm-field"><label for="user_id">User</label>
        <select class="fm-control" id="user_id" name="user_id"><option value="0">All users</option>
          <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $filters['user_id']===(int)$u['id']?'selected':'' ?>><?= e((string)$u['full_name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="fm-field"><label for="from">From</label><input class="fm-control" type="date" id="from" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="fm-field"><label for="to">To</label><input class="fm-control" type="date" id="to" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="fm-field" style="justify-content:flex-end"><button class="fm-btn fm-btn-navy" type="submit">Filter</button></div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head"><h2>Audit events</h2><span class="badge badge-slate"><?= count($rows) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$rows): ?><div class="fm-empty">No audit events match the filters.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?><tr>
        <td style="white-space:nowrap"><?= e((string)$r['created_at']) ?></td>
        <td><?= e((string)($r['linked_user'] ?: $r['user_name'] ?: 'System')) ?></td>
        <td><span class="badge badge-slate"><?= e((string)$r['action']) ?></span></td>
        <td><?= e((string)($r['entity_type'] ?: '—')) ?><?= $r['entity_label'] ? ' · ' . e((string)$r['entity_label']) : '' ?></td>
        <td style="font-size:12px;max-width:420px"><?= e((string)($r['details'] ?: '—')) ?></td>
        <td style="font-size:11px"><?= e((string)($r['ip_address'] ?: '—')) ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
