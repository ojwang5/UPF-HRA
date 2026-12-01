<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.alert.view');
fm_run_alert_scan();

$status = (string)($_GET['status'] ?? 'open');
if (!in_array($status, ['open','acknowledged','resolved','all'], true)) $status = 'open';
$rows = fm_alerts($user, $status);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'resolve') {
        $ok = fm_resolve_alert((int)($_POST['alert_id'] ?? 0), $user, trim((string)($_POST['note'] ?? '')));
        fm_redirect('/file/alerts.php?status=' . urlencode($status),
            $ok ? 'Alert resolved and escalation recorded.' : '',
            $ok ? '' : 'You are not authorised to resolve alerts.');
    }
}

$counts = [
    'open' => count(fm_alerts($user, 'open')),
    'resolved' => count(fm_alerts($user, 'resolved')),
    'all' => count(fm_alerts($user, 'all')),
];

fm_page_start('Alerts & Overdue', 'alerts', $user);
fm_heading('Alerts & Overdue Tasks',
    'Generated automatically from expected return dates, acknowledgement gaps, missing files and unreturned movements.');
?>

<div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
  <a class="fm-btn <?= $status==='open'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/alerts.php?status=open">Open (<?= $counts['open'] ?>)</a>
  <a class="fm-btn <?= $status==='resolved'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/alerts.php?status=resolved">Resolved (<?= $counts['resolved'] ?>)</a>
  <a class="fm-btn <?= $status==='all'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/alerts.php?status=all">All (<?= $counts['all'] ?>)</a>
</div>

<section class="fm-card">
  <div class="fm-card-head"><h2><?= e(ucfirst($status)) ?> alerts</h2><span class="badge badge-slate"><?= count($rows) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$rows): ?><div class="fm-empty"><strong>Nothing to action</strong>No alerts match this filter.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Alert</th><th>Severity</th><th>File</th><th>Officer</th><th>Movement</th><th>Raised</th><th>Status</th><th></th></tr></thead>
      <tbody><?php foreach ($rows as $a): ?>
        <tr>
          <td><strong><?= e((string)$a['title']) ?></strong><div style="font-size:12px;color:var(--fm-muted);max-width:380px"><?= e((string)$a['message']) ?></div></td>
          <td><span class="badge <?= $a['severity']==='critical'?'badge-red':($a['severity']==='warning'?'badge-amber':'badge-blue') ?>"><?= e(strtoupper((string)$a['severity'])) ?></span></td>
          <td><a href="/file/file.php?id=<?= (int)$a['file_id'] ?>"><?= e((string)$a['file_no']) ?></a></td>
          <td><?= e((string)$a['full_name']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)$a['service_no']) ?></span></td>
          <td><?= $a['ref'] ? '<a href="/file/movement.php?id=' . (int)$a['movement_id'] . '">' . e((string)$a['ref']) . '</a>' : '—' ?></td>
          <td><?= e((string)$a['alert_date']) ?></td>
          <td><span class="badge <?= $a['status']==='open'?'badge-amber':($a['status']==='resolved'?'badge-green':'badge-blue') ?>"><?= e((string)$a['status']) ?></span></td>
          <td>
            <?php if ($a['status'] !== 'resolved'): ?>
            <form method="post" action="/file/alerts.php?status=<?= e($status) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="resolve">
              <input type="hidden" name="alert_id" value="<?= (int)$a['id'] ?>">
              <input class="fm-control" style="width:150px;display:inline-block" name="note" placeholder="Resolution note">
              <button class="fm-btn fm-btn-outline fm-btn-sm" type="submit" style="margin-top:5px">Resolve</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
