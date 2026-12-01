<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_access();

// Keep the alert table current from live movement/condition records.
fm_run_alert_scan();

$stats = fm_dashboard_stats($user);
$charts = fm_chart_data($user);
$allowedRegistries = fm_user_registries($user);
$recent = fm_recent_activities($user, 8);
$approvals = fm_pending_approvals($user);
$alerts = fm_alerts($user, 'open');
$elevated = fm_is_superadmin($user) && fm_elevated_valid(false);

fm_page_start('File Management Dashboard', 'dashboard', $user);
?>

<div class="fm-mode-banner">
  <div>
    <strong><?= $elevated ? 'FILE MANAGEMENT MODE ACTIVE' : 'FILE MANAGEMENT MODE' ?></strong>
    <div style="font-size:12px;opacity:.85;margin-top:3px">
      <?= e((string)($user['full_name'] ?? '')) ?> ·
      <?= e(implode(', ', array_map('fm_role_label', fm_user_roles($user)))) ?>
      <?php if ($elevated && !empty($_SESSION['fm_elevated']['expires_at'])): ?>
        · Authorisation expires at <?= e(date('H:i:s', (int)$_SESSION['fm_elevated']['expires_at'])) ?>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!fm_is_file_only($user)): ?>
  <form method="post" action="/file/return_mode.php" class="fm-inline"><?= csrf_field() ?>
    <button type="submit" class="fm-btn fm-btn-light fm-btn-sm">RETURN TO HRAS MODE</button>
  </form>
  <?php endif; ?>
</div>

<?php fm_heading('Registry Overview',
    'All figures below are calculated directly from the live File Management records. No sample data is shown.',
    fm_can('fm.file.register') ? '<a class="fm-btn fm-btn-primary" href="/file/register.php">Register a file</a>' : ''
    . (fm_can('fm.movement.create') ? '<a class="fm-btn fm-btn-navy" href="/file/movements.php?new=1">Request movement</a>' : '')
); ?>

<div class="fm-stats">
  <?php fm_stat_card('Total registered files', $stats['total'], 'gold', '/file/search.php'); ?>
  <?php if (in_array('ap', $allowedRegistries, true)): fm_stat_card('AP Registry', $stats['ap'], '', '/file/registry.php?code=ap'); endif; ?>
  <?php if (in_array('open', $allowedRegistries, true)): fm_stat_card('Open Registry', $stats['open'], '', '/file/registry.php?code=open'); endif; ?>
  <?php if (in_array('confidential', $allowedRegistries, true)): fm_stat_card('Confidential', $stats['confidential'], 'purple', '/file/registry.php?code=confidential'); endif; ?>
  <?php if (in_array('pension', $allowedRegistries, true)): fm_stat_card('Pension', $stats['pension'], '', '/file/registry.php?code=pension'); endif; ?>
  <?php fm_stat_card('Outside registry', $stats['outside'], 'amber', '/file/movements.php?view=returns'); ?>
  <?php fm_stat_card('Overdue returns', $stats['overdue'], 'red', '/file/alerts.php'); ?>
  <?php fm_stat_card('Missing files', $stats['missing'], 'red', '/file/alerts.php'); ?>
  <?php fm_stat_card('Awaiting approval', $stats['awaiting_approval'], 'amber', '/file/movements.php?view=approvals'); ?>
  <?php fm_stat_card('Awaiting return', $stats['awaiting_return'], 'amber', '/file/movements.php?view=returns'); ?>
  <?php fm_stat_card('Acknowledgement outstanding', $stats['unacknowledged'], 'amber', '/file/alerts.php'); ?>
  <?php fm_stat_card('Digital documents', $stats['documents'], 'green', '/file/documents.php'); ?>
