<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.movement.view');

$view = (string)($_GET['view'] ?? 'register');
$new = isset($_GET['new']);

if ($new) {
    $user = fm_require_permission('fm.movement.create');
    $result = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Recipients arrive as parallel arrays; normalise them for the service.
        $in = $_POST;
        $in['additional_recipients'] = [];
        foreach (($_POST['recipient_extra'] ?? []) as $name) {
            if (is_string($name) && trim($name) !== '') $in['additional_recipients'][] = ['name' => $name];
        }
        $result = fm_create_movement($in, $user);
        if (!empty($result['ok'])) {
            fm_redirect('/file/movement.php?id=' . (int)$result['id'],
                'Movement ' . $result['ref'] . ' requested. It must be approved before dispatch.');
        }
    }

    $files = fm_files_query(['limit' => 500], $user);
    $institutions = db()->query("SELECT id, name, code, category FROM fm_external_institutions WHERE active=1 ORDER BY name")->fetchAll();
    $preFile = (int)($_GET['file_id'] ?? $_POST['file_id'] ?? 0);

    fm_page_start('Request Movement', 'new_movement', $user);
    fm_heading('Request a File Movement',
        'A movement request is recorded first. Dispatch is only possible after an authorised officer approves it.');
    ?>
    <?php if ($result && empty($result['ok'])): ?><div class="fm-alert fm-alert-error"><?= e((string)$result['error']) ?></div><?php endif; ?>
    <form method="post" action="/file/movements.php?new=1" class="fm-card">
      <?= csrf_field() ?>
      <div class="fm-card-head"><h2>Movement request</h2></div>
      <div class="fm-card-body">
        <div class="fm-form-grid">
          <div class="fm-field wide">
            <label for="file_id">File *</label>
            <select class="fm-control" id="file_id" name="file_id" required>
              <option value="0">— Select a registered file —</option>
              <?php foreach ($files as $f): ?>
                <option value="<?= (int)$f['id'] ?>" <?= $preFile === (int)$f['id'] ? 'selected' : '' ?>>
                  <?= e($f['file_no'] . ' — ' . $f['rank'] . ' ' . $f['full_name'] . ' (' . fm_registry_name((string)$f['registry_code']) . ')') ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fm-field"><label for="movement_type">Movement type *</label>
            <select class="fm-control" id="movement_type" name="movement_type" required>
              <option value="internal">Internal — within UPF</option>
              <option value="external">External — outside institution</option>
            </select>
          </div>
          <div class="fm-field" id="fm-institution-field" style="display:none"><label for="institution_id">External institution *</label>
            <select class="fm-control" id="institution_id" name="institution_id">
              <option value="0">— Select institution —</option>
              <?php foreach ($institutions as $i): ?>
                <option value="<?= (int)$i['id'] ?>"><?= e($i['name']) ?> (<?= e(strtoupper((string)$i['category'])) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fm-field" id="fm-dest-field"><label for="destination_label">Internal destination *</label>
            <input class="fm-control" id="destination_label" name="destination_label" placeholder="e.g. Directorate of Human Resources">
            <input type="hidden" name="destination_type" value="department">
          </div>
          <div class="fm-field"><label for="recipient_name">Primary recipient *</label>
            <input class="fm-control" id="recipient_name" name="recipient_name" required></div>
          <div class="fm-field"><label for="recipient_designation">Recipient designation</label>
            <input class="fm-control" id="recipient_designation" name="recipient_designation"></div>
          <div class="fm-field wide"><label for="purpose">Purpose of movement *</label>
            <textarea class="fm-control" id="purpose" name="purpose" required></textarea></div>
          <div class="fm-field"><label for="requesting_officer">Requesting officer</label>
            <input class="fm-control" id="requesting_officer" name="requesting_officer" value="<?= e((string)($user['full_name'] ?? '')) ?>"></div>
          <div class="fm-field"><label for="dispatch_date">Dispatch date *</label>
            <input class="fm-control" type="date" id="dispatch_date" name="dispatch_date" value="<?= e(date('Y-m-d')) ?>" required></div>
          <div class="fm-field"><label for="expected_return_date">Expected return date *</label>
            <input class="fm-control" type="date" id="expected_return_date" name="expected_return_date" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required></div>
          <div class="fm-field wide"><label for="recipient_extra">Additional recipients (one per line)</label>
            <textarea class="fm-control" id="recipient_extra" name="recipient_extra[]" placeholder="Name — designation"></textarea></div>
        </div>
        <div class="fm-form-actions">
          <button type="submit" class="fm-btn fm-btn-primary">Submit for approval</button>
          <a class="fm-btn fm-btn-outline" href="/file/movements.php">Cancel</a>
        </div>
      </div>
    </form>
    <script>
    document.getElementById('movement_type')?.addEventListener('change',function(){
      var ext=this.value==='external';
      document.getElementById('fm-institution-field').style.display=ext?'flex':'none';
      document.getElementById('fm-dest-field').style.display=ext?'none':'flex';
      document.getElementById('institution_id').required=ext;
      document.getElementById('destination_label').required=!ext;
    });
    </script>
    <?php
    fm_page_end();
    exit;
}

