<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.inventory.view');
$registries = array_values(array_intersect(FM_REGISTRY_CODES, fm_user_registries($user)));
$canVerify = false;
foreach ($registries as $registry) {
    if (fm_can('fm.inventory.verify', $registry, $user)) {
        $canVerify = true;
        break;
    }
}

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create_session' && $canVerify) {
        $registry = fm_normalize_registry((string)($_POST['registry_code'] ?? ''));
        $roomId = (int)($_POST['room_id'] ?? 0);
        $roomValid = true;
        if ($roomId > 0) {
            $roomStmt = db()->prepare('SELECT 1 FROM fm_storage_rooms WHERE id=? AND registry_code=?');
            $roomStmt->execute([$roomId, $registry]);
            $roomValid = (bool)$roomStmt->fetchColumn();
        }
        if (!in_array($registry, $registries, true) || !fm_can('fm.inventory.verify', $registry, $user)) {
            $notice = 'Select an authorised registry.';
        } elseif (!$roomValid) {
            $notice = 'Could not open session: select a room in the selected registry.';
        } else {
            $ref = fm_generate_ref('FM/INV');
            db()->prepare("INSERT INTO fm_inventory_sessions (ref,registry_code,room_id,started_by,started_at,notes)
                           VALUES (?,?,?,?,NOW(),?)")
                ->execute([$ref, $registry, $roomId ?: null,
                           (int)$user['id'], trim((string)($_POST['notes'] ?? '')) ?: null]);
            fm_audit('Inventory session opened', 'inventory', 0, $ref, fm_registry_name($registry));
            fm_redirect('/file/inventory.php?session=' . (int)db()->lastInsertId(), 'Verification session ' . $ref . ' opened.');
        }
    } elseif ($action === 'add_file' && $canVerify) {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $fileId = (int)($_POST['file_id'] ?? 0);
        $boxId = (int)($_POST['box_id'] ?? 0);
        $sessionStmt = db()->prepare("SELECT registry_code,status FROM fm_inventory_sessions WHERE id=?");
        $sessionStmt->execute([$sessionId]);
        $session = $sessionStmt->fetch();
        $fileStmt = db()->prepare('SELECT registry_code FROM fm_files WHERE id=?');
        $fileStmt->execute([$fileId]);
        $fileRegistry = $fileStmt->fetchColumn();
        $box = $boxId > 0 ? fm_box_address($boxId) : [];
        if (!$session || $session['status'] !== 'open'
            || !in_array($session['registry_code'], $registries, true)
            || !fm_can('fm.inventory.verify', (string)$session['registry_code'], $user)
            || !$fileRegistry || $fileRegistry !== $session['registry_code']
            || ($boxId > 0 && (!$box || $box['registry_code'] !== $session['registry_code']))) {
            $notice = 'Could not add file: session, file and box must belong to an authorised registry.';
        } else {
            try {
                db()->prepare("INSERT INTO fm_inventory_verification_items (session_id,file_id,expected_box_id,verified_by,verified_at)
                               VALUES (?,?,?,?,NOW())")
                    ->execute([$sessionId, $fileId, $boxId ?: null, (int)$user['id']]);
                $notice = 'File added to the verification list.';
            } catch (\PDOException $e) {
                $notice = str_contains($e->getMessage(), 'uq_fm_verification_item') ? 'That file is already in this session.' : 'Could not add the file.';
            }
        }
    } elseif ($action === 'verify_item' && $canVerify) {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $found = isset($_POST['found']) ? 1 : 0;
        $foundBox = (int)($_POST['found_box_id'] ?? 0) ?: null;
        $condition = (string)($_POST['file_condition'] ?? 'good');
        $st = db()->prepare("SELECT v.*, f.registry_code, s.registry_code AS session_registry, s.status AS session_status
                             FROM fm_inventory_verification_items v
                             JOIN fm_inventory_sessions s ON s.id=v.session_id
                             JOIN fm_files f ON f.id=v.file_id WHERE v.id=?");
        $st->execute([$itemId]);
        $item = $st->fetch();
        $foundBoxAddress = $foundBox ? fm_box_address($foundBox) : [];
        if ($item
            && $item['session_status'] === 'open'
            && $item['registry_code'] === $item['session_registry']
            && in_array($item['session_registry'], $registries, true)
            && fm_can('fm.inventory.verify', (string)$item['session_registry'], $user)
            && in_array($condition, ['good','fair','damaged','poor'], true)
            && (!$foundBox || ($foundBoxAddress && $foundBoxAddress['registry_code'] === $item['session_registry']))) {
            db()->prepare("UPDATE fm_inventory_verification_items SET found=?,found_box_id=?,file_condition=?,
                           notes=?,verified_by=?,verified_at=NOW() WHERE id=?")
                ->execute([$found, $foundBox, $condition, trim((string)($_POST['note'] ?? '')) ?: null,
                           (int)$user['id'], $itemId]);
            if ($found) {
                db()->prepare("UPDATE fm_file_inventory SET last_verified_at=NOW(), last_verified_by=? WHERE file_id=?")
                    ->execute([(int)$user['id'], (int)$item['file_id']]);
                if ($foundBox) fm_assign_storage((int)$item['file_id'], $foundBox, false);
                if ($condition !== 'good') fm_set_file_condition((int)$item['file_id'], $condition,
                    'Inventory verification session ' . (string)($item['session_id'] ?? ''), $user);
            } else {
                fm_set_file_condition((int)$item['file_id'], 'missing',
                    'Not found during physical inventory verification', $user);
            }
            fm_file_event((int)$item['file_id'], 'inventory_verified',
                          'Physical inventory session ' . (string)($item['session_id'] ?? '')
                          . ' — ' . ($found ? 'found' : 'not found'));
            fm_audit('Inventory item verified', 'inventory', $itemId, 'File #' . (int)$item['file_id'],
                     $found ? 'Found' : 'Not found');
            $notice = $found ? 'File recorded as found.' : 'File recorded as missing and flagged.';
        } else {
            $notice = 'Could not record verification: check registry access, session status, box and condition.';
        }
    } elseif ($action === 'complete_session' && $canVerify) {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $sessionStmt = db()->prepare('SELECT registry_code FROM fm_inventory_sessions WHERE id=? AND status=\'open\'');
        $sessionStmt->execute([$sessionId]);
        $sessionRegistry = $sessionStmt->fetchColumn();
        if ($sessionRegistry && in_array($sessionRegistry, $registries, true)
            && fm_can('fm.inventory.verify', (string)$sessionRegistry, $user)) {
            db()->prepare("UPDATE fm_inventory_sessions SET status='completed', completed_at=NOW()
                           WHERE id=? AND status='open' AND registry_code=?")
                ->execute([$sessionId, $sessionRegistry]);
            fm_audit('Inventory session completed', 'inventory', $sessionId, '', 'Physical verification closed');
            $notice = 'Verification session completed.';
        } else {
            $notice = 'Could not complete session: it is not open in an authorised registry.';
        }
    } elseif (in_array($action, ['create_session','add_file','verify_item','complete_session'], true)) {
        $notice = 'You are not authorised to verify files in this registry.';
    }
}

$sessions = [];
if ($registries) {
    $registryIn = implode(',', array_fill(0, count($registries), '?'));
    $sessionStmt = db()->prepare("SELECT s.*, r.name room_name, u.full_name starter
                                  FROM fm_inventory_sessions s
                                  LEFT JOIN fm_storage_rooms r ON r.id=s.room_id AND r.registry_code=s.registry_code
                                  LEFT JOIN users u ON u.id=s.started_by
                                  WHERE s.registry_code IN ($registryIn)
                                  ORDER BY s.id DESC LIMIT 60");
    $sessionStmt->execute($registries);
    $sessions = $sessionStmt->fetchAll();
}
$activeId = (int)($_GET['session'] ?? 0);
$active = null;
foreach ($sessions as $s) if ((int)$s['id'] === $activeId) $active = $s;

$items = [];
if ($active) {
    $st = db()->prepare("SELECT v.*, f.file_no, e.service_no, e.full_name,
                                b.code box_code, fb.code found_box_code
                         FROM fm_inventory_verification_items v
                         JOIN fm_files f ON f.id=v.file_id
                         JOIN employees e ON e.id=f.employee_id
                         LEFT JOIN fm_storage_boxes b ON b.id=v.expected_box_id
                         LEFT JOIN fm_storage_boxes fb ON fb.id=v.found_box_id
                         WHERE v.session_id=? AND f.registry_code=? ORDER BY v.id");
    $st->execute([$activeId, $active['registry_code']]);
    $items = $st->fetchAll();
}
$candidateFiles = $active
    ? fm_files_query(['registry' => (string)$active['registry_code'], 'limit' => 500], $user)
    : [];
$boxes = [];
$rooms = [];
if ($registries) {
    $registryIn = implode(',', array_fill(0, count($registries), '?'));
    $boxStmt = db()->prepare("SELECT b.id, b.code, rm.registry_code, rm.code room_code, cb.code cabinet_code, rk.code rack_code, sh.code shelf_code
                      FROM fm_storage_boxes b JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
                      JOIN fm_storage_racks rk ON rk.id=sh.rack_id
                      JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                      JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                      WHERE rm.registry_code IN ($registryIn)
                      ORDER BY rm.code, cb.code, rk.code, sh.code, b.code");
    $boxStmt->execute($registries);
    $boxes = $boxStmt->fetchAll();
    $roomStmt = db()->prepare("SELECT id, code, registry_code FROM fm_storage_rooms
                               WHERE registry_code IN ($registryIn) ORDER BY registry_code, code");
    $roomStmt->execute($registries);
    $rooms = $roomStmt->fetchAll();
}

fm_page_start('Inventory Verification', 'inventory', $user);
fm_heading('Physical Inventory Verification',
    'Verification records are kept permanently. Missing files are flagged; found files receive a fresh verification timestamp.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'Could not') || str_contains($notice,'authorised') || str_contains($notice,'already') ? 'fm-alert-error' : 'fm-alert-success' ?>"><?= e($notice) ?></div><?php endif; ?>

<?php if ($canVerify): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Open a verification session</h2></div>
  <div class="fm-card-body">
    <form method="post" action="/file/inventory.php">
      <?= csrf_field() ?><input type="hidden" name="action" value="create_session">
      <div class="fm-form-grid">
        <div class="fm-field"><label>Registry *</label><select class="fm-control" name="registry_code" required>
          <?php foreach ($registries as $code): ?><option value="<?= e($code) ?>"><?= e(fm_registry_name($code)) ?></option><?php endforeach; ?>
        </select></div>
        <div class="fm-field"><label>Room (optional)</label><select class="fm-control" name="room_id">
          <option value="0">All rooms</option>
          <?php foreach ($rooms as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['registry_code'].' / '.$r['code']) ?></option><?php endforeach; ?>
        </select></div>
        <div class="fm-field wide"><label>Notes</label><input class="fm-control" name="notes"></div>
      </div>
      <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Open session</button></div>
    </form>
  </div>
</section>
<?php endif; ?>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Verification sessions</h2></div>
    <div class="fm-card-body tight">
      <?php if (!$sessions): ?><div class="fm-empty">No verification sessions recorded.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>Reference</th><th>Registry</th><th>Started</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($sessions as $s): ?>
          <tr><td><?= e((string)$s['ref']) ?></td><td><?= e(fm_registry_name((string)$s['registry_code'])) ?></td>
            <td><?= e((string)$s['started_at']) ?></td>
            <td><span class="badge <?= $s['status']==='completed'?'badge-green':'badge-amber' ?>"><?= e((string)$s['status']) ?></span></td>
            <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/inventory.php?session=<?= (int)$s['id'] ?>">Open</a></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2><?= $active ? 'Session ' . e((string)$active['ref']) : 'Session details' ?></h2>
      <?php if ($active): ?><span class="badge badge-slate"><?= count($items) ?> file(s)</span><?php endif; ?></div>
    <div class="fm-card-body">
      <?php if (!$active): ?><div class="fm-empty">Select a session to see its verification items.</div><?php else: ?>
        <?php if ($canVerify && $active['status'] === 'open'): ?>
        <form method="post" action="/file/inventory.php" style="margin-bottom:16px">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_file">
          <input type="hidden" name="session_id" value="<?= (int)$active['id'] ?>">
          <div class="fm-form-grid">
            <div class="fm-field"><label>File</label><select class="fm-control" name="file_id" required>
              <option value="0">Select file…</option>
              <?php foreach ($candidateFiles as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['file_no'].' — '.$f['full_name']) ?></option><?php endforeach; ?>
            </select></div>
            <div class="fm-field"><label>Expected box</label><select class="fm-control" name="box_id">
              <option value="0">Not specified</option>
              <?php foreach ($boxes as $b): if ($b['registry_code'] !== $active['registry_code']) continue; ?><option value="<?= (int)$b['id'] ?>"><?= e(implode(' / ', [$b['room_code'],$b['cabinet_code'],$b['rack_code'],$b['shelf_code'],$b['code']])) ?></option><?php endforeach; ?>
            </select></div>
          </div>
          <button class="fm-btn fm-btn-outline fm-btn-sm" style="margin-top:10px" type="submit">Add file</button>
        </form>
        <?php endif; ?>

        <?php if (!$items): ?><div class="fm-empty">No files added yet.</div><?php else: ?>
        <?php foreach ($items as $it): ?>
          <div style="border:1px solid var(--fm-line);border-radius:8px;padding:12px;margin-bottom:10px">
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
              <div><strong><?= e((string)$it['file_no']) ?></strong> — <?= e((string)$it['full_name']) ?>
                <div style="font-size:11px;color:var(--fm-muted)"><?= e((string)$it['service_no']) ?> · Expected box: <?= e((string)($it['box_code'] ?: '—')) ?></div>
              </div>
              <?= $it['verified_at'] ? '<span class="badge '.($it['found']?'badge-green':'badge-red').'">'.($it['found']?'Found':'Missing').'</span>' : '<span class="badge badge-amber">Pending</span>' ?>
            </div>
            <?php if ($canVerify && $active['status'] === 'open'): ?>
            <form method="post" action="/file/inventory.php" style="margin-top:12px">
              <?= csrf_field() ?><input type="hidden" name="action" value="verify_item">
              <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>">
              <div class="fm-form-grid">
                <div class="fm-field"><label class="fm-check"><input type="checkbox" name="found" value="1" <?= $it['found']?'checked':'' ?>> Found</label></div>
                <div class="fm-field"><label>Found in box</label><select class="fm-control" name="found_box_id">
                  <option value="0">Not specified</option>
                  <?php foreach ($boxes as $b): if ($b['registry_code'] !== $active['registry_code']) continue; ?><option value="<?= (int)$b['id'] ?>" <?= (int)($it['found_box_id'] ?? 0)===(int)$b['id']?'selected':'' ?>><?= e(implode(' / ', [$b['room_code'],$b['cabinet_code'],$b['rack_code'],$b['shelf_code'],$b['code']])) ?></option><?php endforeach; ?>
                </select></div>
                <div class="fm-field"><label>Condition</label><select class="fm-control" name="file_condition">
                  <?php foreach (['good','fair','damaged','poor'] as $c): ?><option value="<?= e($c) ?>" <?= ($it['file_condition'] ?? 'good')===$c?'selected':'' ?>><?= e(fm_condition_label($c)) ?></option><?php endforeach; ?>
                </select></div>
                <div class="fm-field"><label>Note</label><input class="fm-control" name="note" value="<?= e((string)($it['notes'] ?? '')) ?>"></div>
              </div>
              <button class="fm-btn fm-btn-navy fm-btn-sm" style="margin-top:10px" type="submit">Record verification</button>
            </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($canVerify && $active['status'] === 'open'): ?>
        <form method="post" action="/file/inventory.php" style="margin-top:14px">
          <?= csrf_field() ?><input type="hidden" name="action" value="complete_session">
          <input type="hidden" name="session_id" value="<?= (int)$active['id'] ?>">
          <button class="fm-btn fm-btn-primary" type="submit">Complete session</button>
        </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php fm_page_end(); ?>