</div>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Registration by registry</h2><span class="badge badge-slate">Live</span></div>
    <div class="fm-card-body">
      <?php
      $regLabels = ['ap'=>'AP Registry','open'=>'Open Registry','confidential'=>'Confidential','pension'=>'Pension'];
      $maxReg = max(1, max(array_values($charts['by_registry'] ?: [0])));
      if (!$charts['by_registry']): echo '<div class="fm-empty">No files registered yet.</div>'; endif;
      ?>
      <div class="fm-bars">
        <?php foreach ($regLabels as $code => $label): $v = (int)($charts['by_registry'][$code] ?? 0); ?>
          <div class="fm-bar-row"><span><?= e($label) ?></span>
            <div class="fm-bar-track"><div class="fm-bar-fill" style="width:<?= (int)round($v / $maxReg * 100) ?>%"></div></div>
            <span class="v"><?= $v ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Rank distribution</h2><span class="badge badge-slate">Live</span></div>
    <div class="fm-card-body">
      <?php if (!$charts['by_rank']): ?><div class="fm-empty">No personnel files registered.</div><?php else: ?>
      <table class="fm-mini-table">
        <?php $maxRank = max(1, max(array_values($charts['by_rank']))); foreach ($charts['by_rank'] as $r => $n): ?>
        <tr><td><?= e((string)$r) ?></td>
          <td style="width:45%"><div class="fm-bar-track"><div class="fm-bar-fill" style="width:<?= (int)round($n / $maxRank * 100) ?>%"></div></div></td>
          <td><?= (int)$n ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
    </div>
  </section>
</div>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Registration &amp; movement trend</h2><span class="badge badge-slate">Last 12 months</span></div>
    <div class="fm-card-body">
      <?php if (!$charts['monthly_registrations'] && !$charts['monthly_movements']): ?>
        <div class="fm-empty">No dated activity recorded.</div>
      <?php else:
        $months = array_unique(array_merge(array_keys($charts['monthly_registrations']), array_keys($charts['monthly_movements'])));
        sort($months);
        $maxM = 1;
        foreach ($months as $m) {
            $maxM = max($maxM, (int)($charts['monthly_registrations'][$m] ?? 0),
                (int)($charts['monthly_movements'][$m]['internal'] ?? 0) + (int)($charts['monthly_movements'][$m]['external'] ?? 0));
        }
      ?>
      <div class="fm-bars">
        <?php foreach ($months as $m):
            $reg = (int)($charts['monthly_registrations'][$m] ?? 0);
            $internal = (int)($charts['monthly_movements'][$m]['internal'] ?? 0);
            $external = (int)($charts['monthly_movements'][$m]['external'] ?? 0);
        ?>
          <div class="fm-bar-row"><span><?= e($m) ?></span>
            <div class="fm-bar-track">
              <div class="fm-bar-fill" style="width:<?= (int)round($reg / $maxM * 100) ?>%;background:#c8a227" title="Registered: <?= $reg ?>"></div>
              <div class="fm-bar-fill" style="width:<?= (int)round(($internal + $external) / $maxM * 100) ?>%;background:#155e97;margin-top:2px" title="Movements: <?= $internal + $external ?>"></div>
            </div>
            <span class="v" title="Reg / Mov"><?= $reg ?>/<?= $internal + $external ?></span></div>
        <?php endforeach; ?>
      </div>
      <p style="font-size:11px;color:var(--fm-muted);margin:12px 0 0">Gold = files registered · Blue = movements (internal + external)</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>External institutions</h2><span class="badge badge-slate">Movements</span></div>
    <div class="fm-card-body">
      <?php if (!$charts['external']): ?><div class="fm-empty">No external movements recorded.</div><?php else: ?>
      <table class="fm-mini-table">
        <?php $labels = ['igg'=>'Inspectorate of Government','mps'=>'Ministry of Public Service','moi'=>'Ministry of Internal Affairs','court'=>'Courts of Law','other'=>'Other institutions'];
        foreach ($charts['external'] as $cat => $n): ?>
        <tr><td><?= e($labels[$cat] ?? ucfirst((string)$cat)) ?></td><td><?= (int)$n ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
      <div style="margin-top:14px;border-top:1px solid var(--fm-line);padding-top:12px">
        <strong style="font-size:12px">Internal vs external movements</strong>
        <?php
        $intTotal = $extTotal = 0;
        foreach ($charts['monthly_movements'] as $mv) { $intTotal += (int)$mv['internal']; $extTotal += (int)$mv['external']; }
        ?>
        <div class="fm-bars" style="margin-top:8px">
          <div class="fm-bar-row"><span>Internal</span><div class="fm-bar-track"><div class="fm-bar-fill" style="width:<?= $intTotal + $extTotal ? (int)round($intTotal / ($intTotal + $extTotal) * 100) : 0 ?>%"></div></div><span class="v"><?= $intTotal ?></span></div>
          <div class="fm-bar-row"><span>External</span><div class="fm-bar-track"><div class="fm-bar-fill" style="width:<?= $intTotal + $extTotal ? (int)round($extTotal / ($intTotal + $extTotal) * 100) : 0 ?>%;background:#c8a227"></div></div><span class="v"><?= $extTotal ?></span></div>
        </div>
      </div>
    </div>
  </section>
