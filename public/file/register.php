<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.file.register');

$serviceNo = strtoupper(trim((string)($_GET['force_no'] ?? $_POST['service_no'] ?? '')));
$registries = array_values(array_intersect(FM_REGISTRY_CODES, fm_user_registries($user)));
$matchedEmployee = $serviceNo !== '' ? fm_lookup_employee($serviceNo) : null;
$matchedRegistry = $matchedEmployee ? fm_classify_rank((string)$matchedEmployee['rank']) : '';
$lookupDenied = $matchedEmployee && !in_array($matchedRegistry, $registries, true);
$employee = $lookupDenied ? null : $matchedEmployee;
$selectedRegistry = (string)($_POST['registry_code'] ?? $_GET['registry'] ?? ($employee ? fm_classify_rank((string)$employee['rank']) : ''));
if ($selectedRegistry && !in_array($selectedRegistry, $registries, true)) $selectedRegistry = $registries[0] ?? '';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = fm_register_file($_POST, $user);
    if (!empty($result['ok'])) {
        fm_redirect('/file/file.php?id=' . (int)$result['id'], 'File registered successfully.');
    }
}

// Open files that can be linked to a confidential copy.
$openFiles = fm_files_query(['registry' => 'open', 'limit' => 500], $user);
$custodianCandidates = db()->query("SELECT id, full_name, role FROM users ORDER BY full_name")->fetchAll();
$custodians = array_values(array_filter($custodianCandidates, static function(array $candidate) use ($registries): bool {
    return (bool)array_intersect($registries, fm_user_registries($candidate));
}));
$boxes = [];
if ($registries) {
    $registryIn = implode(',', array_fill(0, count($registries), '?'));
    $boxStmt = db()->prepare("SELECT b.id, b.code, rm.registry_code, rm.code room_code, cb.code cabinet_code,
                             rk.code rack_code, sh.code shelf_code
                      FROM fm_storage_boxes b
                      JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
                      JOIN fm_storage_racks rk ON rk.id=sh.rack_id
                      JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                      JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                      WHERE rm.registry_code IN ($registryIn)
                      ORDER BY rm.registry_code, rm.code, cb.code, rk.code, sh.code, b.code");
    $boxStmt->execute($registries);
    $boxes = $boxStmt->fetchAll();
}

fm_page_start('Register File', 'register', $user);
fm_heading('Register a Physical File',
    'Personnel are read live from HRAS. Ranks Civilian through HCM default to AP; AIP and above default to Open. Register a physical file only after it is verified.');
?>

<?php if ($result && empty($result['ok'])): ?>
  <div class="fm-alert fm-alert-error" role="alert"><?= e((string)$result['error']) ?></div>
<?php endif; ?>

<form method="get" action="/file/register.php" class="fm-card">
  <div class="fm-card-head"><h2>1 — Find the officer in HRAS</h2></div>
  <div class="fm-card-body">
    <div class="fm-form-grid">
      <div class="fm-field">
        <label for="force_no">Force / Service number</label>
        <input class="fm-control" id="force_no" name="force_no" value="<?= e($serviceNo) ?>"
               placeholder="e.g. UPF/12345" autocomplete="off" required>
      </div>
      <div class="fm-field" style="justify-content:flex-end">
        <button type="submit" class="fm-btn fm-btn-navy">Look up personnel</button>
      </div>
    </div>
    <div id="fm-lookup-result" style="margin-top:12px">
    <?php if ($serviceNo !== '' && !$employee && $lookupDenied): ?>
      <div class="fm-alert fm-alert-error">This personnel record is outside your registry entitlement or has no configured rank mapping.</div>
    <?php elseif ($serviceNo !== '' && !$employee): ?>
      <div class="fm-alert fm-alert-error">No HRAS personnel record found for <strong><?= e($serviceNo) ?></strong>.</div>
    <?php elseif ($employee): ?>
      <?php $derived = fm_classify_rank((string)$employee['rank']); ?>
      <div class="fm-alert fm-alert-info">
        <strong><?= e(personnel_label($employee)) ?></strong><br>
        Directorate: <?= e((string)($employee['directorate'] ?: '—')) ?> ·
        Region: <?= e((string)($employee['region_name'] ?: '—')) ?> ·
        Station: <?= e((string)($employee['station_name'] ?: '—')) ?><br>
        Configured registry for this rank: <strong><?= e($derived !== '' ? fm_registry_name($derived) : 'No mapping configured') ?></strong>
      </div>
      <?php if (!in_array($derived, $registries, true)): ?>
        <div class="fm-alert fm-alert-error">Your File Management role does not cover <?= e(fm_registry_name($derived)) ?>. You cannot register this file.</div>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </div>
</form>

<?php if ($employee): ?>
<form method="post" action="/file/register.php" class="fm-card">
  <?= csrf_field() ?>
  <input type="hidden" name="service_no" value="<?= e((string)$employee['service_no']) ?>">
  <div class="fm-card-head"><h2>2 — File details</h2><span class="badge badge-green">Personnel verified</span></div>
  <div class="fm-card-body">
    <div class="fm-form-grid">
      <div class="fm-field">
        <label for="file_no">File number</label>
        <input class="fm-control" id="file_no" name="file_no" placeholder="Leave blank to generate automatically">
        <span class="hint">Must be unique. Generated as <?= e(fm_setting('fm_file_no_prefix', 'UPF/FM')) ?>/YEAR/NNNNN if blank.</span>
      </div>
      <div class="fm-field">
        <label for="registry_code">Registry *</label>
        <select class="fm-control" id="registry_code" name="registry_code" required>
          <?php foreach ($registries as $code): ?>
            <option value="<?= e($code) ?>" <?= $selectedRegistry === $code ? 'selected' : '' ?>><?= e(fm_registry_name($code)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field">
        <label for="opened_on">Opening date *</label>
        <input class="fm-control" type="date" id="opened_on" name="opened_on" value="<?= e(date('Y-m-d')) ?>" required>
      </div>
      <div class="fm-field">
        <label for="file_condition">Physical condition *</label>
        <select class="fm-control" id="file_condition" name="file_condition" required>
          <option value="good">Good</option><option value="fair">Fair</option>
          <option value="damaged">Damaged</option><option value="poor">Poor</option>
        </select>
      </div>
      <div class="fm-field">
        <label for="current_location">Current / home location</label>
        <input class="fm-control" id="current_location" name="current_location"
               value="<?= e(fm_registry_name($selectedRegistry) . ' — main store') ?>">
      </div>
      <div class="fm-field">
        <label for="custodian_id">Custodian</label>
        <select class="fm-control" id="custodian_id" name="custodian_id">
          <?php foreach ($custodians as $u): ?>
            <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === (int)$user['id'] ? 'selected' : '' ?>><?= e((string)$u['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field">
        <label for="box_id">Physical box (optional)</label>
        <select class="fm-control" id="box_id" name="box_id">
          <option value="0">— Not assigned —</option>
          <?php foreach ($boxes as $b): ?>
            <option value="<?= (int)$b['id'] ?>"><?= e(fm_address_label($b)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field wide">
        <label for="remarks">Remarks</label>
        <textarea class="fm-control" id="remarks" name="remarks" placeholder="Any note about the file's origin or condition"></textarea>
      </div>
    </div>

    <div id="fm-confidential-fields" style="display:<?= $selectedRegistry === 'confidential' ? 'block' : 'none' ?>;margin-top:16px;padding:16px;border:1px solid #e6d59a;background:#fffcf0;border-radius:8px">
      <h3 style="font-size:14px;margin:0 0 12px;color:#6b5310">Confidential copy requirements</h3>
      <div class="fm-form-grid">
        <div class="fm-field">
          <label for="original_file_id">Original Open Registry file *</label>
          <select class="fm-control" id="original_file_id" name="original_file_id">
            <option value="0">— Select original file —</option>
            <?php foreach ($openFiles as $of): ?>
              <option value="<?= (int)$of['id'] ?>" <?= ($of['employee_id'] ?? 0) == $employee['id'] ? 'selected' : '' ?>>
                <?= e($of['file_no'] . ' — ' . $of['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="fm-field">
          <label for="authorisation_ref">Authorisation reference *</label>
          <input class="fm-control" id="authorisation_ref" name="authorisation_ref" placeholder="e.g. IG/REF/2026/001">
        </div>
      </div>
    </div>

    <div class="fm-form-actions">
      <button type="submit" class="fm-btn fm-btn-primary">Register file</button>
      <a class="fm-btn fm-btn-outline" href="/file/register.php">Cancel</a>
    </div>
  </div>
</form>
<?php endif; ?>

<script>
document.getElementById('registry_code')?.addEventListener('change',function(){
  var box=document.getElementById('fm-confidential-fields');
  if(box) box.style.display=this.value==='confidential'?'block':'none';
});
document.getElementById('force_no')?.addEventListener('input',function(){
  var q=this.value.trim();var out=document.getElementById('fm-lookup-result');
  if(q.length<3||!out) return;
  fetch('/file/lookup.php?q='+encodeURIComponent(q)).then(function(r){return r.json()}).then(function(j){
    if(!j.ok||!j.rows.length) return;
    out.innerHTML='<div class="fm-alert fm-alert-info">Suggested: '+j.rows.map(function(r){
      return '<strong>'+r.service_no+'</strong> — '+r.rank+' '+r.full_name+' ('+r.registry_name+')';
    }).join('<br>')+'</div>';
  }).catch(function(){});
});
</script>

<?php fm_page_end(); ?>
