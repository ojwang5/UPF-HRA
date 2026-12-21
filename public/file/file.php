<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.file.view');

$id = (int)($_GET['id'] ?? 0);
$file = $id ? fm_get_file($id) : null;
if (!$file) { http_response_code(404); exit('File record not found.'); }
if (!fm_can('fm.file.view', (string)$file['registry_code'], $user)) {
    http_response_code(403);
    exit('Access denied: this file belongs to a registry outside your authorisation.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'condition' && fm_can('fm.file.edit', $file['registry_code'], $user)) {
        $ok = fm_set_file_condition($id, (string)($_POST['condition'] ?? ''), (string)($_POST['note'] ?? ''), $user);
        fm_redirect('/file/file.php?id=' . $id, $ok ? 'Condition recorded.' : '',
            $ok ? '' : 'Invalid condition value.');
    } elseif ($action === 'relocate' && fm_can('fm.storage.manage', $file['registry_code'], $user)) {
        $boxId = (int)($_POST['box_id'] ?? 0);
        $address = $boxId > 0 ? fm_box_address($boxId) : [];
        $ok = $address && $address['registry_code'] === $file['registry_code']
            && fm_assign_storage($id, $boxId, false);
        if ($ok) fm_audit('File relocated', 'file', $id, (string)$file['file_no'], 'Box #' . $boxId);
        fm_redirect('/file/file.php?id=' . $id, $ok ? 'File location updated.' : '',
            $ok ? '' : 'Select a valid storage box.');
    } elseif ($action === 'transfer' && fm_can('fm.transfer.manage')) {
        $r = fm_request_transfer($id, (string)($_POST['to_registry'] ?? ''),
            trim((string)($_POST['auth_ref'] ?? '')), $user);
        fm_redirect('/file/file.php?id=' . $id,
            !empty($r['ok']) ? 'Transfer requested for approval.' : '',
            empty($r['ok']) ? (string)($r['error'] ?? '') : '');
    } else {
        fm_redirect('/file/file.php?id=' . $id, '', 'You are not authorised to perform that action.');
    }
}