</div>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Storage utilisation</h2><a href="/file/storage.php">Open inventory</a></div>
    <div class="fm-card-body">
      <?php if (!$charts['storage']): ?><div class="fm-empty">No storage structure has been created yet.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>Registry</th><th>Rooms</th><th>Cabinets</th><th>Racks</th><th>Shelves</th><th>Boxes</th><th>Capacity</th><th>Occupied</th></tr></thead>
        <tbody>
        <?php foreach ($charts['storage'] as $code => $s): ?>
          <tr><td><strong><?= e(fm_registry_name((string)$code)) ?></strong></td>
            <td><?= (int)$s['rooms'] ?></td><td><?= (int)$s['cabinets'] ?></td><td><?= (int)$s['racks'] ?></td>
            <td><?= (int)$s['shelves'] ?></td><td><?= (int)$s['boxes'] ?></td>
            <td><?= (int)$s['total_capacity'] ?></td><td><?= (int)$s['occupied'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Overdue by destination</h2><a href="/file/alerts.php">View alerts</a></div>
    <div class="fm-card-body">
      <?php if (!$charts['overdue_destinations']): ?><div class="fm-empty"><strong>Nothing overdue</strong>All movements are within their expected return dates.</div><?php else: ?>
      <table class="fm-mini-table">
        <?php foreach ($charts['overdue_destinations'] as $dest => $n): ?>
        <tr><td><?= e((string)$dest) ?></td><td><span class="badge badge-red"><?= (int)$n ?></span></td></tr>
        <?php endforeach; ?>
      </table>
      <?php endif; ?>
    </div>
  </section>
</div>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Recent file activity</h2><a href="/file/audit.php">Full audit trail</a></div>
    <div class="fm-card-body">
      <?php if (!$recent): ?><div class="fm-empty">No file activity recorded yet.</div><?php else: ?>
      <ul class="fm-timeline">
        <?php foreach ($recent as $r): ?>
          <li><div class="t-when"><?= e((string)$r['created_at']) ?> · <?= e(fm_registry_name((string)$r['registry_code'])) ?></div>
            <div class="t-title"><?= e((string)$r['full_name']) ?> <span style="font-weight:400;color:var(--fm-muted)">(<?= e((string)$r['service_no']) ?>)</span></div>
            <div class="t-detail"><?= e(ucwords(str_replace('_', ' ', (string)$r['event_type']))) ?> — <?= e((string)($r['details'] ?? '')) ?> <?= $r['reference'] ? '· ' . e((string)$r['reference']) : '' ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Action queue</h2><span class="badge badge-amber"><?= count($approvals) + count($alerts) ?> items</span></div>
    <div class="fm-card-body">
      <?php if (!$approvals && !$alerts): ?><div class="fm-empty"><strong>All clear</strong>No pending approvals or open alerts.</div><?php endif; ?>
      <?php foreach ($approvals as $a): ?>
        <div style="padding:9px 0;border-bottom:1px solid #edf1f6">
          <span class="badge badge-amber">Approval</span>
          <a href="/file/movement.php?id=<?= (int)$a['id'] ?>"><strong><?= e((string)$a['ref']) ?></strong></a>
          <div style="font-size:12px;color:var(--fm-muted)"><?= e((string)$a['full_name']) ?> → <?= e((string)$a['destination_label']) ?></div>
        </div>
      <?php endforeach; ?>
      <?php foreach (array_slice($alerts, 0, 8) as $a): ?>
        <div style="padding:9px 0;border-bottom:1px solid #edf1f6">
          <span class="badge <?= $a['severity'] === 'critical' ? 'badge-red' : 'badge-amber' ?>"><?= e(strtoupper((string)$a['alert_type'])) ?></span>
          <a href="/file/alerts.php"><?= e((string)$a['title']) ?></a>
          <div style="font-size:12px;color:var(--fm-muted)"><?= e(mb_substr((string)$a['message'], 0, 110)) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<?php fm_page_end(); ?>
