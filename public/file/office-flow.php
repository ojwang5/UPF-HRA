<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

$user = fm_require_office_access();
$canManage = fm_can('fm.office.manage', null, $user);
$canForward = fm_can('fm.office.forward', null, $user);
$canAction = fm_can('fm.office.action', null, $user);

$view = (string)($_GET['view'] ?? 'inbox');
if (!in_array($view, ['inbox', 'forward', 'bulk', 'setup'], true)) $view = 'inbox';
if ($view === 'setup' && !$canManage) $view = 'inbox';
if (in_array($view, ['forward', 'bulk'], true) && !$canForward && !$canAction) $view = 'inbox';

$notice = '';
$error = '';
$movementId = (int)($_GET['movement'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $result = ['ok' => false, 'error' => 'Unknown office action.'];

    if ($action === 'save_reason' && $canManage) {
        $result = fm_office_flow_save_reason($_POST, $user);
        if (!empty($result['ok'])) {
            fm_redirect('/file/office-flow.php?view=setup&tab=reasons', 'Movement reason saved.');
        }
    } elseif ($action === 'toggle_reason' && $canManage) {
        $result = fm_office_flow_toggle_reason((int)($_POST['id'] ?? 0), $user);
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?view=setup&tab=reasons', 'Reason status changed.');
    } elseif ($action === 'save_office' && $canManage) {
        $result = fm_office_flow_save_office($_POST, $user);
        if (!empty($result['ok'])) {
            fm_redirect('/file/office-flow.php?view=setup&tab=offices', 'Destination office saved.');
        }
    } elseif ($action === 'office_users' && $canManage) {
        $result = fm_office_flow_set_users(
            (int)($_POST['office_id'] ?? 0),
            (array)($_POST['user_id'] ?? []),
            $user
        );
        if (!empty($result['ok'])) {
            fm_redirect('/file/office-flow.php?view=setup&tab=users', 'Office action users saved.');
        }
    } elseif ($action === 'start' && $canForward) {
        $result = fm_office_flow_start($_POST, $user);
        if (!empty($result['ok'])) {
            fm_redirect('/file/movement.php?id=' . (int)$result['id'],
                'File forwarded to ' . fm_office_flow_office((int)($_POST['office_id'] ?? 0))['name'] . ' under reference ' . $result['ref'] . '.');
        }
    } elseif ($action === 'bulk_start' && $canForward) {
        $result = fm_office_flow_bulk_start($_POST, $user);
        if (!empty($result['ok'])) {
            $message = (int)$result['forwarded'] . ' file(s) forwarded for action.';
            if (!empty($result['errors'])) $message .= ' ' . count($result['errors']) . ' file(s) could not be processed.';
            fm_redirect('/file/office-flow.php?view=bulk', $message);
        }
    } elseif ($action === 'bulk_action' && $canAction) {
        $result = fm_office_flow_bulk_action($_POST, $user);
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?view=bulk',
            (int)$result['updated'] . ' movement(s) updated.');
    } elseif ($action === 'bulk_forward' && $canForward) {
        $result = fm_office_flow_bulk_forward($_POST, $user);
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?view=bulk',
            (int)$result['forwarded'] . ' movement(s) forwarded to the next office.');
    } elseif ($action === 'action') {
        $result = fm_office_flow_record_action(
            $movementId,
            (string)($_POST['status'] ?? 'unactioned'),
            trim((string)($_POST['notes'] ?? '')),
            $user
        );
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?movement=' . $movementId, 'Office action status recorded.');
    } elseif ($action === 'forward_on') {
        $result = fm_office_flow_forward_on($movementId, $_POST, $user);
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?movement=' . $movementId, 'File forwarded to the next office.');
    } elseif ($action === 'return') {
        $result = fm_office_flow_return($movementId, $_POST, $user);
        if (!empty($result['ok'])) fm_redirect('/file/office-flow.php?movement=' . $movementId, 'File returned to the home registry.');
    }

    $error = (string)($result['error'] ?? 'The office action could not be completed.');
}