$timeline = fm_file_timeline($id);
$fileNotifications = fm_file_notifications($id, $user);
$documents = fm_documents_for($id, true);
$docCounts = fm_document_counts($id);
$movements = fm_movements_query(['term' => (string)$file['file_no'], 'limit' => 100], $user);
$movements = array_values(array_filter($movements, fn($m) => (int)$m['file_id'] === $id));
$boxes = db()->query("SELECT b.id, b.code, rm.registry_code, rm.code room_code, cb.code cabinet_code,
                             rk.code rack_code, sh.code shelf_code
                      FROM fm_storage_boxes b
                      JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
                      JOIN fm_storage_racks rk ON rk.id=sh.rack_id
                      JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                      JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                      WHERE rm.registry_code=" . db()->quote((string)$file['registry_code']) . "
                      ORDER BY rm.code, cb.code, rk.code, sh.code, b.code")->fetchAll();
$transferTargets = array_values(array_filter(FM_REGISTRY_CODES, static function(string $registry) use ($file, $user): bool {
    return $registry !== fm_normalize_registry((string)$file['registry_code'])
        && fm_can('fm.transfer.manage', $registry, $user);
}));
$link = null;
if ($file['registry_code'] === 'confidential') {
    $st = db()->prepare("SELECT l.*, o.file_no original_no, e.full_name original_name
                         FROM fm_confidential_links l JOIN fm_files o ON o.id=l.original_file_id
                         JOIN employees e ON e.id=o.employee_id WHERE l.confidential_file_id=?");
    $st->execute([$id]);
    $link = $st->fetch() ?: null;
}

fm_page_start('File ' . $file['file_no'], 'registry_' . $file['registry_code'], $user);
fm_heading($file['file_no'] . ' — ' . $file['full_name'],
    personnel_label($file) . ' · ' . fm_registry_name((string)$file['registry_code'])
        . ' · ' . $docCounts['current'] . ' current document(s) / ' . $docCounts['total'] . ' total',
    (fm_can('fm.office.forward', $file['registry_code'], $user) && $file['status'] === 'in_registry'
        ? '<a class="fm-btn fm-btn-primary" href="/file/office-flow.php?view=forward">Forward to office</a> ' : '')
        . '<a class="fm-btn fm-btn-outline" href="javascript:window.print()">Print record</a>'
);
?>

<div class="fm-two-col">
  <div>
    <section class="fm-card">
      <div class="fm-card-head"><h2>File record</h2><?= fm_status_badge((string)$file['status']) ?></div>
      <div class="fm-card-body">
        <dl class="fm-dl">
          <div><dt>Force number</dt><dd><?= e((string)$file['service_no']) ?></dd></div>
          <div><dt>Rank</dt><dd><?= e((string)$file['rank']) ?></dd></div>
          <div><dt>Full name</dt><dd><?= e((string)$file['full_name']) ?></dd></div>
          <div><dt>Registry</dt><dd><?= e(fm_registry_name((string)$file['registry_code'])) ?></dd></div>
          <div><dt>Home registry</dt><dd><?= e(fm_registry_name((string)$file['home_registry_code'])) ?></dd></div>
          <div><dt>Directorate</dt><dd><?= e((string)($file['directorate'] ?: '—')) ?></dd></div>
          <div><dt>Region</dt><dd><?= e((string)($file['region_name'] ?: '—')) ?></dd></div>
          <div><dt>Station</dt><dd><?= e((string)($file['station_name'] ?: '—')) ?></dd></div>
          <div><dt>Opening date</dt><dd><?= e((string)$file['opened_on']) ?></dd></div>
          <div><dt>Condition</dt><dd><?= e(fm_condition_label((string)$file['file_condition'])) ?></dd></div>
          <div><dt>Custodian</dt><dd><?= e((string)($file['custodian_name'] ?: 'Not assigned')) ?></dd></div>
          <div><dt>Current location</dt><dd><?= e((string)($file['current_location'] ?: '—')) ?></dd></div>
          <div><dt>Home location</dt><dd><?= e((string)($file['home_location'] ?: '—')) ?></dd></div>
          <?php if ($link): ?>
          <div><dt>Original Open file</dt><dd><a href="/file/file.php?id=<?= (int)$link['original_file_id'] ?>"><?= e((string)$link['original_no']) ?></a> — <?= e((string)$link['original_name']) ?></dd></div>
          <div><dt>Confidential authorisation</dt><dd><?= e((string)$link['authorisation_ref']) ?></dd></div>
          <?php endif; ?>
          <?php if ($file['remarks']): ?><div class="wide"><dt>Remarks</dt><dd><?= e((string)$file['remarks']) ?></dd></div><?php endif; ?>
        </dl>
      </div>
    </section>

    <?php if (fm_can('fm.file.edit', $file['registry_code'], $user)
        || fm_can('fm.storage.manage', $file['registry_code'], $user)
        || (fm_can('fm.file.view', $file['registry_code'], $user) && $transferTargets)): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Record actions</h2></div>
      <div class="fm-card-body">
        <div class="fm-form-grid">
        <?php if (fm_can('fm.file.edit', $file['registry_code'], $user)): ?>
          <form method="post" action="/file/file.php?id=<?= $id ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="condition">
            <div class="fm-field"><label for="condition">Physical condition</label>
              <select class="fm-control" name="condition" id="condition">
                <option value="good">Good</option><option value="fair">Fair</option>
                <option value="damaged">Damaged</option><option value="poor">Poor</option>
                <option value="missing">Mark missing</option>
              </select></div>
            <div class="fm-field"><label for="note">Note</label><input class="fm-control" name="note" id="note"></div>
            <div style="margin-top:10px"><button class="fm-btn fm-btn-outline fm-btn-sm" type="submit">Update condition</button></div>
          </form>
        <?php endif; ?>
        <?php if (fm_can('fm.storage.manage', $file['registry_code'], $user)): ?>
          <form method="post" action="/file/file.php?id=<?= $id ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="relocate">
            <div class="fm-field"><label for="box_id">Relocate to box</label>
              <select class="fm-control" name="box_id" id="box_id"><option value="0">Select box…</option>
                <?php foreach ($boxes as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e(fm_address_label($b)) ?></option><?php endforeach; ?>
              </select></div>
            <div style="margin-top:10px"><button class="fm-btn fm-btn-outline fm-btn-sm" type="submit">Relocate</button></div>
          </form>
        <?php endif; ?>
        <?php if ($transferTargets): ?>
          <form method="post" action="/file/file.php?id=<?= $id ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="transfer">
            <div class="fm-field"><label for="to_registry">Transfer to registry</label>
              <select class="fm-control" name="to_registry" id="to_registry">
                <?php foreach ($transferTargets as $registry): ?>
                  <option value="<?= e($registry) ?>"><?= e(fm_registry_name($registry)) ?></option>
                <?php endforeach; ?>
              </select></div>
            <div class="fm-field"><label for="auth_ref">Authorisation reference</label><input class="fm-control" name="auth_ref" id="auth_ref" required></div>
            <div style="margin-top:10px"><button class="fm-btn fm-btn-gold fm-btn-sm" type="submit">Request transfer</button></div>
          </form>
        <?php endif; ?>
        </div>
      </div>
    </section>
    <?php endif; ?>
  </div>

  <div>
    <section class="fm-card">
      <div class="fm-card-head"><h2>QR identification</h2><a href="/file/scan.php?token=<?= e((string)$file['qr_token']) ?>">Verify scan</a></div>
      <div class="fm-card-body" style="text-align:center">
        <div class="fm-qr-box">
          <?= fm_qr_svg('FM:' . (string)$file['qr_token'], 5) ?>
          <div class="fm-qr-meta">Internal token only — contains no personnel data<br><?= e((string)$file['qr_token']) ?></div>
        </div>
        <p style="font-size:11px;color:var(--fm-muted);margin-top:10px">Scanning requires an authenticated File Management account with file-view permission.</p>
      </div>
    </section>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Movements</h2>
        <?php if (fm_can('fm.movement.create', $file['registry_code'], $user)): ?>
          <a class="fm-btn fm-btn-primary fm-btn-sm" href="/file/movements.php?new=1&file_id=<?= $id ?>">New movement</a>
        <?php endif; ?>
      </div>
      <div class="fm-card-body tight">
        <?php if (!$movements): ?><div class="fm-empty">No movement recorded.</div><?php else: ?>
        <div class="fm-table-wrap"><table class="fm-table">
          <thead><tr><th>Reference</th><th>Destination</th><th>Reason</th><th>Dispatch</th><th>Status</th><th></th></tr></thead>
          <tbody><?php foreach ($movements as $m): ?>
            <tr><td><strong><?= e((string)$m['ref']) ?></strong></td>
              <td><?= e((string)$m['destination_label']) ?></td>
              <td><?= e((string)($m['reason_label'] ?: '—')) ?></td>
              <td><?= e((string)$m['dispatch_date']) ?></td>
              <td><?= fm_movement_badge((string)$m['status']) ?></td>
              <td style="white-space:nowrap"><a href="/file/movement.php?id=<?= (int)$m['id'] ?>">Open</a>
                <?php if (!empty($m['reason_label']) && (fm_can('fm.office.action', $file['registry_code'], $user) || fm_can('fm.office.manage', null, $user))): ?>
                  · <a href="/file/office-flow.php?movement=<?= (int)$m['id'] ?>">Office flow</a>
                <?php endif; ?>
              </td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </div>
    </section>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Digital documents</h2>
        <span class="badge badge-slate"><?= (int)$docCounts['current'] ?> current · <?= (int)$docCounts['total'] ?> total</span>
        <?php if (fm_can('fm.document.upload', $file['registry_code'], $user)): ?>
          <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/documents.php?file_id=<?= $id ?>">Manage</a>
        <?php endif; ?>
      </div>
      <div class="fm-card-body tight">
        <?php if (!$documents): ?><div class="fm-empty">No current documents.</div><?php else: ?>
        <table class="fm-mini-table">
          <?php foreach ($documents as $d): ?>
          <tr><td><a href="/file/document.php?action=preview&id=<?= (int)$d['id'] ?>"><?= e((string)$d['title']) ?></a>
              <span class="badge badge-slate">v<?= (int)$d['version'] ?></span>
              <div style="font-size:10px;font-family:monospace;color:var(--fm-muted)"><?= e((string)($d['document_uid'] ?: '—')) ?></div></td>
              <td><?= e((string)($d['category'] ?? '')) ?></td></tr>
          <?php endforeach; ?>
        </table>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="fm-card">
  <div class="fm-card-head"><h2>File history</h2><span class="badge badge-slate">Permanent — never deleted</span></div>
  <div class="fm-card-body">
    <?php if (!$timeline): ?><div class="fm-empty">No events recorded.</div><?php else: ?>
    <ul class="fm-timeline">
      <?php foreach ($timeline as $ev): ?>
        <li><div class="t-when"><?= e((string)($ev['at'] ?: '—')) ?></div>
          <div class="t-title"><?= e(ucwords(str_replace('_', ' ', (string)$ev['type']))) ?>
            <?php if ($ev['ref']): ?> <span class="badge badge-slate"><?= e((string)$ev['ref']) ?></span><?php endif; ?></div>
          <div class="t-detail"><?= e((string)($ev['details'] ?? '')) ?></div></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>

<section class="fm-card">
  <div class="fm-card-head"><h2>Action notifications</h2><span class="badge badge-slate"><?= count($fileNotifications) ?></span></div>
  <div class="fm-card-body">
    <?php if (!$fileNotifications): ?>
      <div class="fm-empty">No notifications have been sent for this file yet.</div>
    <?php else: ?>
      <ul class="fm-notification-list">
        <?php foreach ($fileNotifications as $n): ?>
          <li>
            <div class="n-when"><?= e((string)$n['created_at']) ?></div>
            <div class="n-title"><?= e((string)$n['title']) ?>
              <?php if (empty($n['read_at_user'])): ?><span class="badge badge-blue">new</span><?php endif; ?></div>
            <div class="n-detail"><?= e((string)$n['message']) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
