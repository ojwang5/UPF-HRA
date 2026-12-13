<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
$user = require_role(['superadmin']);
$page = 'responsibilities';
$page_title = 'Responsibilities';
$pdo = db();

/* ── POST handler ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        if ($name === '') {
            flash('err', 'Enter a responsibility name.');
        } else {
            try {
                $pdo->prepare("INSERT INTO responsibilities (name,description,active,created_by) VALUES (?,?,1,?)")
                    ->execute([$name, $desc ?: null, (int)$user['id']]);
                log_activity('Added responsibility', 'responsibility', $name, (int)$pdo->lastInsertId());
                flash('msg', 'Responsibility "' . $name . '" added.');
            } catch (\PDOException $e) {
                flash('err', 'That responsibility already exists.');
            }
        }
    } elseif ($action === 'update') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $active = isset($_POST['active']) ? 1 : 0;
        if ($id <= 0 || $name === '') {
            flash('err', 'Enter a responsibility name.');
        } else {
            try {
                $pdo->prepare("UPDATE responsibilities SET name=?, description=?, active=?, updated_at=NOW() WHERE id=?")
                    ->execute([$name, $desc ?: null, $active, $id]);
                log_activity('Updated responsibility', 'responsibility', $name, $id, 'active=' . $active);
                flash('msg', 'Responsibility updated.');
            } catch (\PDOException $e) {
                flash('err', 'That responsibility name is already in use.');
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE responsibilities SET active = 1 - active, updated_at=NOW() WHERE id=?")->execute([$id]);
            log_activity('Toggled responsibility status', 'responsibility', '', $id);
            flash('msg', 'Responsibility status updated.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $used = (int)$pdo->query("SELECT COUNT(*) FROM transfers WHERE responsibility_id=" . $id)->fetchColumn();
        if ($id <= 0) {
            flash('err', 'Select a responsibility.');
        } elseif ($used > 0) {
            flash('err', 'That responsibility is already used on ' . $used . ' transfer record(s). Deactivate it instead.');
        } else {
            $pdo->prepare("DELETE FROM responsibilities WHERE id=?")->execute([$id]);
            log_activity('Deleted responsibility', 'responsibility', '', $id);
            flash('msg', 'Responsibility removed.');
        }
    }

    header('Location: /responsibilities.php'); exit;
}

$rows = $pdo->query("
    SELECT r.*, u.full_name AS creator,
           (SELECT COUNT(*) FROM transfers t WHERE t.responsibility_id=r.id) AS usage_count
    FROM responsibilities r
    LEFT JOIN users u ON u.id=r.created_by
    ORDER BY r.active DESC, r.name
")->fetchAll();
$activeCount = count(array_filter($rows, fn($r) => (int)$r['active'] === 1));

$page_style = 'details.form-panel>summary{list-style:none;cursor:pointer}details.form-panel>summary::-webkit-details-marker{display:none}';

include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div>
    <h1>Responsibilities</h1>
    <div class="desc">Master data used by the transfer form · <?= $activeCount ?> active of <?= count($rows) ?> configured · only the Super Admin can add or change these values</div>
  </div>
  <div class="action-bar">
    <div class="panel-wrap">
      <button class="btn-icon bi-primary" data-panel="panel-new" title="Add responsibility"><?= ICO_PLUS ?></button>
      <div class="panel-drop" id="panel-new" style="min-width:380px">
        <h4>Add Responsibility</h4>
        <form method="post" style="display:flex;flex-direction:column;gap:10px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">
          <div class="form-group"><label>Name</label>
            <input type="text" name="name" maxlength="191" required placeholder="e.g. Investigator"></div>
          <div class="form-group"><label>Description</label>
            <textarea name="description" rows="3" placeholder="Optional explanation shown to administrators"></textarea></div>
          <div class="action-bar" style="justify-content:flex-end">
            <button class="btn-icon bi-gold bi-lg" type="submit" title="Save responsibility"><?= ICO_SAVE ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php if ($m = flash('msg')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>
<?php if ($e = flash('err')): ?><div class="alert alert-danger"><?= e($e) ?></div><?php endif; ?>

<div class="card">
  <div class="chr"><h3>Responsibility Master List</h3></div>
  <div class="table-wrap">
    <table>
      <thead><tr>
        <th style="width:52px">S/No</th><th>Responsibility</th><th>Description</th>
        <th>Status</th><th>Used on transfers</th><th>Added by</th><th style="width:160px"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $i => $r): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><strong><?= e((string)$r['name']) ?></strong></td>
          <td style="font-size:12px;max-width:340px"><?= e((string)($r['description'] ?? '—')) ?></td>
          <td>
            <span class="badge <?= (int)$r['active'] === 1 ? 'badge-present' : 'badge-undeployed' ?>">
              <?= (int)$r['active'] === 1 ? 'Active' : 'Inactive' ?>
            </span>
          </td>
          <td><?= (int)$r['usage_count'] ?></td>
          <td style="font-size:12px"><?= e((string)($r['creator'] ?? 'System')) ?></td>
          <td>
            <details class="form-panel" style="position:relative">
              <summary><button type="button" class="btn-icon bi-secondary bi-sm" title="Edit responsibility"><?= ICO_EDIT ?></button></summary>
              <div class="form-body form-pop" style="position:absolute;right:0;top:100%;min-width:320px;z-index:20;padding:14px;box-shadow:var(--shadow-md)">
                <form method="post" style="display:flex;flex-direction:column;gap:8px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <div class="form-group"><label>Name</label>
                    <input type="text" name="name" value="<?= e((string)$r['name']) ?>" maxlength="191" required></div>
                  <div class="form-group"><label>Description</label>
                    <textarea name="description" rows="3"><?= e((string)($r['description'] ?? '')) ?></textarea></div>
                  <label style="display:flex;align-items:center;gap:8px;font-size:12px">
                    <input type="checkbox" name="active" value="1" <?= (int)$r['active'] === 1 ? 'checked' : '' ?>> Active and selectable on new transfers
                  </label>
                  <div class="action-bar">
                    <button class="btn-icon bi-green" type="submit" title="Save changes"><?= ICO_SAVE ?></button>
                  </div>
                </form>
                <form method="post" style="margin-top:8px;border-top:1px solid var(--border);padding-top:8px" onsubmit="return confirm('Remove this responsibility? Only unused entries can be deleted.');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="btn-icon bi-danger bi-sm" type="submit" title="Delete unused responsibility" <?= (int)$r['usage_count'] > 0 ? 'disabled' : '' ?>><?= ICO_TRASH ?></button>
                </form>
              </div>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px">No responsibilities configured yet. Add the first one above.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.querySelectorAll('details.form-panel').forEach(d=>{
  d.addEventListener('toggle',()=>{ if(d.open) document.querySelectorAll('details.form-panel').forEach(o=>{ if(o!==d) o.open=false; }); });
});
</script><?php include __DIR__ . '/../includes/footer.php'; ?>