$reasons = fm_office_flow_reasons(db(), !$canManage);
$offices = fm_office_flow_offices(db(), !$canManage);
$activeReasons = fm_office_flow_reasons(db(), true);
$activeOffices = fm_office_flow_offices(db(), true);
$directorates = db()->query('SELECT id, name FROM directorates ORDER BY name')->fetchAll();
$allUsers = db()->query('SELECT id, username, full_name, role FROM users ORDER BY full_name, username LIMIT 1000')->fetchAll();
$officeUsers = [];
foreach (db()->query('SELECT office_id, user_id FROM fm_office_users')->fetchAll() as $ou) {
    $officeUsers[(int)$ou['office_id']][] = (int)$ou['user_id'];
}

$movement = null;
$chain = [];
$current = null;
$file = null;
if ($movementId > 0) {
    $movement = fm_get_movement($movementId);
    if (!$movement) { http_response_code(404); exit('Office movement not found.'); }
    $current = fm_office_flow_current($movementId);
    $registry = (string)$movement['file_registry'];
    $mayView = $canManage
        || fm_can('fm.file.view', $registry, $user)
        || ($current && fm_office_flow_is_member((int)$current['to_office_id'], (int)$user['id']));
    if (!$mayView) { http_response_code(403); exit('Access denied: this file is held by another office.'); }

    $file = fm_get_file((int)$movement['file_id']);
    $st = db()->prepare("SELECT a.*, fo.name AS from_name, o.name AS to_name,
                                fw.full_name AS forwarded_by_name, ac.full_name AS actioned_by_name
                         FROM fm_movement_office_actions a
                         LEFT JOIN fm_destination_offices fo ON fo.id=a.from_office_id
                         LEFT JOIN fm_destination_offices o ON o.id=a.to_office_id
                         LEFT JOIN users fw ON fw.id=a.forwarded_by
                         LEFT JOIN users ac ON ac.id=a.actioned_by
                         WHERE a.movement_id=? ORDER BY a.id");
    $st->execute([$movementId]);
    $chain = $st->fetchAll();
    $st->closeCursor();
}

$active = fm_office_flow_active($user, $canManage);
$files = in_array($view, ['forward', 'bulk'], true)
    ? fm_files_query(['status' => 'in_registry', 'limit' => 500], $user)
    : [];
$tab = (string)($_GET['tab'] ?? 'reasons');
if (!in_array($tab, ['reasons', 'offices', 'users'], true)) $tab = 'reasons';
$editReason = null;
$editOffice = null;
if ($view === 'setup' && $tab === 'reasons') {
    $editId = (int)($_GET['edit_reason'] ?? 0);
    foreach ($reasons as $r) if ((int)$r['id'] === $editId) $editReason = $r;
}
if ($view === 'setup' && $tab === 'offices') {
    $editId = (int)($_GET['edit_office'] ?? 0);
    foreach ($offices as $o) if ((int)$o['id'] === $editId) $editOffice = $o;
}

fm_page_start('Office File Flow', $view === 'setup' ? 'office_setup' : 'office_flow', $user);
fm_heading(
    $movement ? 'Office movement ' . $movement['ref'] : 'Office File Flow',
    $movement
        ? 'Registry reason: ' . (string)($movement['reason_label'] ?: 'Not recorded') . ' · Current location: ' . (string)($file['current_location'] ?: 'Unknown')
        : 'Registry-recorded reasons, destination offices and the live office-to-office handover chain.',
    ($canForward && !$movement ? '<a class="fm-btn fm-btn-primary" href="/file/office-flow.php?view=forward">Forward a file</a> <a class="fm-btn fm-btn-outline" href="/file/office-flow.php?view=bulk">Bulk forward</a> ' : '')
        . ($canManage ? '<a class="fm-btn fm-btn-outline" href="/file/office-flow.php?view=setup">Office setup</a>' : '')
);
?>

<?php if ($notice !== ''): ?><div class="fm-alert fm-alert-success"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="fm-alert fm-alert-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($movement): ?>
  <div style="margin-bottom:14px"><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php">← All office movements</a></div>

  <div class="fm-stat-grid">
    <?php fm_stat_card('File', e((string)$movement['file_no']), 'navy', '/file/file.php?id=' . (int)$movement['file_id']); ?>
    <?php fm_stat_card('Reason', e((string)($movement['reason_label'] ?: '—'))); ?>
    <?php fm_stat_card('Current office', e((string)($current['to_name'] ?? $movement['destination_label'])), 'blue'); ?>
    <?php fm_stat_card('Action status', e(fm_office_status_label((string)($movement['office_action_status'] ?: 'unactioned'))), 'amber'); ?>
  </div>

  <div class="fm-two-col">
    <section class="fm-card">
      <div class="fm-card-head"><h2>Handover chain</h2><span class="badge badge-slate"><?= count($chain) ?></span></div>
      <div class="fm-card-body tight">
        <?php if (!$chain): ?><div class="fm-empty">No office handover has been recorded.</div><?php else: ?>
        <table class="fm-table">
          <thead><tr><th>#</th><th>From</th><th>To</th><th>Status / notes</th><th>Recorded</th></tr></thead>
          <tbody><?php foreach ($chain as $i => $a): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e((string)($a['from_name'] ?: 'Registry')) ?></td>
              <td><strong><?= e((string)$a['to_name']) ?></strong></td>
              <td><span class="badge badge-slate"><?= e(fm_office_status_label((string)$a['status'])) ?></span>
                  <?php if (trim((string)$a['notes']) !== ''): ?><div style="font-size:11px;color:var(--fm-muted)"><?= e((string)$a['notes']) ?></div><?php endif; ?></td>
              <td style="font-size:11px"><?= e((string)$a['forwarded_at']) ?>
                  <?php if (!empty($a['actioned_at'])): ?><div>Actioned: <?= e((string)$a['actioned_at']) ?></div><?php endif; ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table>
        <?php endif; ?>
      </div>
    </section>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Office actions</h2></div>
      <div class="fm-card-body">
        <?php
        $currentOfficeId = $current ? (int)$current['to_office_id'] : 0;
        $recordAllowed = $canAction && ($canManage || ($current && fm_office_flow_is_member($currentOfficeId, (int)$user['id'])));
        $forwardAllowed = $canForward && ($canManage || ($current && fm_office_flow_is_member($currentOfficeId, (int)$user['id'], 'can_forward')));
        $returnAllowed = $canManage || fm_can('fm.movement.return', (string)$movement['file_registry'], $user);
        ?>
        <?php if (!$current): ?><div class="fm-empty">This movement has already been returned to the registry.</div><?php endif; ?>

        <?php if ($recordAllowed): ?>
        <form method="post" action="/file/office-flow.php?movement=<?= $movementId ?>" class="fm-stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="action">
          <div class="fm-field"><label>Action status</label>
            <select class="fm-control" name="status">
              <option value="unactioned" <?= ($current['status'] ?? '') === 'unactioned' ? 'selected' : '' ?>>Unactioned</option>
              <option value="actioned" <?= ($current['status'] ?? '') === 'actioned' ? 'selected' : '' ?>>Actioned</option>
              <option value="optional" <?= ($current['status'] ?? '') === 'optional' ? 'selected' : '' ?>>Optional — no action</option>
            </select></div>
          <div class="fm-field"><label>Action notes</label>
            <textarea class="fm-control" name="notes" rows="3"><?= e((string)($current['notes'] ?? '')) ?></textarea></div>
          <button class="fm-btn fm-btn-primary" type="submit">Record status</button>
        </form>
        <?php endif; ?>

        <?php if ($forwardAllowed): ?>
        <form method="post" action="/file/office-flow.php?movement=<?= $movementId ?>" class="fm-stack" style="margin-top:16px">
          <?= csrf_field() ?><input type="hidden" name="action" value="forward_on">
          <div class="fm-field"><label>Forward to office</label>
            <select class="fm-control" name="office_id" required>
              <option value="0">— Select office —</option>
              <?php foreach ($activeOffices as $o): if ((int)$o['id'] === $currentOfficeId) continue; ?>
                <option value="<?= (int)$o['id'] ?>"><?= e((string)$o['name']) ?> <?= !empty($o['directorate_name']) ? '(' . e((string)$o['directorate_name']) . ')' : '' ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fm-field"><label>Status on leaving this office</label>
            <select class="fm-control" name="status">
              <option value="actioned">Actioned</option>
              <option value="unactioned">Unactioned</option>
              <option value="optional">Optional — no action</option>
            </select></div>
          <div class="fm-field"><label>Handover notes</label><textarea class="fm-control" name="notes" rows="2"></textarea></div>
          <div class="fm-field"><label>Next office status</label>
            <select class="fm-control" name="next_status">
              <option value="unactioned">Unactioned</option>
              <option value="optional">Optional — no action</option>
            </select></div>
          <div class="fm-field"><label>Expected return date</label>
            <input class="fm-control" type="date" name="expected_return_date" value="<?= e((string)$movement['expected_return_date']) ?>"></div>
          <button class="fm-btn fm-btn-navy" type="submit">Forward to office</button>
        </form>
        <?php endif; ?>

        <?php if ($returnAllowed && in_array((string)$movement['status'], ['dispatched', 'acknowledged'], true)): ?>
        <form method="post" action="/file/office-flow.php?movement=<?= $movementId ?>" class="fm-stack" style="margin-top:16px">
          <?= csrf_field() ?><input type="hidden" name="action" value="return">
          <div class="fm-field"><label>Return date</label>
            <input class="fm-control" type="date" name="actual_return_date" value="<?= e(date('Y-m-d')) ?>" required></div>
          <div class="fm-field"><label>File condition on return</label>
            <select class="fm-control" name="return_condition">
              <option value="good">Good</option><option value="fair">Fair</option>
              <option value="damaged">Damaged</option><option value="poor">Poor</option>
            </select></div>
          <div class="fm-field"><label>Return remarks</label><textarea class="fm-control" name="return_remarks" rows="2"></textarea></div>
          <button class="fm-btn fm-btn-outline" type="submit">Confirm return to registry</button>
        </form>
        <?php endif; ?>
      </div>
    </section>
  </div>

<?php elseif ($view === 'forward'): ?>
  <section class="fm-card">
    <div class="fm-card-head"><h2>Forward a registry-held file</h2></div>
    <div class="fm-card-body">
      <form method="post" action="/file/office-flow.php?view=forward" class="fm-form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="start">
        <div class="fm-field wide"><label>File *</label>
          <select class="fm-control" name="file_id" required>
            <option value="0">— Select file —</option>
            <?php foreach ($files as $f): ?>
              <option value="<?= (int)$f['id'] ?>"><?= e($f['file_no'] . ' — ' . $f['rank'] . ' ' . $f['full_name'] . ' (' . fm_registry_name((string)$f['registry_code']) . ')') ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="fm-field"><label>Movement reason *</label>
          <select class="fm-control" name="reason_id" required>
            <option value="0">— Select reason —</option>
            <?php foreach ($activeReasons as $r): ?>
              <option value="<?= (int)$r['id'] ?>"><?= e((string)$r['label']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="fm-field"><label>Destination office *</label>
          <select class="fm-control" name="office_id" required>
            <option value="0">— Select office —</option>
            <?php foreach ($activeOffices as $o): ?>
              <option value="<?= (int)$o['id'] ?>"><?= e((string)$o['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="fm-field"><label>Expected return date *</label>
          <input class="fm-control" type="date" name="expected_return_date" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required></div>
        <div class="fm-field"><label>Initial action status</label>
          <select class="fm-control" name="status">
            <option value="unactioned">Unactioned</option>
            <option value="optional">Optional — no action</option>
            <option value="actioned">Actioned</option>
          </select></div>
        <div class="fm-field wide"><label>Registry notes</label>
          <textarea class="fm-control" name="notes" rows="3" placeholder="Record any instruction for the receiving office"></textarea></div>
        <div class="fm-field wide" style="justify-content:flex-end">
          <button class="fm-btn fm-btn-primary" type="submit">Record reason and forward file</button></div>
      </form>
    </div>
  </section>

<?php elseif ($view === 'bulk'): ?>
  <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
    <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php">All office movements</a>
    <a class="fm-btn fm-btn-navy fm-btn-sm" href="/file/office-flow.php?view=bulk">Bulk processing</a>
  </div>

  <div class="fm-two-col">
    <?php if ($canForward): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Forward many registry files</h2><span class="badge badge-slate"><?= count($files) ?> eligible</span></div>
      <div class="fm-card-body">
        <form method="post" action="/file/office-flow.php?view=bulk" class="fm-stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="bulk_start">
          <div class="fm-field"><label>Registry-held files *</label>
            <select class="fm-control" name="file_ids[]" multiple size="8" required>
              <?php foreach ($files as $f): ?>
                <option value="<?= (int)$f['id'] ?>"><?= e($f['file_no'].' — '.$f['rank'].' '.$f['full_name']) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fm-form-grid">
            <div class="fm-field"><label>Movement reason *</label>
              <select class="fm-control" name="reason_id" required>
                <option value="0">— Select reason —</option>
                <?php foreach ($activeReasons as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e((string)$r['label']) ?></option><?php endforeach; ?>
              </select></div>
            <div class="fm-field"><label>Destination office *</label>
              <select class="fm-control" name="office_id" required>
                <option value="0">— Select office —</option>
                <?php foreach ($activeOffices as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e((string)$o['name']) ?></option><?php endforeach; ?>
              </select></div>
            <div class="fm-field"><label>Expected return date *</label><input class="fm-control" type="date" name="expected_return_date" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required></div>
            <div class="fm-field"><label>Initial status</label>
              <select class="fm-control" name="status"><option value="unactioned">Unactioned</option><option value="actioned">Actioned</option><option value="optional">Optional — no action</option></select></div>
          </div>
          <div class="fm-field"><label>Common notes</label><textarea class="fm-control" name="notes" rows="3"></textarea></div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Forward selected files</button></div>
        </form>
      </div>
    </section>
    <?php endif; ?>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Bulk office processing</h2><span class="badge badge-slate"><?= count($active) ?> movements</span></div>
      <div class="fm-card-body">
        <?php if (!$active): ?>
          <div class="fm-empty">No movements are currently with an office.</div>
        <?php else: ?>
        <form method="post" action="/file/office-flow.php?view=bulk" class="fm-stack">
          <?= csrf_field() ?>
          <div class="fm-field"><label>Movements *</label>
            <select class="fm-control" name="movement_ids[]" multiple size="8" required>
              <?php foreach ($active as $a): ?>
                <option value="<?= (int)$a['movement_id'] ?>"><?= e($a['ref'].' — '.$a['file_no'].' — '.$a['office_name']) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fm-field"><label>Action status</label>
            <select class="fm-control" name="status"><option value="unactioned">Unactioned</option><option value="actioned">Actioned</option><option value="optional">Optional — no action</option></select></div>
          <div class="fm-field"><label>Notes</label><textarea class="fm-control" name="notes" rows="3"></textarea></div>
          <input type="hidden" name="action" value="bulk_action">
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit" <?= !$canAction?'disabled':'' ?>>Record status for selected</button></div>
        </form>

        <?php if ($canForward): ?>
        <form method="post" action="/file/office-flow.php?view=bulk" class="fm-stack" style="border-top:1px solid var(--fm-line);margin-top:18px;padding-top:18px">
          <?= csrf_field() ?><input type="hidden" name="action" value="bulk_forward">
          <div class="fm-field"><label>Movements to forward *</label>
            <select class="fm-control" name="movement_ids[]" multiple size="6" required>
              <?php foreach ($active as $a): ?><option value="<?= (int)$a['movement_id'] ?>"><?= e($a['ref'].' — '.$a['file_no'].' — '.$a['office_name']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="fm-form-grid">
            <div class="fm-field"><label>Next office *</label>
              <select class="fm-control" name="office_id" required><option value="0">— Select office —</option><?php foreach ($activeOffices as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e((string)$o['name']) ?></option><?php endforeach; ?></select></div>
            <div class="fm-field"><label>Status when leaving</label><select class="fm-control" name="status"><option value="actioned">Actioned</option><option value="unactioned">Unactioned</option><option value="optional">Optional — no action</option></select></div>
            <div class="fm-field"><label>Next office status</label><select class="fm-control" name="next_status"><option value="unactioned">Unactioned</option><option value="optional">Optional — no action</option></select></div>
            <div class="fm-field"><label>Expected return date</label><input class="fm-control" type="date" name="expected_return_date" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>"></div>
          </div>
          <div class="fm-field"><label>Handover notes</label><textarea class="fm-control" name="notes" rows="2"></textarea></div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-navy" type="submit">Forward selected to office</button></div>
        </form>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>

<?php elseif ($view === 'setup'): ?>
  <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
    <a class="fm-btn <?= $tab === 'reasons' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=setup&tab=reasons">1 · Movement reasons</a>
    <a class="fm-btn <?= $tab === 'offices' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=setup&tab=offices">2 · Destination offices</a>
    <a class="fm-btn <?= $tab === 'users' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=setup&tab=users">3 · Office users</a>
  </div>

  <?php if ($tab === 'reasons'): ?>
  <div class="fm-two-col">
    <section class="fm-card">
      <div class="fm-card-head"><h2><?= $editReason ? 'Edit movement reason' : 'Register movement reason' ?></h2></div>
      <div class="fm-card-body">
        <form method="post" action="/file/office-flow.php?view=setup&tab=reasons" class="fm-stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_reason">
          <input type="hidden" name="id" value="<?= (int)($editReason['id'] ?? 0) ?>">
          <div class="fm-field"><label>Code</label><input class="fm-control" name="code" value="<?= e((string)($editReason['code'] ?? '')) ?>" placeholder="e.g. loan_application" required></div>
          <div class="fm-field"><label>Label</label><input class="fm-control" name="label" value="<?= e((string)($editReason['label'] ?? '')) ?>" required></div>
          <div class="fm-field"><label>Description</label><textarea class="fm-control" name="description" rows="2"><?= e((string)($editReason['description'] ?? '')) ?></textarea></div>
          <div class="fm-field"><label>Sort order</label><input class="fm-control" type="number" name="sort_order" value="<?= (int)($editReason['sort_order'] ?? 0) ?>"></div>
          <label class="fm-check"><input type="checkbox" name="requires_action" value="1" <?= !$editReason || $editReason['requires_action'] ? 'checked' : '' ?>> Requires action by default</label>
          <label class="fm-check"><input type="checkbox" name="active" value="1" <?= !$editReason || $editReason['active'] ? 'checked' : '' ?>> Active</label>
          <div class="fm-form-actions">
            <button class="fm-btn fm-btn-primary" type="submit">Save reason</button>
            <?php if ($editReason): ?><a class="fm-btn fm-btn-outline" href="/file/office-flow.php?view=setup&tab=reasons">Cancel edit</a><?php endif; ?>
          </div>
        </form>
      </div>
    </section>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Registered reasons</h2><span class="badge badge-slate"><?= count($reasons) ?></span></div>
      <div class="fm-card-body tight">
        <table class="fm-table"><thead><tr><th>Reason</th><th>Code</th><th>Action</th><th></th></tr></thead><tbody>
        <?php foreach ($reasons as $r): ?>
          <tr><td><strong><?= e((string)$r['label']) ?></strong><div style="font-size:11px;color:var(--fm-muted)"><?= e((string)($r['description'] ?? '')) ?></div></td>
              <td style="font-family:monospace;font-size:11px"><?= e((string)$r['code']) ?></td>
              <td><?= $r['requires_action'] ? '<span class="badge badge-amber">Action</span>' : '<span class="badge badge-slate">No action</span>' ?>
                  <?= $r['active'] ? '' : '<span class="badge badge-red">Inactive</span>' ?></td>
              <td style="white-space:nowrap">
                <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php?view=setup&tab=reasons&edit_reason=<?= (int)$r['id'] ?>">Edit</a>
                <form method="post" action="/file/office-flow.php?view=setup&tab=reasons" style="display:inline">
                  <?= csrf_field() ?><input type="hidden" name="action" value="toggle_reason"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="fm-btn fm-btn-outline fm-btn-sm" type="submit"><?= $r['active'] ? 'Deactivate' : 'Activate' ?></button>
                </form>
              </td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div>
    </section>
  </div>
  <?php endif; ?>

  <?php if ($tab === 'offices'): ?>
  <div class="fm-two-col">
    <section class="fm-card">
      <div class="fm-card-head"><h2><?= $editOffice ? 'Edit destination office' : 'Register destination office' ?></h2></div>
      <div class="fm-card-body">
        <form method="post" action="/file/office-flow.php?view=setup&tab=offices" class="fm-form-grid">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_office">
          <input type="hidden" name="id" value="<?= (int)($editOffice['id'] ?? 0) ?>">
          <div class="fm-field"><label>Office code *</label><input class="fm-control" name="code" value="<?= e((string)($editOffice['code'] ?? '')) ?>" required></div>
          <div class="fm-field"><label>Office name *</label><input class="fm-control" name="name" value="<?= e((string)($editOffice['name'] ?? '')) ?>" required></div>
          <div class="fm-field"><label>Directorate</label>
            <select class="fm-control" name="directorate_id">
              <option value="0">— None —</option>
              <?php foreach ($directorates as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= (int)($editOffice['directorate_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>><?= e((string)$d['name']) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fm-field"><label>Directorate label</label><input class="fm-control" name="directorate_name" value="<?= e((string)($editOffice['directorate_name'] ?? '')) ?>" placeholder="e.g. Human Resource"></div>
          <div class="fm-field"><label>Contact person</label><input class="fm-control" name="contact_person" value="<?= e((string)($editOffice['contact_person'] ?? '')) ?>"></div>
          <div class="fm-field"><label>Phone</label><input class="fm-control" name="phone" value="<?= e((string)($editOffice['phone'] ?? '')) ?>"></div>
          <div class="fm-field wide"><label>Email</label><input class="fm-control" type="email" name="email" value="<?= e((string)($editOffice['email'] ?? '')) ?>"></div>
          <label class="fm-check"><input type="checkbox" name="active" value="1" <?= !$editOffice || $editOffice['active'] ? 'checked' : '' ?>> Active</label>
          <div class="fm-field wide" style="justify-content:flex-end">
            <button class="fm-btn fm-btn-primary" type="submit">Save office</button>
            <?php if ($editOffice): ?><a class="fm-btn fm-btn-outline" href="/file/office-flow.php?view=setup&tab=offices">Cancel edit</a><?php endif; ?>
          </div>
        </form>
      </div>
    </section>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Registered offices</h2><span class="badge badge-slate"><?= count($offices) ?></span></div>
      <div class="fm-card-body tight">
        <table class="fm-table"><thead><tr><th>Office</th><th>Directorate</th><th>Contact</th><th></th></tr></thead><tbody>
        <?php foreach ($offices as $o): ?>
          <tr><td><strong><?= e((string)$o['name']) ?></strong><div style="font-family:monospace;font-size:10px"><?= e((string)$o['code']) ?></div></td>
              <td><?= e((string)($o['directorate_name'] ?: $o['linked_directorate'] ?: '—')) ?></td>
              <td style="font-size:11px"><?= e((string)($o['contact_person'] ?: '—')) ?><?= !empty($o['email']) ? '<br>' . e((string)$o['email']) : '' ?></td>
              <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php?view=setup&tab=offices&edit_office=<?= (int)$o['id'] ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div>
    </section>
  </div>
  <?php endif; ?>

  <?php if ($tab === 'users'): ?>
  <section class="fm-card">
    <div class="fm-card-head"><h2>Assign users to an office</h2></div>
    <div class="fm-card-body">
      <form method="post" action="/file/office-flow.php?view=setup&tab=users" class="fm-form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="office_users">
        <div class="fm-field"><label>Office *</label>
          <select class="fm-control" name="office_id" required>
            <?php foreach ($offices as $o): ?>
              <option value="<?= (int)$o['id'] ?>"><?= e((string)$o['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="fm-field wide"><label>Users who may action and forward files</label>
          <select class="fm-control" name="user_id[]" multiple size="10">
            <?php foreach ($allUsers as $u): ?>
              <option value="<?= (int)$u['id'] ?>"><?= e($u['full_name'] . ' (' . $u['username'] . ')') ?></option>
            <?php endforeach; ?>
          </select>
          <small style="color:var(--fm-muted)">Hold Ctrl/Cmd to select more than one user. Replacing the list removes previous office assignments.</small></div>
        <div class="fm-field wide" style="justify-content:flex-end"><button class="fm-btn fm-btn-primary" type="submit">Save office users</button></div>
      </form>
    </div>
  </section>
  <section class="fm-card">
    <div class="fm-card-head"><h2>Current assignments</h2></div>
    <div class="fm-card-body tight">
      <table class="fm-table"><thead><tr><th>Office</th><th>Users</th></tr></thead><tbody>
      <?php foreach ($offices as $o): ?>
        <?php
        $names = [];
        foreach ($officeUsers[(int)$o['id']] ?? [] as $uid) {
            foreach ($allUsers as $u) if ((int)$u['id'] === $uid) $names[] = $u['full_name'];
        }
        ?>
        <tr><td><strong><?= e((string)$o['name']) ?></strong></td><td><?= $names ? e(implode(', ', $names)) : '<span style="color:var(--fm-muted)">No users assigned — notifications fall back to registry in-charge</span>' ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    </div>
  </section>
  <?php endif; ?>

<?php else: ?>
  <div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
    <a class="fm-btn <?= $view === 'inbox' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php">Files with offices</a>
    <?php if ($canForward): ?><a class="fm-btn <?= $view === 'forward' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=forward">Forward a file</a><?php endif; ?>
    <?php if ($canForward || $canAction): ?><a class="fm-btn <?= $view === 'bulk' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=bulk">Bulk processing</a><?php endif; ?>
    <?php if ($canManage): ?><a class="fm-btn <?= $view === 'setup' ? 'fm-btn-navy' : 'fm-btn-outline' ?> fm-btn-sm" href="/file/office-flow.php?view=setup">Office setup</a><?php endif; ?>
  </div>

  <div class="fm-card" style="margin-bottom:14px">
    <div class="fm-card-body" style="display:flex;align-items:center;gap:12px">
      <span title="Office flow information" aria-label="Office flow information"
            style="display:inline-grid;place-items:center;width:38px;height:38px;border-radius:50%;background:#e8f0ff;color:#143b73;font-weight:800">i</span>
      <div>
        <strong><?= count($active) ?> file(s) outside the registry</strong>
        <div style="font-size:12px;color:var(--fm-muted)">
          <?= count($activeReasons) ?> registered movement reasons · <?= count($activeOffices) ?> registered destination offices
        </div>
      </div>
      <?php if ($canManage): ?><a class="fm-btn fm-btn-outline fm-btn-sm" style="margin-left:auto" href="/file/office-flow.php?view=setup" title="View movement reasons and destination offices">Office setup</a><?php endif; ?>
    </div>
  </div>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Exact file locations</h2><span class="badge badge-slate"><?= count($active) ?></span></div>
    <div class="fm-card-body tight">
      <?php if (!$active): ?><div class="fm-empty"><strong>No files are with an office</strong>Registry-forwarded files will appear here until they return.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>Reference</th><th>File / officer</th><th>Reason</th><th>Current office</th><th>Status</th><th>Expected return</th><th></th></tr></thead>
        <tbody><?php foreach ($active as $a): ?>
          <tr>
            <td><strong><?= e((string)$a['ref']) ?></strong></td>
            <td><?= e((string)$a['file_no']) ?><div style="font-size:11px;color:var(--fm-muted)"><?= e((string)$a['full_name']) ?></div></td>
            <td><?= e((string)($a['reason_name'] ?: '—')) ?></td>
            <td><?= e((string)$a['office_name']) ?><?php if (!empty($a['from_office_name'])): ?><div style="font-size:10px;color:var(--fm-muted)">from <?= e((string)$a['from_office_name']) ?></div><?php endif; ?></td>
            <td><span class="badge badge-slate"><?= e(fm_office_status_label((string)($a['status'] ?: 'unactioned'))) ?></span></td>
            <td><?= e((string)$a['expected_return_date']) ?></td>
            <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php?movement=<?= (int)$a['movement_id'] ?>">Open</a></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<?php fm_page_end(); ?>
