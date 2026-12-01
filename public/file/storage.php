<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.storage.view');
$registries = array_values(array_intersect(FM_REGISTRY_CODES, fm_user_registries($user)));
$canManage = false;
foreach ($registries as $registry) {
    if (fm_can('fm.storage.manage', $registry, $user)) {
        $canManage = true;
        break;
    }
}

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $level = (string)($_POST['level'] ?? '');
    $code = strtoupper(trim((string)($_POST['code'] ?? '')));
    $label = trim((string)($_POST['label'] ?? ''));
    $capacity = max(0, (int)($_POST['capacity'] ?? 0)) ?: null;
    $registry = fm_normalize_registry((string)($_POST['registry_code'] ?? ''));
    $parentId = 0;
    $parentQueries = [
        'cabinet' => ['room_id', 'SELECT registry_code FROM fm_storage_rooms WHERE id=?'],
        'rack' => ['cabinet_id', 'SELECT rm.registry_code FROM fm_storage_cabinets cb JOIN fm_storage_rooms rm ON rm.id=cb.room_id WHERE cb.id=?'],
        'shelf' => ['rack_id', 'SELECT rm.registry_code FROM fm_storage_racks rk JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id JOIN fm_storage_rooms rm ON rm.id=cb.room_id WHERE rk.id=?'],
        'box' => ['shelf_id', 'SELECT rm.registry_code FROM fm_storage_shelves sh JOIN fm_storage_racks rk ON rk.id=sh.rack_id JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id JOIN fm_storage_rooms rm ON rm.id=cb.room_id WHERE sh.id=?'],
    ];
    if ($level === 'room') {
        $parentRegistry = $registry;
    } elseif (isset($parentQueries[$level])) {
        [$parentField, $parentSql] = $parentQueries[$level];
        $parentId = (int)($_POST[$parentField] ?? 0);
        $parentStmt = db()->prepare($parentSql);
        $parentStmt->execute([$parentId]);
        $parentRegistry = fm_normalize_registry((string)$parentStmt->fetchColumn());
    } else {
        $parentRegistry = '';
    }
    if ($code === '' || !in_array($parentRegistry, $registries, true)
        || !fm_can('fm.storage.manage', $parentRegistry, $user)) {
        $notice = 'A code and an authorised registry are required.';
    } else {
        try {
            switch ($level) {
                case 'room':
                    db()->prepare("INSERT INTO fm_storage_rooms (registry_code,code,name,building,capacity) VALUES (?,?,?,?,?)")
                        ->execute([$registry, $code, $label ?: $code, trim((string)($_POST['building'] ?? '')) ?: null, $capacity]);
                    break;
                case 'cabinet':
                    db()->prepare("INSERT INTO fm_storage_cabinets (room_id,code,label,capacity) VALUES (?,?,?,?)")
                        ->execute([$parentId, $code, $label ?: null, $capacity]);
                    break;
                case 'rack':
                    db()->prepare("INSERT INTO fm_storage_racks (cabinet_id,code,capacity) VALUES (?,?,?)")
                        ->execute([$parentId, $code, $capacity]);
                    break;
                case 'shelf':
                    db()->prepare("INSERT INTO fm_storage_shelves (rack_id,code,capacity) VALUES (?,?,?)")
                        ->execute([$parentId, $code, $capacity]);
                    break;
                case 'box':
                    db()->prepare("INSERT INTO fm_storage_boxes (shelf_id,code,label,capacity) VALUES (?,?,?,?)")
                        ->execute([$parentId, $code, $label ?: null, $capacity]);
                    break;
                default:
                    throw new RuntimeException('Unknown storage level.');
            }
            $notice = ucfirst($level) . ' created.';
            fm_audit('Storage unit created', 'storage', 0, $code, 'Level: ' . $level);
        } catch (\Throwable $e) {
            $notice = str_contains($e->getMessage(), 'uq_fm_') ? 'That code already exists at this level.' : 'Could not create the storage unit.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notice = 'You are not authorised to manage storage in these registries.';
}

$rooms = $roomOpts = $cabinetOpts = $rackOpts = $shelfOpts = $capacityRows = [];
if ($registries) {
    $registryIn = implode(',', array_fill(0, count($registries), '?'));
    $roomStmt = db()->prepare("SELECT rm.*, COUNT(DISTINCT cb.id) cabinets, COUNT(DISTINCT rk.id) racks,
                             COUNT(DISTINCT sh.id) shelves, COUNT(DISTINCT b.id) boxes
                      FROM fm_storage_rooms rm
                      LEFT JOIN fm_storage_cabinets cb ON cb.room_id=rm.id
                      LEFT JOIN fm_storage_racks rk ON rk.cabinet_id=cb.id
                      LEFT JOIN fm_storage_shelves sh ON sh.rack_id=rk.id
                      LEFT JOIN fm_storage_boxes b ON b.shelf_id=sh.id
                      WHERE rm.registry_code IN ($registryIn)
                      GROUP BY rm.id ORDER BY rm.registry_code, rm.code");
    $roomStmt->execute($registries);
    $rooms = $roomStmt->fetchAll();

    $roomOptStmt = db()->prepare("SELECT rm.id, rm.code, rm.registry_code FROM fm_storage_rooms rm
                                  WHERE rm.registry_code IN ($registryIn) ORDER BY rm.registry_code, rm.code");
    $roomOptStmt->execute($registries);
    $roomOpts = $roomOptStmt->fetchAll();
    $cabinetStmt = db()->prepare("SELECT cb.id, cb.code, rm.code room_code FROM fm_storage_cabinets cb
                                  JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                                  WHERE rm.registry_code IN ($registryIn) ORDER BY rm.code, cb.code");
    $cabinetStmt->execute($registries);
    $cabinetOpts = $cabinetStmt->fetchAll();
    $rackStmt = db()->prepare("SELECT rk.id, rk.code, cb.code cabinet_code, rm.code room_code
                               FROM fm_storage_racks rk JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                               JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                               WHERE rm.registry_code IN ($registryIn) ORDER BY rm.code, cb.code, rk.code");
    $rackStmt->execute($registries);
    $rackOpts = $rackStmt->fetchAll();
    $shelfStmt = db()->prepare("SELECT sh.id, sh.code, rk.code rack_code, cb.code cabinet_code, rm.code room_code
                                FROM fm_storage_shelves sh JOIN fm_storage_racks rk ON rk.id=sh.rack_id
                                JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
                                JOIN fm_storage_rooms rm ON rm.id=cb.room_id
                                WHERE rm.registry_code IN ($registryIn) ORDER BY rm.code, cb.code, rk.code, sh.code");
    $shelfStmt->execute($registries);
    $shelfOpts = $shelfStmt->fetchAll();

    $capacityStmt = db()->prepare("SELECT b.id, b.code box_code, b.capacity,
        rm.registry_code, rm.code room_code, cb.code cabinet_code, rk.code rack_code, sh.code shelf_code,
        COUNT(inv.file_id) used
    FROM fm_storage_boxes b
    JOIN fm_storage_shelves sh ON sh.id=b.shelf_id
    JOIN fm_storage_racks rk ON rk.id=sh.rack_id
    JOIN fm_storage_cabinets cb ON cb.id=rk.cabinet_id
    JOIN fm_storage_rooms rm ON rm.id=cb.room_id
    LEFT JOIN fm_file_inventory inv ON inv.current_box_id=b.id
    WHERE rm.registry_code IN ($registryIn)
    GROUP BY b.id ORDER BY b.capacity IS NULL, (b.capacity - COUNT(inv.file_id)) ASC
    LIMIT 100");
    $capacityStmt->execute($registries);
    $capacityRows = $capacityStmt->fetchAll();
}

fm_page_start('Storage Hierarchy', 'storage', $user);
fm_heading('Physical Storage Hierarchy',
    'REGISTRY → ROOM → CABINET → RACK → SHELF → BOX → FILE. Home and current addresses are stored separately for every file.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'Could not') || str_contains($notice,'required') || str_contains($notice,'exists') ? 'fm-alert-error' : 'fm-alert-success' ?>"><?= e($notice) ?></div><?php endif; ?>

<?php if ($canManage): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Create storage unit</h2></div>
  <div class="fm-card-body">
    <form method="post" action="/file/storage.php">
      <?= csrf_field() ?>
      <div class="fm-form-grid">
        <div class="fm-field"><label for="level">Level *</label>
          <select class="fm-control" id="level" name="level">
            <option value="room">Room</option><option value="cabinet">Cabinet</option>
            <option value="rack">Rack</option><option value="shelf">Shelf</option><option value="box">Box</option>
          </select></div>
        <div class="fm-field" id="f-registry"><label for="registry_code">Registry *</label>
          <select class="fm-control" id="registry_code" name="registry_code">
            <?php foreach ($registries as $code): ?><option value="<?= e($code) ?>"><?= e(fm_registry_name($code)) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fm-field" id="f-room" style="display:none"><label for="room_id">Parent room</label>
          <select class="fm-control" id="room_id" name="room_id"><?php foreach ($roomOpts as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['registry_code'].' / '.$o['code']) ?></option><?php endforeach; ?></select></div>
        <div class="fm-field" id="f-cabinet" style="display:none"><label for="cabinet_id">Parent cabinet</label>
          <select class="fm-control" id="cabinet_id" name="cabinet_id"><?php foreach ($cabinetOpts as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['room_code'].' / '.$o['code']) ?></option><?php endforeach; ?></select></div>
        <div class="fm-field" id="f-rack" style="display:none"><label for="rack_id">Parent rack</label>
          <select class="fm-control" id="rack_id" name="rack_id"><?php foreach ($rackOpts as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['room_code'].' / '.$o['cabinet_code'].' / '.$o['code']) ?></option><?php endforeach; ?></select></div>
        <div class="fm-field" id="f-shelf" style="display:none"><label for="shelf_id">Parent shelf</label>
          <select class="fm-control" id="shelf_id" name="shelf_id"><?php foreach ($shelfOpts as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['room_code'].' / '.$o['cabinet_code'].' / '.$o['rack_code'].' / '.$o['code']) ?></option><?php endforeach; ?></select></div>
        <div class="fm-field"><label for="code">Code *</label><input class="fm-control" id="code" name="code" required></div>
        <div class="fm-field"><label for="label">Label / name</label><input class="fm-control" id="label" name="label"></div>
        <div class="fm-field"><label for="capacity">Capacity (files)</label><input class="fm-control" type="number" min="0" id="capacity" name="capacity"></div>
        <div class="fm-field" id="f-building" style="display:none"><label for="building">Building</label><input class="fm-control" id="building" name="building"></div>
      </div>
      <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Create unit</button></div>
    </form>
  </div>
</section>
<script>
function fmStorageFields(){
  var v=document.getElementById('level').value;
  ['registry','room','cabinet','rack','shelf','building'].forEach(function(k){
    var el=document.getElementById('f-'+k);
    if(el) el.style.display = (k==='registry' && v==='room') || (k==='room' && v==='cabinet') ||
      (k==='cabinet' && v==='rack') || (k==='rack' && v==='shelf') || (k==='shelf' && v==='box') ||
      (k==='building' && v==='room') ? 'flex' : 'none';
  });
  document.getElementById('registry_code').required = v==='room';
}
document.getElementById('level')?.addEventListener('change',fmStorageFields);
fmStorageFields();
</script>
<?php endif; ?>

<section class="fm-card">
  <div class="fm-card-head"><h2>Registry structure</h2></div>
  <div class="fm-card-body tight">
    <?php if (!$rooms): ?><div class="fm-empty"><strong>No storage structure defined</strong>Create rooms, cabinets, racks, shelves and boxes to track physical locations.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Registry</th><th>Room</th><th>Building</th><th>Cabinets</th><th>Racks</th><th>Shelves</th><th>Boxes</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($rooms as $r): ?>
        <tr><td><?= e(fm_registry_name((string)$r['registry_code'])) ?></td>
          <td><strong><?= e((string)$r['code']) ?></strong> <?= $r['name'] !== $r['code'] ? '— ' . e((string)$r['name']) : '' ?></td>
          <td><?= e((string)($r['building'] ?: '—')) ?></td>
          <td class="num"><?= (int)$r['cabinets'] ?></td><td class="num"><?= (int)$r['racks'] ?></td>
          <td class="num"><?= (int)$r['shelves'] ?></td><td class="num"><?= (int)$r['boxes'] ?></td>
          <td><?= $r['active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-slate">Inactive</span>' ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<section class="fm-card">
  <div class="fm-card-head"><h2>Available space</h2><span class="badge badge-slate">Boxes with remaining capacity</span></div>
  <div class="fm-card-body tight">
    <?php if (!$capacityRows): ?><div class="fm-empty">No boxes with a defined capacity.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Registry</th><th>Full address</th><th>Capacity</th><th>Occupied</th><th>Free</th></tr></thead>
      <tbody><?php foreach ($capacityRows as $b):
        $free = $b['capacity'] === null ? null : (int)$b['capacity'] - (int)$b['used'];
      ?>
        <tr><td><?= e(fm_registry_name((string)$b['registry_code'])) ?></td>
          <td style="font-size:12px"><?= e(fm_registry_name((string)$b['registry_code']).' / '.$b['room_code'].' / '.$b['cabinet_code'].' / '.$b['rack_code'].' / '.$b['shelf_code'].' / '.$b['box_code']) ?></td>
          <td class="num"><?= $b['capacity'] === null ? '—' : (int)$b['capacity'] ?></td>
          <td class="num"><?= (int)$b['used'] ?></td>
          <td class="num"><?= $free === null ? '—' : '<span class="badge '.($free>0?'badge-green':'badge-red').'">'.$free.'</span>' ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
