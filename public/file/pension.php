<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.transfer.manage');
$registries = array_values(array_intersect(FM_REGISTRY_CODES, fm_user_registries($user)));
$sourceRegistries = array_values(array_diff($registries, ['pension']));
$canRequestPension = in_array('pension', $registries, true)
    && fm_can('fm.transfer.manage', 'pension', $user)
    && count($sourceRegistries) > 0;

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'complete') {
        $r = fm_complete_transfer((int)($_POST['history_id'] ?? 0), $user);
        $notice = !empty($r['ok']) ? 'Transfer approved and history preserved.' : (string)($r['error'] ?? 'Transfer failed.');
    } elseif ($action === 'request') {
        $r = fm_request_transfer((int)($_POST['file_id'] ?? 0), 'pension',
            trim((string)($_POST['auth_ref'] ?? '')), $user);
        $notice = !empty($r['ok']) ? 'Pension transfer requested for approval.' : (string)($r['error'] ?? 'Request failed.');
    }
}

$pending = fm_pending_transfers($user);
$retired = [];
$sourceFilesByEmployee = [];
if ($canRequestPension) {
    $sourceIn = implode(',', array_fill(0, count($sourceRegistries), '?'));
    $sourceFilesStmt = db()->prepare("SELECT employee_id, id, file_no FROM fm_files
                                      WHERE registry_code IN ($sourceIn) ORDER BY id");
    $sourceFilesStmt->execute($sourceRegistries);
    foreach ($sourceFilesStmt->fetchAll() as $sourceFile) {
        $sourceFilesByEmployee[(int)$sourceFile['employee_id']][] = $sourceFile;
    }
    foreach (fm_retired_employees() as $candidate) {
        if (!empty($sourceFilesByEmployee[(int)$candidate['id']])) $retired[] = $candidate;
    }
}
$history = [];
if ($registries) {
    $registryIn = implode(',', array_fill(0, count($registries), '?'));
    $historyStmt = db()->prepare("SELECT h.*, f.file_no, e.service_no, e.full_name
                                  FROM fm_file_registry_history h
                                  JOIN fm_files f ON f.id=h.file_id
                                  JOIN employees e ON e.id=f.employee_id
                                  WHERE h.to_registry IN ($registryIn) OR h.from_registry IN ($registryIn)
                                  ORDER BY h.id DESC LIMIT 200");
    $historyStmt->execute(array_merge($registries, $registries));
    $history = $historyStmt->fetchAll();
}
$pensionFiles = fm_files_query(['registry' => 'pension', 'limit' => 300], $user);

fm_page_start('Pension Transfers', 'pension_control', $user);
fm_heading('Pension Registry & Transfers',
    'Authorised pension transfers are recorded permanently. A file keeps its original reference, home registry and full history after transfer.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'failed') || str_contains($notice,'required') || str_contains($notice,'not') || str_contains($notice,'Close') ? 'fm-alert-error' : 'fm-alert-success' ?><?= e($notice) ?></div><?php endif; ?>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Pending transfer approvals</h2><span class="badge badge-amber"><?= count($pending) ?></span></div>
    <div class="fm-card-body tight">
      <?php if (!$pending): ?><div class="fm-empty">No transfers awaiting approval.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>File</th><th>Officer</th><th>From → To</th><th>Authority</th><th>Requested by</th><th></th></tr></thead>
        <tbody><?php foreach ($pending as $p): ?>
          <tr><td><a href="/file/file.php?id=<?= (int)$p['file_id'] ?>"><?= e((string)$p['file_no']) ?></a></td>
            <td><?= e((string)$p['full_name']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)$p['service_no']) ?></span></td>
            <td><?= e(fm_registry_name((string)$p['from_registry'])) ?> → <?= e(fm_registry_name((string)$p['to_registry'])) ?></td>
            <td><?= e((string)$p['authorisation_ref']) ?></td>
            <td><?= e((string)($p['requested_by'] ?: '—')) ?></td>
            <td><form method="post" action="/file/pension.php"><?= csrf_field() ?>
              <input type="hidden" name="action" value="complete"><input type="hidden" name="history_id" value="<?= (int)$p['id'] ?>">
              <button class="fm-btn fm-btn-primary fm-btn-sm" type="submit">Approve &amp; transfer</button>
            </form></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Pension candidates — retired personnel</h2><span class="badge badge-slate"><?= count($retired) ?></span></div>
    <div class="fm-card-body tight">
      <?php if (!$canRequestPension): ?><div class="fm-empty">Your registry entitlements do not permit requesting transfers into Pension from another registry.</div>
      <?php elseif (!$retired): ?><div class="fm-empty">No retired personnel with files in your authorised source registries were found.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>Force no</th><th>Officer</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach (array_slice($retired, 0, 80) as $r):
        $fr = $sourceFilesByEmployee[(int)$r['id']] ?? [];
        ?>
          <tr><td><?= e((string)$r['service_no']) ?></td>
            <td><?= e((string)$r['full_name']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)$r['rank']) ?></span></td>
            <td><?= e((string)($r['latest_status'] ?: 'inactive')) ?></td>
            <td><?php foreach ($fr as $f): ?>
                <form method="post" action="/file/pension.php" style="margin-bottom:6px"><?= csrf_field() ?>
                  <input type="hidden" name="action" value="request"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
                  <input class="fm-control fm-btn-sm" style="width:130px;display:inline-block" name="auth_ref" placeholder="Auth ref" required>
                  <button class="fm-btn fm-btn-gold fm-btn-sm" type="submit">Transfer <?= e((string)$f['file_no']) ?></button>
                </form>
              <?php endforeach; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>
</div>

<section class="fm-card">
  <div class="fm-card-head"><h2>Registry transfer history</h2><span class="badge badge-slate">Permanent</span></div>
  <div class="fm-card-body tight">
    <?php if (!$history): ?><div class="fm-empty">No transfers recorded.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>File</th><th>Officer</th><th>From → To</th><th>Type</th><th>Authority</th><th>When</th></tr></thead>
      <tbody><?php foreach ($history as $h): ?><tr>
        <td><?= e((string)$h['file_no']) ?></td><td><?= e((string)$h['full_name']) ?></td>
        <td><?= e(fm_registry_name((string)$h['from_registry'])) ?> → <?= e(fm_registry_name((string)$h['to_registry'])) ?></td>
        <td><?= e(str_replace('_', ' ', (string)$h['change_type'])) ?></td>
        <td><?= e((string)$h['authorisation_ref']) ?></td><td><?= e((string)$h['created_at']) ?></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<section class="fm-card">
  <div class="fm-card-head"><h2>Pension Registry files</h2><span class="badge badge-slate"><?= count($pensionFiles) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$pensionFiles): ?><div class="fm-empty">No files currently held in the Pension Registry.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>File no</th><th>Force no</th><th>Officer</th><th>Home registry</th><th>Location</th><th>Status</th><th></th></tr></thead>
      <tbody><?php foreach ($pensionFiles as $f): ?><tr>
        <td><?= e((string)$f['file_no']) ?></td><td><?= e((string)$f['service_no']) ?></td>
        <td><?= e((string)$f['full_name']) ?></td><td><?= e(fm_registry_name((string)$f['home_registry_code'])) ?></td>
        <td><?= e((string)($f['current_location'] ?: '—')) ?></td><td><?= fm_status_badge((string)$f['status']) ?></td>
        <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/file.php?id=<?= (int)$f['id'] ?>">Open</a></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