$filters = [
    'term' => (string)($_GET['term'] ?? ''),
    'type' => (string)($_GET['type'] ?? ''),
    'category' => (string)($_GET['category'] ?? ''),
    'from' => (string)($_GET['from'] ?? ''),
    'to' => (string)($_GET['to'] ?? ''),
    'limit' => 400,
];
if ($view === 'approvals') $filters['status'] = 'pending';
elseif ($view === 'returns') $filters['status'] = 'dispatched';
else $filters['status'] = (string)($_GET['status'] ?? '');
$rows = fm_movements_query($filters, $user);
if ($view === 'returns') {
    $rows = array_values(array_filter($rows, fn($r) => in_array($r['status'], ['dispatched','acknowledged'], true)));
}

$titles = ['register' => 'Movement Register', 'approvals' => 'Movements Awaiting Approval', 'returns' => 'Files Awaiting Return'];
fm_page_start($titles[$view] ?? 'Movements', $view === 'approvals' ? 'approvals' : ($view === 'returns' ? 'returns' : 'movements'), $user);
fm_heading($titles[$view] ?? 'Movements',
    $view === 'approvals'
        ? 'No file may be dispatched until an authorised officer approves the request.'
        : ($view === 'returns'
            ? 'A movement is closed only when an authorised receiving registry officer records the return to the home registry.'
            : 'Complete movement history for all files in your authorised registries.'),
    fm_can('fm.movement.create') ? '<a class="fm-btn fm-btn-primary" href="/file/movements.php?new=1">Request movement</a>' : ''
);
?>

<div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
  <a class="fm-btn <?= $view==='register'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/movements.php">All movements</a>
  <a class="fm-btn <?= $view==='approvals'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/movements.php?view=approvals">Awaiting approval</a>
  <a class="fm-btn <?= $view==='returns'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/movements.php?view=returns">Awaiting return</a>
</div>

<form method="get" action="/file/movements.php" class="fm-card">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field"><label for="term">Search</label><input class="fm-control" id="term" name="term" value="<?= e($filters['term']) ?>" placeholder="Ref, file no, force no, name…"></div>
      <div class="fm-field"><label for="type">Type</label>
        <select class="fm-control" id="type" name="type"><option value="">All</option>
          <option value="internal" <?= $filters['type']==='internal'?'selected':'' ?>>Internal</option>
          <option value="external" <?= $filters['type']==='external'?'selected':'' ?>>External</option>
        </select></div>
      <div class="fm-field"><label for="category">Institution</label>
        <select class="fm-control" id="category" name="category"><option value="all">All</option>
          <?php foreach (['igg'=>'IGG','mps'=>'Ministry of Public Service','moi'=>'Ministry','court'=>'Courts','other'=>'Other'] as $c=>$l): ?>
            <option value="<?= e($c) ?>" <?= $filters['category']===$c?'selected':'' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php if ($view === 'register'): ?>
      <div class="fm-field"><label for="status">Status</label>
        <select class="fm-control" id="status" name="status"><option value="">All</option>
          <?php foreach (['pending','approved','dispatched','acknowledged','returned','cancelled','rejected'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $filters['status']===$s?'selected':'' ?>><?= e(fm_movement_status_label($s)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php endif; ?>
      <div class="fm-field"><label for="from">Dispatch from</label><input class="fm-control" type="date" id="from" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="fm-field"><label for="to">Dispatch to</label><input class="fm-control" type="date" id="to" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="fm-field" style="justify-content:flex-end"><button class="fm-btn fm-btn-navy" type="submit">Filter</button></div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head"><h2><?= e($titles[$view] ?? 'Movements') ?></h2><span class="badge badge-slate"><?= count($rows) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$rows): ?><div class="fm-empty"><strong>No movements found</strong>Adjust the filters or request a new movement.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Reference</th><th>File</th><th>Officer</th><th>Type / Destination</th><th>Dispatch</th><th>Expected return</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $m): ?>
        <tr>
          <td><strong><?= e((string)$m['ref']) ?></strong></td>
          <td><?= e((string)$m['file_no']) ?></td>
          <td><?= e((string)$m['full_name']) ?></td>
          <td style="font-size:12px"><?= e(ucfirst((string)$m['movement_type'])) ?> · <?= e((string)($m['institution_name'] ?: $m['destination_label'])) ?></td>
          <td><?= e((string)$m['dispatch_date']) ?></td>
          <td><?= e((string)$m['expected_return_date']) ?></td>
          <td><?= fm_movement_badge((string)$m['status']) ?></td>
          <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/movement.php?id=<?= (int)$m['id'] ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
