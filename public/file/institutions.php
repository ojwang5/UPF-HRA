<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.movement.view');
$canManage = fm_can('fm.institution.manage');

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = (string)($_POST['action'] ?? '');
    $name = trim((string)($_POST['name'] ?? ''));
    $code = strtoupper(trim((string)($_POST['code'] ?? '')));
    $category = (string)($_POST['category'] ?? 'other');
    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($name === '' || $code === '' || !in_array($category, ['igg','mps','moi','court','other'], true)) {
            $notice = 'Name, code and a valid category are required.';
        } else {
            $params = [$name, $code, $category, trim((string)($_POST['contact_person'] ?? '')),
                trim((string)($_POST['phone'] ?? '')), trim((string)($_POST['email'] ?? '')),
                trim((string)($_POST['address'] ?? '')), isset($_POST['active']) ? 1 : 0];
            try {
                if ($action === 'create') {
                    db()->prepare("INSERT INTO fm_external_institutions
                        (name,code,category,contact_person,phone,email,address,active,created_at)
                        VALUES (?,?,?,?,?,?,?,?,NOW())")->execute($params);
                    $notice = 'Institution added.';
                    fm_audit('Institution added', 'institution', 0, $name);
                } else {
                    $params[] = $id;
                    db()->prepare("UPDATE fm_external_institutions SET name=?,code=?,category=?,contact_person=?,
                        phone=?,email=?,address=?,active=? WHERE id=?")->execute($params);
                    $notice = 'Institution updated.';
                    fm_audit('Institution updated', 'institution', $id, $name);
                }
            } catch (\PDOException $e) {
                $notice = str_contains($e->getMessage(), 'uq_fm_institutions_code')
                    ? 'That institution code already exists.' : 'Could not save the institution.';
            }
        }
    }
}

$rows = db()->query("SELECT * FROM fm_external_institutions ORDER BY category, name")->fetchAll();
$edit = null;
if (isset($_GET['edit'])) {
    $st = db()->prepare("SELECT * FROM fm_external_institutions WHERE id=?");
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

fm_page_start('External Institutions', 'institutions', $user);
fm_heading('External Institutions',
    'Institutions to which personnel files may be dispatched. IGG, Ministry and court movements are reported separately.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'Could not') || str_contains($notice,'required') || str_contains($notice,'exists') ? 'fm-alert-error' : 'fm-alert-success' ?>"><?= e($notice) ?></div><?php endif; ?>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Registered institutions</h2><span class="badge badge-slate"><?= count($rows) ?></span></div>
    <div class="fm-card-body tight"><div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Contact</th><th>Active</th><?= $canManage?'<th></th>':'' ?></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td><strong><?= e((string)$r['code']) ?></strong></td><td><?= e((string)$r['name']) ?></td>
          <td><?= e(strtoupper((string)$r['category'])) ?></td>
          <td style="font-size:12px"><?= e((string)($r['contact_person'] ?: '—')) ?><?= $r['phone'] ? ' · ' . e((string)$r['phone']) : '' ?></td>
          <td><?= $r['active'] ? '<span class="badge badge-green">Yes</span>' : '<span class="badge badge-slate">No</span>' ?></td>
          <?php if ($canManage): ?><td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/institutions.php?edit=<?= (int)$r['id'] ?>">Edit</a></td><?php endif; ?>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div></div>
  </section>

  <?php if ($canManage): ?>
  <section class="fm-card">
    <div class="fm-card-head"><h2><?= $edit ? 'Edit institution' : 'Add institution' ?></h2></div>
    <div class="fm-card-body">
      <form method="post" action="/file/institutions.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="fm-form-grid">
          <div class="fm-field"><label>Name *</label><input class="fm-control" name="name" value="<?= e((string)($edit['name'] ?? '')) ?>" required></div>
          <div class="fm-field"><label>Code *</label><input class="fm-control" name="code" value="<?= e((string)($edit['code'] ?? '')) ?>" required></div>
          <div class="fm-field"><label>Category</label>
            <select class="fm-control" name="category">
              <?php foreach (['igg'=>'Inspectorate of Government','mps'=>'Ministry of Public Service','moi'=>'Ministry of Internal Affairs','court'=>'Courts of Law','other'=>'Other'] as $c=>$l): ?>
                <option value="<?= e($c) ?>" <?= ($edit['category'] ?? 'other') === $c ? 'selected' : '' ?>><?= e($l) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="fm-field"><label>Contact person</label><input class="fm-control" name="contact_person" value="<?= e((string)($edit['contact_person'] ?? '')) ?>"></div>
          <div class="fm-field"><label>Phone</label><input class="fm-control" name="phone" value="<?= e((string)($edit['phone'] ?? '')) ?>"></div>
          <div class="fm-field"><label>Email</label><input class="fm-control" type="email" name="email" value="<?= e((string)($edit['email'] ?? '')) ?>"></div>
          <div class="fm-field wide"><label>Address</label><textarea class="fm-control" name="address"><?= e((string)($edit['address'] ?? '')) ?></textarea></div>
          <div class="fm-field wide"><label class="fm-check"><input type="checkbox" name="active" value="1" <?= ($edit['active'] ?? 1) ? 'checked' : '' ?>> Active</label></div>
        </div>
        <div class="fm-form-actions">
          <button class="fm-btn fm-btn-primary" type="submit"><?= $edit ? 'Save changes' : 'Add institution' ?></button>
          <?php if ($edit): ?><a class="fm-btn fm-btn-outline" href="/file/institutions.php">Cancel</a><?php endif; ?>
        </div>
      </form>
    </div>
  </section>
  <?php endif; ?>
</div>

<?php fm_page_end(); ?>
