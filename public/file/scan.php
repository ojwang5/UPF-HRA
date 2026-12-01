<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.file.qr');

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$token = preg_replace('/^FM:/i', '', $token) ?: $token;
$file = $token !== '' ? fm_get_file_by_qr($token) : null;
if ($file && !in_array($file['registry_code'], fm_user_registries($user), true)) $file = null;

if ($file) {
    fm_file_event((int)$file['id'], 'qr_verified', 'Authenticated QR lookup returned a file record');
    fm_audit('QR code verified', 'file', (int)$file['id'], (string)$file['file_no'],
             'Authenticated QR lookup returned a file record', 'file');
}

fm_page_start('QR Verification', 'qr', $user);
fm_heading('QR Label Verification',
    'Scan a file label or enter its internal token. The QR contains only a random reference — the record is resolved from the database after authentication.');
?>

<form method="post" action="/file/scan.php" class="fm-card">
  <?= csrf_field() ?>
  <div class="fm-card-body">
    <div class="fm-form-grid">
      <div class="fm-field"><label for="token">Internal QR token</label>
        <input class="fm-control" id="token" name="token" value="<?= e($token) ?>" placeholder="Paste token or scan label" autofocus required>
      </div>
      <div class="fm-field" style="justify-content:flex-end"><button class="fm-btn fm-btn-primary" type="submit">Verify label</button></div>
    </div>
  </div>
</form>

<?php if ($token !== '' && !$file): ?>
  <div class="fm-alert fm-alert-error">No accessible file matches that token. Either the label is invalid or the file belongs to a registry outside your authorisation.</div>
<?php endif; ?>

<?php if ($file): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Verified record — <?= e((string)$file['file_no']) ?></h2><?= fm_status_badge((string)$file['status']) ?></div>
  <div class="fm-card-body">
    <dl class="fm-dl">
      <div><dt>File number</dt><dd><?= e((string)$file['file_no']) ?></dd></div>
      <div><dt>Force number</dt><dd><?= e((string)$file['service_no']) ?></dd></div>
      <div><dt>Officer</dt><dd><?= e((string)$file['full_name']) ?></dd></div>
      <div><dt>Rank</dt><dd><?= e((string)$file['rank']) ?></dd></div>
      <div><dt>Registry</dt><dd><?= e(fm_registry_name((string)$file['registry_code'])) ?></dd></div>
      <div><dt>Status</dt><dd><?= e(fm_status_label((string)$file['status'])) ?></dd></div>
      <div><dt>Custodian</dt><dd><?= e((string)($file['custodian_name'] ?: 'Not assigned')) ?></dd></div>
      <div><dt>Physical location</dt><dd><?= e((string)($file['current_location'] ?: '—')) ?></dd></div>
      <div><dt>Condition</dt><dd><?= e(fm_condition_label((string)$file['file_condition'])) ?></dd></div>
      <div><dt>Opened</dt><dd><?= e((string)$file['opened_on']) ?></dd></div>
    </dl>
    <p style="margin:14px 0 0"><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/file.php?id=<?= (int)$file['id'] ?>">Open full record</a></p>
  </div>
</section>

<section class="fm-card">
  <div class="fm-card-head"><h2>Movement history</h2></div>
  <div class="fm-card-body tight">
    <?php
    $mv = db()->prepare("SELECT m.*, i.name institution_name FROM fm_movements m
                         LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
                         WHERE m.file_id=? ORDER BY m.id DESC");
    $mv->execute([(int)$file['id']]);
    $rows = $mv->fetchAll();
    ?>
    <?php if (!$rows): ?><div class="fm-empty">No movements recorded for this file.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Reference</th><th>Type</th><th>Destination</th><th>Dispatch</th><th>Expected return</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($rows as $m): ?>
        <tr><td><a href="/file/movement.php?id=<?= (int)$m['id'] ?>"><?= e((string)$m['ref']) ?></a></td>
          <td><?= e(ucfirst((string)$m['movement_type'])) ?></td>
          <td><?= e((string)($m['institution_name'] ?: $m['destination_label'])) ?></td>
          <td><?= e((string)$m['dispatch_date']) ?></td>
          <td><?= e((string)$m['expected_return_date']) ?></td>
          <td><?= fm_movement_badge((string)$m['status']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php fm_page_end(); ?>
