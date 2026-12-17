<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
$user = require_login();
$page = 'employees';
$page_title = 'Personnel';
$pdo = db();
[$scopeW, $scopeP] = scope_where($user, 'e');

/* ── Photo upload helper ── */
function handle_photo_upload(): ?string {
    if (empty($_FILES['photo']['name'])) return null;
    $f = $_FILES['photo'];
    if ($f['error'] !== UPLOAD_ERR_OK) return null;
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','gif'])) return null;
    $dir = __DIR__ . '/uploads/photos/';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = 'photo_' . uniqid() . '.' . $ext;
    move_uploaded_file($f['tmp_name'], $dir . $name);
    return $name;
}

/* ── POST handler ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (in_array($action, ['create','update'], true)) {
        $sno   = trim($_POST['service_no'] ?? '');
        $name  = trim($_POST['full_name']  ?? '');
        $rank  = trim($_POST['rank']       ?? '');
        $gender= $_POST['gender'] ?? 'M';
        $phone = trim($_POST['phone']      ?? '');
        $email = trim($_POST['email']      ?? '');
        $dir   = trim($_POST['directorate']?? '');
        $unit  = trim($_POST['unit']       ?? '');

        $pId = (int)($_POST['post_id']     ?? 0) ?: null;
        $sId = (int)($_POST['station_id']   ?? 0) ?: null;
        $dId = (int)($_POST['division_id']  ?? 0) ?: null;
        $rId = (int)($_POST['region_id']    ?? 0) ?: null;

        // Functional heads may only add/edit personnel within their own
        // directorate (and unit, for a unit commander).
        if (in_array($user['role'], ['directorate_commander','unit_commander'], true)) {
            if (($user['directorate_name'] ?? '') === '') {
                flash('err','Your account has no directorate scope.'); header('Location:/employees.php'); exit;
            }
            $dir = (string)$user['directorate_name'];
            if ($user['role'] === 'unit_commander') {
                if (($user['unit_name'] ?? '') === '') {
                    flash('err','Your account has no unit scope.'); header('Location:/employees.php'); exit;
                }
                $unit = (string)$user['unit_name'];
            }
        }

        // Posting & assignment is optional, but when a deeper level is picked the
        // chain above it is derived so the record always stays consistent.
        if ($pId) {
            $chain = $pdo->prepare("SELECT s.id AS station_id, s.division_id, d.region_id FROM posts p JOIN stations s ON s.id=p.station_id JOIN divisions d ON d.id=s.division_id WHERE p.id=?");
            $chain->execute([$pId]); $ch = $chain->fetch();
            if (!$ch) { flash('err', 'Invalid post selected.'); header('Location:/employees.php'); exit; }
            $sId = (int)$ch['station_id']; $dId = (int)$ch['division_id']; $rId = (int)$ch['region_id'];
        } elseif ($sId) {
            $chain = $pdo->prepare("SELECT d.id AS division_id, d.region_id FROM stations s JOIN divisions d ON d.id=s.division_id WHERE s.id=?");
            $chain->execute([$sId]); $ch = $chain->fetch();
            if ($ch) { $dId = (int)$ch['division_id']; $rId = (int)$ch['region_id']; }
        } elseif ($dId) {
            $rId = (int)$pdo->query("SELECT region_id FROM divisions WHERE id=".(int)$dId)->fetchColumn() ?: null;
        }
        // Non-admins may only place personnel at their own command level.
        if (!is_superadmin($user)) {
            if (in_array($user['role'], ['directorate_commander','unit_commander'], true)) {
                // Functional heads manage personnel by directorate/unit, not geography:
                // they have no posting selects, so never wipe an existing placement.
                if ($action === 'update') {
                    $id = (int)$_POST['id'];
                    $cur = $pdo->prepare("SELECT post_id, station_id, division_id, region_id FROM employees e WHERE e.id=? AND $scopeW");
                    $cur->execute(array_merge([$id], $scopeP));
                    $geo = $cur->fetch();
                    if ($geo) {
                        if (!$pId) $pId = (int)($geo['post_id']    ?? 0) ?: null;
                        if (!$sId) $sId = (int)($geo['station_id'] ?? 0) ?: null;
                        if (!$dId) $dId = (int)($geo['division_id']?? 0) ?: null;
                        if (!$rId) $rId = (int)($geo['region_id']  ?? 0) ?: null;
                    }
                } else {
                    $pId=$sId=$dId=$rId=null;
                }
            } else {
                $scopeLvl = $user['post_id'] ? 'post' : ($user['station_id'] ? 'station' : ($user['division_id'] ? 'division' : 'region'));
                $scopeId  = $user['post_id'] ?: $user['station_id'] ?: $user['division_id'] ?: $user['region_id'];
                $deep = $pId ?? $sId ?? $dId ?? $rId;
                $ok = match($scopeLvl) {
                    'region'   => $rId !== null && (int)$rId === (int)$scopeId,
                    'division' => $dId !== null && (int)$dId === (int)$scopeId,
                    'station'  => $sId !== null && (int)$sId === (int)$scopeId,
                    'post'     => $pId !== null && (int)$pId === (int)$scopeId,
                    default    => false,
                };
                if (!$ok) { $pId=$sId=$dId=$rId=null; }
            }
        }

        $photo = handle_photo_upload();

        try {
            if ($action === 'create') {
                $pdo->prepare("INSERT INTO employees (service_no,full_name,gender,rank,directorate,unit,region_id,division_id,station_id,post_id,email,phone,photo_path) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$sno,$name,$gender,$rank,$dir,$unit,$rId,$dId,$sId,$pId,$email,$phone,$photo]);
                log_activity('Add Personnel', 'employee', personnel_label(['service_no'=>$sno,'rank'=>$rank,'full_name'=>$name]), (int)$pdo->lastInsertId(), "File/Force No: {$sno}");
                flash('msg','Personnel record created successfully.');
            } else {
                $id = (int)$_POST['id'];
                if ($photo) {
                    $pdo->prepare("UPDATE employees SET service_no=?,full_name=?,gender=?,rank=?,directorate=?,unit=?,region_id=?,division_id=?,station_id=?,post_id=?,email=?,phone=?,photo_path=? WHERE id=?")
                        ->execute([$sno,$name,$gender,$rank,$dir,$unit,$rId,$dId,$sId,$pId,$email,$phone,$photo,$id]);
                } else {
                    $pdo->prepare("UPDATE employees SET service_no=?,full_name=?,gender=?,rank=?,directorate=?,unit=?,region_id=?,division_id=?,station_id=?,post_id=?,email=?,phone=? WHERE id=?")
                        ->execute([$sno,$name,$gender,$rank,$dir,$unit,$rId,$dId,$sId,$pId,$email,$phone,$id]);
                }
                log_activity('Edit Personnel', 'employee', personnel_label(['service_no'=>$sno,'rank'=>$rank,'full_name'=>$name]), $id);
                flash('msg','Record updated successfully.');
            }
        } catch (\PDOException $ex) {
            $msg = (str_contains($ex->getMessage(),'UNIQUE') && str_contains($ex->getMessage(),'service_no'))
                ? "Force/File number '{$sno}' is already in use."
                : 'Could not save: '.$ex->getMessage();
            flash('err', $msg);
        }

    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $emp = $pdo->prepare("SELECT service_no, full_name, rank FROM employees WHERE id=? AND $scopeW");
        $emp->execute(array_merge([$id], $scopeP)); $empRow = $emp->fetch();
        $pdo->prepare("DELETE FROM employees WHERE id=? AND $scopeW")->execute(array_merge([$id], $scopeP));
        if ($empRow) log_activity('Remove Personnel', 'employee', personnel_label($empRow), $id);
        flash('msg','Personnel record removed.');
    }

    header('Location:/employees.php'); exit;
}

/* ── Filters, search, sort & paging ── */
$search    = trim($_GET['q'] ?? '');
$fRegion   = (int)($_GET['region_id'] ?? 0);
$fDivision = (int)($_GET['division_id'] ?? 0);
$fStation  = (int)($_GET['station_id'] ?? 0);
$fPost     = (int)($_GET['post_id'] ?? 0);
$fDir      = trim($_GET['directorate'] ?? '');
$fUnit     = trim($_GET['unit'] ?? '');
$sort      = $_GET['sort'] ?? '';
$perPage   = 10;
$pageNum   = max(1, (int)($_GET['pg'] ?? 1));

$where  = "e.active=1 AND $scopeW";
$params = $scopeP;
if ($search !== '') {
    $where .= ' AND (e.full_name LIKE ? OR e.service_no LIKE ? OR e.rank LIKE ? OR e.directorate LIKE ? OR e.unit LIKE ?)';
    $s = "%$search%";
    array_push($params, $s, $s, $s, $s, $s);
}
if ($fRegion)   { $where .= ' AND e.region_id = ?';   $params[] = $fRegion; }
if ($fDivision) { $where .= ' AND e.division_id = ?'; $params[] = $fDivision; }
if ($fStation)  { $where .= ' AND e.station_id = ?';  $params[] = $fStation; }
if ($fPost)     { $where .= ' AND e.post_id = ?';     $params[] = $fPost; }
if ($fDir !== '')  { $where .= ' AND e.directorate = ?'; $params[] = $fDir; }
if ($fUnit !== '') { $where .= ' AND e.unit = ?';        $params[] = $fUnit; }

$cnt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $where");
$cnt->execute($params);
$totalFiltered = (int)$cnt->fetchColumn();
$pages   = max(1, (int)ceil($totalFiltered / $perPage));
$pageNum = min($pageNum, $pages);
$offset  = ($pageNum - 1) * $perPage;
$start   = $totalFiltered ? $offset + 1 : 0;
$end     = min($offset + $perPage, $totalFiltered);

$orderBy = match($sort) {
    'name'        => 'e.full_name, e.service_no',
    'service_no'  => 'e.service_no, e.full_name',
    'rank'        => personnel_order_sql('e'),
    'directorate' => 'e.directorate, e.unit, ' . personnel_order_sql('e'),
    'region'      => 'rg.name, dv.name, st.name, pt.name, ' . personnel_order_sql('e'),
    default       => personnel_order_sql('e'),
};

$stmt = $pdo->prepare("SELECT e.id, e.service_no, e.full_name, e.gender, e.rank, e.directorate, e.unit,
                              e.email, e.phone, e.photo_path,
                              rg.name AS region_name, dv.name AS division_name,
                              st.name AS station_name, pt.name AS post_name,
                              e.region_id, e.division_id, e.station_id, e.post_id
                       FROM employees e
                       LEFT JOIN regions   rg ON rg.id=e.region_id
                       LEFT JOIN divisions dv ON dv.id=e.division_id
                       LEFT JOIN stations  st ON st.id=e.station_id
                       LEFT JOIN posts     pt ON pt.id=e.post_id
                       WHERE $where
                       ORDER BY $orderBy
                       LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$employees = $stmt->fetchAll();

/* Filter option lists (values actually present in the visible scope) */
$filterDirs = [];
try {
    $fd = $pdo->prepare("SELECT DISTINCT e.directorate FROM employees e
                         WHERE e.active=1 AND $scopeW AND e.directorate IS NOT NULL AND e.directorate <> ''
                         ORDER BY e.directorate");
    $fd->execute($scopeP);
    $filterDirs = $fd->fetchAll(PDO::FETCH_COLUMN);
} catch (\Throwable $e) { $filterDirs = []; }

$filterUnits = [];
try {
    $fu = $pdo->prepare("SELECT DISTINCT e.directorate, e.unit FROM employees e
                         WHERE e.active=1 AND $scopeW AND e.unit IS NOT NULL AND e.unit <> ''
                         ORDER BY e.directorate, e.unit");
    $fu->execute($scopeP);
    $filterUnits = $fu->fetchAll();
} catch (\Throwable $e) { $filterUnits = []; }

$hasFilters = $search !== '' || $fRegion || $fDivision || $fStation || $fPost
    || $fDir !== '' || $fUnit !== '' || $sort !== '';
$qsBase = http_build_query(array_filter([
    'q' => $search, 'region_id' => $fRegion ?: null, 'division_id' => $fDivision ?: null,
    'station_id' => $fStation ?: null, 'post_id' => $fPost ?: null,
    'directorate' => $fDir, 'unit' => $fUnit, 'sort' => $sort,
], fn($v) => $v !== null && $v !== ''));
$pageUrl = fn(int $n): string => '/employees.php?' . ($qsBase ? $qsBase . '&' : '') . 'pg=' . $n;

/* ── Edit / View mode ── */
$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editing = null;
if ($editId) {
    $s = $pdo->prepare("SELECT e.* FROM employees e WHERE e.id=? AND $scopeW");
    $s->execute(array_merge([$editId], $scopeP));
    $editing = $s->fetch() ?: null;
}

$viewId  = isset($_GET['view']) ? (int)$_GET['view'] : 0;
$viewing = null;
$transferHistory = [];
if ($viewId) {
    $s = $pdo->prepare("SELECT e.*, rg.name AS region_name, dv.name AS division_name, st.name AS station_name, pt.name AS post_name FROM employees e LEFT JOIN regions rg ON rg.id=e.region_id LEFT JOIN divisions dv ON dv.id=e.division_id LEFT JOIN stations st ON st.id=e.station_id LEFT JOIN posts pt ON pt.id=e.post_id WHERE e.id=? AND $scopeW");
    $s->execute(array_merge([$viewId], $scopeP));
    $viewing = $s->fetch() ?: null;
    if ($viewing) {
        // Personnel transfer records from one place to another
        $tx = $pdo->prepare(
            "SELECT t.*,
                    fr.name AS from_region, fdv.name AS from_division, fst.name AS from_station, fpt.name AS from_post,
                    tr.name AS to_region, tdv.name AS to_division, tst.name AS to_station, tpt.name AS to_post,
                    fd.name AS from_dir, fu.name AS from_unit, td.name AS to_dir, tu.name AS to_unit
             FROM transfers t
             LEFT JOIN regions   fr  ON fr.id=t.from_region_id
             LEFT JOIN divisions fdv ON fdv.id=t.from_division_id
             LEFT JOIN stations  fst ON fst.id=t.from_station_id
             LEFT JOIN posts     fpt ON fpt.id=t.from_post_id
             LEFT JOIN regions   tr  ON tr.id=t.to_region_id
             LEFT JOIN divisions tdv ON tdv.id=t.to_division_id
             LEFT JOIN stations  tst ON tst.id=t.to_station_id
             LEFT JOIN posts     tpt ON tpt.id=t.to_post_id
             LEFT JOIN directorates fd ON fd.id=t.from_directorate_id
             LEFT JOIN units     fu  ON fu.id=t.from_unit_id
             LEFT JOIN directorates td ON td.id=t.to_directorate_id
             LEFT JOIN units     tu  ON tu.id=t.to_unit_id
             WHERE t.employee_id=?
             ORDER BY t.requested_at DESC
             LIMIT 12"
        );
        $tx->execute([$viewId]);
        $transferHistory = $tx->fetchAll();
    }
}

/* ── Posting & assignment hierarchy (cascading Region › Division › Station › Post) ── */
// Everything is fetched for superadmin; commanders only see their own command.
$hier = [
    'regions'   => $pdo->query("SELECT id, name FROM regions ORDER BY name")->fetchAll(),
    'divisions' => $pdo->query("SELECT id, region_id, name FROM divisions ORDER BY name")->fetchAll(),
    'stations'  => $pdo->query("SELECT id, division_id, name FROM stations ORDER BY name")->fetchAll(),
    'posts'     => $pdo->query("SELECT id, station_id, name FROM posts ORDER BY name")->fetchAll(),
];
if (!is_superadmin($user)) {
    $scoped = match($user['role']) {
        'regional_commander' => fn(int $rid, int $did, int $sid, int $pId): bool => $rid === (int)$user['region_id'],
        'division_commander' => fn(int $rid, int $did, int $sid, int $pId): bool => $did === (int)$user['division_id'],
        'station_commander'  => fn(int $rid, int $did, int $sid, int $pId): bool => $sid === (int)$user['station_id'],
        default              => fn(int $rid, int $did, int $sid, int $pId): bool => $pId === (int)$user['post_id'],
    };
    $divToReg = array_column($hier['divisions'], 'region_id', 'id');
    $staToDiv = array_column($hier['stations'], 'division_id', 'id');
    $posToSta = array_column($hier['posts'], 'station_id', 'id');
    $keepReg = $keepDiv = $keepSta = $keepPos = [];
    foreach ($hier['posts']    as $p) if ($scoped($divToReg[$staToDiv[$p['station_id']]] ?? 0, $staToDiv[$p['station_id']] ?? 0, $p['station_id'], $p['id'])) $keepPos[$p['id']] = true;
    foreach ($hier['stations'] as $s) if ($scoped($divToReg[$s['division_id']] ?? 0, $s['division_id'], $s['id'], 0)) $keepSta[$s['id']] = true;
    foreach ($hier['divisions'] as $d) if ($scoped($d['region_id'], $d['id'], 0, 0)) $keepDiv[$d['id']] = true;
    foreach ($hier['regions']  as $r) if ($scoped($r['id'], 0, 0, 0)) $keepReg[$r['id']] = true;
    $hier['regions']   = array_values(array_filter($hier['regions'],   fn($r) => isset($keepReg[$r['id']])));
    $hier['divisions'] = array_values(array_filter($hier['divisions'], fn($d) => isset($keepDiv[$d['id']])));
    $hier['stations']  = array_values(array_filter($hier['stations'],  fn($s) => isset($keepSta[$s['id']])));
    $hier['posts']     = array_values(array_filter($hier['posts'],     fn($p) => isset($keepPos[$p['id']])));
}

$ranks = rank_options($pdo);
try {
    $directorates = $pdo->query("SELECT name FROM directorates WHERE active=1 ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    $dirUnits     = $pdo->query("SELECT u.name, d.name AS dir_name FROM units u JOIN directorates d ON d.id=u.directorate_id WHERE u.active=1 ORDER BY d.name, u.name")->fetchAll();
} catch (\Throwable $e) {
    $directorates = ['Operations','Criminal Investigations','Special Branch','Traffic','Fire Brigade','Marine','Administration','Finance','Human Resource','Training','Logistics','Media','Legal','ICT','Other'];
    $dirUnits     = [];
}

include __DIR__ . '/../includes/header.php';
?>

<!-- ════════════════════════════ PAGE HEADER ════════════════════════════ -->
<div class="page-header">
  <div>
    <h1>Personnel</h1>
    <div class="desc"><?= is_superadmin($user) ? 'All force personnel' : e(user_scope_label($user)) ?> — <?= number_format($totalFiltered) ?> record(s)</div>
  </div>
  <div class="action-bar">

    <!-- SEARCH -->
    <div class="panel-wrap">
      <button class="btn-icon bi-secondary" data-panel="panel-search" title="Search personnel"><?= ICO_SEARCH ?></button>
      <div class="panel-drop" id="panel-search">
        <h4><?= ICO_SEARCH ?> Search Personnel</h4>
        <form method="get" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">
          <div class="form-group" style="flex:1;min-width:200px"><label>Keyword</label>
            <input type="text" name="q" value="<?= e($search) ?>" autofocus placeholder="File/force no, rank, name, directorate…">
          </div>
          <button class="btn-icon bi-primary" type="submit" title="Search"><?= ICO_SEARCH ?></button>
          <?php if ($search): ?>
          <a class="btn-icon bi-secondary" href="/employees.php" title="Clear"><?= ICO_CANCEL ?></a>
          <?php endif; ?>
        </form>
        <?php if ($search): ?><div style="margin-top:8px;font-size:12px;color:var(--muted)"><?= number_format($totalFiltered) ?> result(s) for "<strong><?= e($search) ?></strong>"</div><?php endif; ?>
      </div>
    </div>

    <!-- EXPORT -->
    <div class="panel-wrap">
      <button class="btn-icon bi-secondary" data-panel="panel-export" title="Export personnel" style="gap:6px;padding:0 14px;width:auto;font-size:12px;font-weight:600">
        <?= ICO_DL ?><span>Export</span>
      </button>
      <div class="panel-drop" id="panel-export" style="min-width:340px">
        <h4><?= ICO_DL ?> Export Personnel</h4>
        <form method="post" action="/export-personnel.php" target="_blank">
  <?= csrf_field() ?>
          <input type="hidden" name="q" value="<?= e($search) ?>">
          <?php foreach (['region_id'=>$fRegion, 'division_id'=>$fDivision, 'station_id'=>$fStation, 'post_id'=>$fPost] as $fk=>$fv): ?>
          <?php if ($fv): ?><input type="hidden" name="<?= $fk ?>" value="<?= (int)$fv ?>"><?php endif; ?>
          <?php endforeach; ?>
          <?php if ($fDir !== ''): ?><input type="hidden" name="directorate" value="<?= e($fDir) ?>"><?php endif; ?>
          <?php if ($fUnit !== ''): ?><input type="hidden" name="unit" value="<?= e($fUnit) ?>"><?php endif; ?>
          <div class="form-group" style="margin-bottom:12px"><label>Format</label>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:4px">
              <?php foreach (['csv'=>'CSV','excel'=>'Excel','pdf'=>'Print / PDF'] as $k=>$lbl): ?>
              <label style="display:flex;align-items:center;gap:5px;font-size:13px;text-transform:none;letter-spacing:0;font-weight:500;cursor:pointer">
                <input type="radio" name="format" value="<?= $k ?>" <?= $k==='csv'?'checked':'' ?>> <?= $lbl ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:14px"><label>Columns to export</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px 14px;margin-top:6px">
              <?php foreach ([
                'service_no'=>'File/Force No','rank'=>'Rank','full_name'=>'Full Name',
                'gender'=>'Gender','directorate'=>'Directorate','unit'=>'Unit',
                'region_name'=>'Region','division_name'=>'Division','station_name'=>'Station',
                'post_name'=>'Post','email'=>'Email','phone'=>'Phone',
              ] as $col=>$colLabel): ?>
              <label style="display:flex;align-items:center;gap:5px;font-size:12px;text-transform:none;letter-spacing:0;font-weight:400;cursor:pointer">
                <input type="checkbox" name="cols[]" value="<?= $col ?>" checked> <?= $colLabel ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
          <button class="btn-icon bi-gold bi-lg" type="submit" style="width:auto;padding:0 20px;gap:8px;font-size:13px;font-weight:600">
            <?= ICO_DL ?> <span>Export Personnel</span>
          </button>
        </form>
      </div>
    </div>

    <!-- BULK UPLOAD -->
    <div class="panel-wrap">
      <button class="btn-icon bi-secondary" data-panel="panel-bulk" title="Bulk import personnel">
        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
      </button>
      <div class="panel-drop" id="panel-bulk" style="min-width:360px;right:0">
        <h4>
          <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;vertical-align:-2px;margin-right:4px"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          Bulk Import Personnel
        </h4>
        <p style="font-size:12px;color:var(--muted);margin:0 0 14px">Upload a CSV file to add multiple personnel records at once. Download the template first to see the required format.</p>
        <a href="/bulk-import.php?tpl=1" class="btn-icon bi-secondary bi-lg" style="width:100%;justify-content:center;text-decoration:none;margin-bottom:14px;gap:8px;font-size:12px;font-weight:600">
          <?= ICO_DL ?> <span>Download CSV Template</span>
        </a>
        <form method="post" action="/bulk-import.php" enctype="multipart/form-data" target="_blank">
  <?= csrf_field() ?>
          <div class="drop-zone" id="bulk-drop-zone" onclick="document.getElementById('bulk-file').click()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
            <p><strong>Click to choose</strong> or drag &amp; drop your CSV file here</p>
            <p id="bulk-file-name" style="margin-top:8px;font-weight:600;color:var(--primary);display:none"></p>
          </div>
          <input type="file" id="bulk-file" name="csv_file" accept=".csv,text/csv" style="display:none">
          <button class="btn-icon bi-primary bi-lg" type="submit" style="width:100%;justify-content:center;margin-top:12px;gap:8px;font-size:12px;font-weight:600">
            <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Import Personnel</span>
          </button>
        </form>
      </div>
    </div>

    <!-- ADD BUTTON — opens modal -->
    <button class="btn-icon bi-primary" id="btn-open-modal"
      title="<?= $editing ? 'Edit: '.e($editing['full_name']) : 'Add New Personnel' ?>"
      style="gap:6px;padding:0 14px;width:auto;font-size:12px;font-weight:600"
    >
      <?= $editing ? ICO_EDIT : ICO_PLUS ?>
      <span><?= $editing ? 'Edit Record' : 'Add Personnel' ?></span>
    </button>

  </div>
</div>

<?php if ($m=flash('msg')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>
<?php if ($m=flash('err')): ?><div class="alert alert-error"><?= e($m) ?></div><?php endif; ?>
<?php if ($search): ?><div class="alert" style="background:var(--navy-50);border:1px solid var(--border);border-radius:8px;padding:10px 14px;font-size:13px">Search: <strong><?= e($search) ?></strong> — <?= number_format($totalFiltered) ?> result(s) &nbsp;<a href="/employees.php" style="color:var(--primary)">Clear</a></div><?php endif; ?>

<!-- ════════════════════════════ DETAIL VIEW PANEL ════════════════════════════ -->
<?php if ($viewing): ?>
<div class="card" style="border-left:4px solid var(--primary);margin-bottom:16px">
  <div class="chr">
    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
      <div style="width:72px;height:72px;border-radius:10px;overflow:hidden;border:2px solid var(--border);background:var(--navy-50);flex-shrink:0;display:flex;align-items:center;justify-content:center">
        <?php if (!empty($viewing['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$viewing['photo_path'])): ?>
          <img src="<?= e(photo_url($viewing['photo_path'], 480)) ?>" alt="Photo" style="width:100%;height:100%;object-fit:cover">
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" width="32" height="32"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        <?php endif; ?>
      </div>
      <div>
        <div style="font-family:monospace;font-size:12px;color:var(--muted);margin-bottom:2px"><?= e($viewing['service_no']) ?></div>
        <h3 style="margin:0 0 3px"><?= e(trim($viewing['rank'].' '.$viewing['full_name'])) ?></h3>
        <div style="font-size:12px;color:var(--muted)"><?= $viewing['gender']==='M'?'Male':'Female' ?></div>
      </div>
    </div>
    <a class="btn-icon bi-secondary bi-sm" href="/employees.php<?= $search?'?q='.urlencode($search):'' ?>" title="Close"><?= ICO_CANCEL ?></a>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin-bottom:16px">
    <?php foreach ([
      'Directorate'=>$viewing['directorate']??'—','Unit'=>$viewing['unit']??'—',
      'Region'=>$viewing['region_name']??'—','Division'=>$viewing['division_name']??'—',
      'Station'=>$viewing['station_name']??'—','Post'=>$viewing['post_name']??'—',
      'Email'=>$viewing['email']??'—','Phone'=>$viewing['phone']??'—',
    ] as $lbl=>$val): ?>
    <div style="padding:10px 12px;background:var(--navy-50);border-radius:8px">
      <div style="font-size:10px;text-transform:uppercase;letter-spacing:.8px;color:var(--muted);margin-bottom:2px"><?= $lbl ?></div>
      <div style="font-weight:600;color:var(--navy-800);font-size:13px"><?= e($val) ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php if ($transferHistory): ?>
  <div style="margin-bottom:16px">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px;color:var(--gold)"><path d="M3 12h18"/><path d="M15 6l6 6-6 6"/><path d="M9 6l-6 6 6 6"/></svg>
      <h4 style="margin:0;font-size:13px;color:var(--navy-800)">Transfer &amp; Posting History</h4>
      <span class="badge badge-admin"><?= count($transferHistory) ?></span>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr>
          <th>Date</th><th>From</th><th>To</th><th>Reason</th><th>Status</th><th>Reported</th>
        </tr></thead>
        <tbody>
          <?php foreach ($transferHistory as $th):
            if ($th['transfer_scope']==='hierarchy') {
              $thf = trim(($th['from_region']??'').' › '.($th['from_division']??'').' › '.($th['from_station']??'').' › '.($th['from_post']??''),' › ')?: '—';
              $tht = trim(($th['to_region']??'').' › '.($th['to_division']??'').' › '.($th['to_station']??'').' › '.($th['to_post']??''),' › ')?: '—';
            } else {
              $thf = trim(($th['from_dir']??'—').' › '.($th['from_unit']??'—'),' ›')?: '—';
              $tht = trim(($th['to_dir']??'—').' › '.($th['to_unit']??'—'),' ›')?: '—';
            }
          ?>
          <tr>
            <td style="white-space:nowrap;font-size:12px"><?= e(date('j M y', strtotime($th['effective_date']))) ?></td>
            <td style="font-size:12px;max-width:170px"><?= e($thf) ?></td>
            <td style="font-size:12px;max-width:170px"><strong><?= e($tht) ?></strong></td>
            <td style="font-size:12px;max-width:150px"><?= e($th['reason']??'—') ?></td>
            <td><?= transfer_status_badge($th['status']) ?></td>
            <td><?= transfer_report_badge($th['report_status'] ?? 'pending', !empty($th['awol_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
  <div class="detail-actions">
    <div class="detail-btn-row">
      <a class="btn-icon bi-secondary" href="/employees.php?edit=<?= $viewing['id'] ?><?= $search?'&q='.urlencode($search):'' ?>" title="Edit record"><?= ICO_EDIT ?> <span>Edit Record</span></a>
      <span class="detail-btn-sep" aria-hidden="true"></span>
      <form method="post" style="display:contents" data-confirm="Remove <?= e($viewing['full_name']) ?>? This action cannot be undone." data-confirm-title="Remove personnel record" data-confirm-ok="Remove">
  <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $viewing['id'] ?>">
        <button class="btn-icon bi-danger" type="submit" title="Remove this personnel record"><?= ICO_TRASH ?> <span>Remove</span></button>
      </form>
    </div>
    <form method="post" enctype="multipart/form-data" class="detail-photo-form">
  <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= $viewing['id'] ?>">
      <input type="hidden" name="service_no" value="<?= e($viewing['service_no']) ?>">
      <input type="hidden" name="full_name" value="<?= e($viewing['full_name']) ?>">
      <input type="hidden" name="gender" value="<?= e($viewing['gender']) ?>">
      <input type="hidden" name="rank" value="<?= e($viewing['rank']) ?>">
      <input type="hidden" name="directorate" value="<?= e($viewing['directorate']??'') ?>">
      <input type="hidden" name="unit" value="<?= e($viewing['unit']??'') ?>">
      <input type="hidden" name="post_id" value="<?= (int)$viewing['post_id'] ?>">
      <input type="hidden" name="station_id" value="<?= (int)$viewing['station_id'] ?>">
      <input type="hidden" name="division_id" value="<?= (int)$viewing['division_id'] ?>">
      <input type="hidden" name="region_id" value="<?= (int)$viewing['region_id'] ?>">
      <input type="hidden" name="email" value="<?= e($viewing['email']??'') ?>">
      <input type="hidden" name="phone" value="<?= e($viewing['phone']??'') ?>">
      <div class="detail-photo-head">
        <span class="detail-photo-title">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
          Change Photo
        </span>
        <span class="detail-photo-hint">JPG, PNG or WebP &middot; max 5&nbsp;MB &middot; replaces the current photo</span>
      </div>
      <div class="detail-photo-body">
        <div class="detail-photo-thumb" id="dp-thumb">
          <img id="dp-thumb-img" alt="Current photo" src="<?= (!empty($viewing['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$viewing['photo_path'])) ? e(photo_url($viewing['photo_path'], 320)) : '' ?>" style="<?= (!empty($viewing['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$viewing['photo_path'])) ? '' : 'display:none' ?>">
          <svg id="dp-thumb-ph" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="<?= (!empty($viewing['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$viewing['photo_path'])) ? 'display:none' : '' ?>"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        </div>
        <div class="detail-photo-fields">
          <div class="detail-photo-pick">
            <label class="btn-icon bi-secondary detail-photo-btn" for="detail-photo-input" title="Choose an image from your device">
              <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              Choose File
            </label>
            <input type="file" id="detail-photo-input" name="photo" accept="image/jpeg,image/png,image/webp" class="detail-photo-input">
            <span class="detail-photo-file" id="dp-file">No file selected</span>
          </div>
        </div>
        <div class="detail-photo-actions">
          <button class="btn-icon bi-gold detail-photo-btn" type="submit" id="dp-upload" disabled title="Upload the selected photo"><?= ICO_SAVE ?> <span>Upload Photo</span></button>
        </div>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- ════════════════════════════ FILTER BAR ════════════════════════════ -->
<div class="card filter-card">
  <div class="filter-head">
    <div class="fh-title"><?= ICO_SEARCH ?> Filter Personnel</div>
    <div class="fh-meta"><?= $hasFilters ? 'Filters applied' : 'All staff' ?> · <?= number_format($totalFiltered) ?> record(s)</div>
  </div>
  <form method="get" action="/employees.php" class="filter-bar">
    <div class="filter-field search">
      <label for="flt-q">Search</label>
      <div class="filter-search">
        <?= ICO_SEARCH ?>
        <input type="search" id="flt-q" name="q" value="<?= e($search) ?>" placeholder="Name, file/force no, rank…">
      </div>
    </div>
    <div class="filter-field">
      <label for="flt-region">Region</label>
      <select name="region_id" id="flt-region">
        <option value="">All regions</option>
        <?php foreach ($hier['regions'] as $rg): ?>
        <option value="<?= (int)$rg['id'] ?>" <?= $fRegion===(int)$rg['id']?'selected':'' ?>><?= e($rg['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-division">Division / District</label>
      <select name="division_id" id="flt-division">
        <option value="">All divisions</option>
        <?php foreach ($hier['divisions'] as $dv): ?>
        <option value="<?= (int)$dv['id'] ?>" <?= $fDivision===(int)$dv['id']?'selected':'' ?>><?= e($dv['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-station">Station</label>
      <select name="station_id" id="flt-station">
        <option value="">All stations</option>
        <?php foreach ($hier['stations'] as $st): ?>
        <option value="<?= (int)$st['id'] ?>" <?= $fStation===(int)$st['id']?'selected':'' ?>><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-post">Post</label>
      <select name="post_id" id="flt-post">
        <option value="">All posts</option>
        <?php foreach ($hier['posts'] as $po): ?>
        <option value="<?= (int)$po['id'] ?>" <?= $fPost===(int)$po['id']?'selected':'' ?>><?= e($po['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-directorate">Directorate</label>
      <select name="directorate" id="flt-directorate">
        <option value="">All directorates</option>
        <?php foreach ($filterDirs as $dName): ?>
        <option value="<?= e($dName) ?>" <?= $fDir===$dName?'selected':'' ?>><?= e($dName) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-unit">Unit</label>
      <select name="unit" id="flt-unit">
        <option value="">All units</option>
        <?php foreach ($filterUnits as $u): ?>
        <option value="<?= e($u['unit']) ?>" data-dir="<?= e($u['directorate'] ?? '') ?>" <?= $fUnit===$u['unit']?'selected':'' ?>><?= e($u['unit']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-field">
      <label for="flt-sort">Sort by</label>
      <select name="sort" id="flt-sort">
        <option value="">Default (rank)</option>
        <option value="name" <?= $sort==='name'?'selected':'' ?>>Name (A–Z)</option>
        <option value="service_no" <?= $sort==='service_no'?'selected':'' ?>>File / Force No</option>
        <option value="rank" <?= $sort==='rank'?'selected':'' ?>>Rank</option>
        <option value="directorate" <?= $sort==='directorate'?'selected':'' ?>>Directorate → Unit</option>
        <option value="region" <?= $sort==='region'?'selected':'' ?>>Region → Post</option>
      </select>
    </div>
    <div class="filter-actions">
      <button class="btn-icon bi-primary btn-labeled" type="submit" title="Apply filters"><?= ICO_SEARCH ?><span>Apply</span></button>
      <?php if ($hasFilters): ?>
      <a class="btn-icon bi-secondary btn-labeled" href="/employees.php" title="Clear all filters"><?= ICO_CANCEL ?><span>Reset</span></a>
      <?php endif; ?>
    </div>
  </form>
  <script>
  (function(){
    var HIER = <?= json_encode($hier) ?>;
    var $r = document.getElementById('flt-region'),
        $d = document.getElementById('flt-division'),
        $s = document.getElementById('flt-station'),
        $p = document.getElementById('flt-post');
    if(!$r || !$d || !$s || !$p) return;

    function esc(v){ return String(v).replace(/[&<>"']/g, function(c){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]; }); }
    function fill(sel, list, label, keep){
      var html = '<option value="">' + label + '</option>', valid = false;
      list.forEach(function(o){
        html += '<option value="' + o.id + '">' + esc(o.name) + '</option>';
        if (String(o.id) === String(keep)) valid = true;
      });
      sel.innerHTML = html;
      sel.value = valid ? String(keep) : '';
    }
    function build(){
      var r = String($r.value || ''), d = String($d.value || ''),
          s = String($s.value || ''), p = String($p.value || '');
      var divs = HIER.divisions.filter(function(x){ return !r || String(x.region_id) === r; });
      fill($d, divs, 'All divisions', d);
      d = String($d.value || '');
      var stas = HIER.stations.filter(function(x){ return !d || String(x.division_id) === d; });
      fill($s, stas, 'All stations', s);
      s = String($s.value || '');
      var posts = HIER.posts.filter(function(x){ return !s || String(x.station_id) === s; });
      fill($p, posts, 'All posts', p);
    }
    $r.addEventListener('change', function(){ $d.value=''; $s.value=''; $p.value=''; build(); });
    $d.addEventListener('change', function(){ $s.value=''; $p.value=''; build(); });
    $s.addEventListener('change', function(){ $p.value=''; build(); });
    build();

    var $dir = document.getElementById('flt-directorate'),
        $unit = document.getElementById('flt-unit');
    if($dir && $unit){
      var syncUnits = function(){
        var dv = $dir.value;
        Array.prototype.forEach.call($unit.options, function(o){
          if(!o.value) return;
          o.hidden = !!(dv && o.getAttribute('data-dir') !== dv);
        });
        if($unit.selectedIndex > 0 && $unit.options[$unit.selectedIndex].hidden) $unit.value = '';
      };
      $dir.addEventListener('change', syncUnits);
      syncUnits();
    }
  })();
  </script>
</div>

<!-- ════════════════════════════ PERSONNEL TABLE ════════════════════════════ -->
<div class="card">
  <div class="chr">
    <h3>Personnel Register <span class="badge badge-admin"><?= number_format($totalFiltered) ?></span></h3>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width:46px"></th>
          <th>File/Force No</th><th>Rank</th><th>Full Name</th><th>G</th>
          <th>Directorate</th><th>Unit</th>
          <th>Region</th><th>Division</th><th>Station / Post</th>
          <th>Contact</th>
          <th style="width:80px;text-align:center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($employees as $emp): ?>
        <tr class="<?= $viewId===$emp['id']?'row-on_duty':'' ?>">
          <td style="padding:4px 6px">
            <?php if (!empty($emp['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$emp['photo_path'])): ?>
              <img src="<?= e(photo_url($emp['photo_path'], 96)) ?>" alt="" loading="lazy" style="width:36px;height:36px;border-radius:8px;object-fit:cover;display:block">
            <?php else: ?>
              <div style="width:36px;height:36px;border-radius:8px;background:var(--navy-50);border:1px solid var(--border);display:flex;align-items:center;justify-content:center">
                <svg viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" width="18" height="18"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
              </div>
            <?php endif; ?>
          </td>
          <td style="font-family:monospace;font-size:12px"><?= e($emp['service_no']) ?></td>
          <td style="font-size:12px;white-space:nowrap"><?= e($emp['rank']) ?></td>
          <td><strong style="font-size:13px"><?= e($emp['full_name']) ?></strong></td>
          <td style="font-size:12px"><?= e($emp['gender']) ?></td>
          <td style="font-size:12px"><?= e($emp['directorate']??'—') ?></td>
          <td style="font-size:12px"><?= e($emp['unit']??'—') ?></td>
          <td style="font-size:12px;color:var(--muted)"><?= e($emp['region_name']??'—') ?></td>
          <td style="font-size:12px;color:var(--muted)"><?= e($emp['division_name']??'—') ?></td>
          <td style="font-size:12px">
            <div><?= e($emp['station_name']??'—') ?></div>
            <div style="font-size:11px;color:var(--muted)"><?= e($emp['post_name']??'') ?></div>
          </td>
          <td style="font-size:11px">
            <?php if ($emp['email']): ?><div><?= e($emp['email']) ?></div><?php endif; ?>
            <?php if ($emp['phone']): ?><div style="color:var(--muted)"><?= e($emp['phone']) ?></div><?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:3px;justify-content:center">
              <a class="btn-icon bi-secondary bi-sm" href="/employees.php?view=<?= $emp['id'] ?><?= $search?'&q='.urlencode($search):'' ?>" title="View details"><?= ICO_EYE ?></a>
              <a class="btn-icon bi-secondary bi-sm" href="/employees.php?edit=<?= $emp['id'] ?><?= $search?'&q='.urlencode($search):'' ?>" title="Edit"><?= ICO_EDIT ?></a>
              <form method="post" style="display:contents" data-confirm="Remove <?= e($emp['full_name']) ?>? This action cannot be undone." data-confirm-title="Remove personnel record" data-confirm-ok="Remove">
  <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $emp['id'] ?>">
                <button class="btn-icon bi-danger bi-sm" type="submit" title="Delete"><?= ICO_TRASH ?></button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$employees): ?>
        <tr><td colspan="12" style="text-align:center;color:var(--muted);padding:40px 20px">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" width="32" height="32" style="display:block;margin:0 auto 10px;opacity:.4"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          <?= ($search || $hasFilters) ? 'No personnel match the selected filters. <a href="/employees.php">Clear filters</a>' : 'No personnel found. Click <strong>Add Personnel</strong> to get started.' ?>
        </td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($totalFiltered > 0): ?>
  <div class="pager">
    <div class="pager-info">Showing <strong><?= $start ?>–<?= $end ?></strong> of <strong><?= number_format($totalFiltered) ?></strong> · 10 per page</div>
    <div class="pager-controls">
      <?php if ($pageNum > 1): ?>
      <a class="btn-icon bi-secondary pager-btn" href="<?= e($pageUrl($pageNum - 1)) ?>">&larr; Previous</a>
      <?php else: ?>
      <span class="btn-icon bi-secondary pager-btn is-disabled" aria-disabled="true">&larr; Previous</span>
      <?php endif; ?>
      <span class="pager-page">Page <?= $pageNum ?> of <?= $pages ?></span>
      <?php if ($pageNum < $pages): ?>
      <a class="btn-icon bi-secondary pager-btn" href="<?= e($pageUrl($pageNum + 1)) ?>">Next &rarr;</a>
      <?php else: ?>
      <span class="btn-icon bi-secondary pager-btn is-disabled" aria-disabled="true">Next &rarr;</span>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ════════════════════════════ ADD / EDIT MODAL DRAWER ════════════════════════════ -->
<div class="modal-overlay" id="personnel-modal">
  <div class="modal-drawer">
    <div class="modal-head">
      <div>
        <h2 id="modal-title"><?= $editing ? 'Edit Personnel Record' : 'Add New Personnel' ?></h2>
        <div class="subtitle" id="modal-subtitle"><?= $editing ? e($editing['full_name']) : 'Fill in all required fields to register a new member' ?></div>
      </div>
      <button class="modal-close" id="btn-close-modal" type="button">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>

    <div class="modal-body">
      <form method="post" enctype="multipart/form-data" id="personnel-form">
  <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editing?'update':'create' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= $editing['id'] ?>"><?php endif; ?>

        <!-- SECTION 1: Identity -->
        <div class="modal-section">
          <div class="modal-section-title">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            Identity &amp; Service Details
          </div>
          <div class="form-row">
            <div class="form-group" style="min-width:160px;max-width:200px">
              <label>File/Force No <span style="color:var(--red)">*</span></label>
              <input type="text" name="service_no" required value="<?= e($editing['service_no']??'') ?>" placeholder="e.g. UPF-12345" style="font-family:monospace">
            </div>
            <div class="form-group" style="flex:2;min-width:180px">
              <label>Rank <span style="color:var(--red)">*</span></label>
              <select name="rank" required>
                <option value="">— select rank —</option>
                <?php foreach ($ranks as $r): ?>
                <option value="<?= e($r) ?>" <?= ($editing['rank']??'')===$r?'selected':'' ?>><?= e($r) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group" style="flex:2;min-width:200px">
              <label>Full Name <span style="color:var(--red)">*</span></label>
              <input type="text" name="full_name" required value="<?= e($editing['full_name']??'') ?>" placeholder="Surname, Other Names">
            </div>
            <div class="form-group" style="min-width:120px;max-width:150px">
              <label>Gender <span style="color:var(--red)">*</span></label>
              <select name="gender">
                <option value="M" <?= ($editing['gender']??'')==='M'?'selected':'' ?>>Male</option>
                <option value="F" <?= ($editing['gender']??'')==='F'?'selected':'' ?>>Female</option>
              </select>
            </div>
          </div>
        </div>

        <!-- SECTION 2: Assignment -->
        <div class="modal-section">
          <div class="modal-section-title">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            Posting &amp; Assignment
          </div>
          <div class="form-row">
            <div class="form-group" style="flex:1;min-width:180px">
              <label>Directorate</label>
              <select name="directorate">
                <option value="">— select directorate —</option>
                <?php foreach ($directorates as $d): ?><option value="<?= $d ?>" <?= ($editing['directorate']??'')===$d?'selected':'' ?>><?= $d ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="flex:1;min-width:180px">
              <label>Functional Unit</label>
              <input type="text" name="unit" value="<?= e($editing['unit']??'') ?>" list="units-list" placeholder="e.g. General Duty">
              <datalist id="units-list"><?php foreach ($dirUnits as $u): ?><option value="<?= e($u['name']) ?>"><?php endforeach; ?></datalist>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group" style="flex:1;min-width:150px">
              <label>Region</label>
              <select name="region_id" id="hier-region" data-cascade="division">
                <option value="">— region (optional) —</option>
                <?php foreach ($hier['regions'] as $rg): ?><option value="<?= (int)$rg['id'] ?>" <?= ($editing['region_id']??'')==$rg['id']?'selected':'' ?>><?= e($rg['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="flex:1;min-width:150px">
              <label>Division / District</label>
              <select name="division_id" id="hier-division" data-cascade="station">
                <option value="">— division (optional) —</option>
                <?php foreach ($hier['divisions'] as $dv): ?><option value="<?= (int)$dv['id'] ?>" <?= ($editing['division_id']??'')==$dv['id']?'selected':'' ?>><?= e($dv['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group" style="flex:1;min-width:150px">
              <label>Station</label>
              <select name="station_id" id="hier-station" data-cascade="post">
                <option value="">— station (optional) —</option>
                <?php foreach ($hier['stations'] as $st): ?><option value="<?= (int)$st['id'] ?>" <?= ($editing['station_id']??'')==$st['id']?'selected':'' ?>><?= e($st['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="flex:1;min-width:150px">
              <label>Post</label>
              <select name="post_id" id="hier-post">
                <option value="">— post (optional) —</option>
                <?php foreach ($hier['posts'] as $po): ?><option value="<?= (int)$po['id'] ?>" <?= ($editing['post_id']??'')==$po['id']?'selected':'' ?>><?= e($po['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div style="font-size:12px;color:var(--muted);background:var(--navy-100);padding:8px 12px;border-radius:7px">
            <strong>Placement:</strong> Optional. Picking a post (or station/division) auto-fills the levels above it.
          </div>
          <script>
          (function(){
            var HIER = <?= json_encode($hier) ?>;
            var $r = document.getElementById('hier-region'),
                $d = document.getElementById('hier-division'),
                $s = document.getElementById('hier-station'),
                $p = document.getElementById('hier-post');
            function fill(sel, list) {
              list = list || [];
              var label = sel.id.replace('hier-', '');
              var h = '<option value="">— ' + label + ' (optional) —</option>';
              list.forEach(function(o){ h += '<option value="'+o.id+'">'+o.name+'</option>'; });
              sel.innerHTML = h;
            }
            function inList(list, id){ return id !== '' && list.some(function(x){ return String(x.id)===id; }); }
            function build() {
              var r = String($r.value||''), d = String($d.value||''),
                  s = String($s.value||''), p = String($p.value||'');
              var divs = HIER.divisions.filter(function(x){ return !r || String(x.region_id)===r; });
              fill($d, divs);
              $d.value = inList(divs, d) ? d : '';
              d = $d.value;
              var stas = HIER.stations.filter(function(x){ return !d || String(x.division_id)===d; });
              fill($s, stas);
              $s.value = inList(stas, s) ? s : '';
              s = $s.value;
              var pos = HIER.posts.filter(function(x){ return !s || String(x.station_id)===s; });
              fill($p, pos);
              $p.value = inList(pos, p) ? p : '';
            }
            [$r,$d,$s].forEach(function(el){ el.addEventListener('change', build); });
            if (document.readyState==='loading') document.addEventListener('DOMContentLoaded', build); else build();
          })();
          </script>
        </div>

        <!-- SECTION 3: Contact & Photo -->
        <div class="modal-section">
          <div class="modal-section-title">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.63 3.38 2 2 0 0 1 3.6 1.2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.88a16 16 0 0 0 6.06 6.06l1.69-1.69a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            Contact &amp; Photo
          </div>
          <div class="form-row" style="margin-bottom:16px">
            <div class="form-group" style="flex:2;min-width:180px">
              <label>Email Address</label>
              <input type="email" name="email" value="<?= e($editing['email']??'') ?>" placeholder="officer@upf.go.ug">
            </div>
            <div class="form-group" style="min-width:150px">
              <label>Phone Number</label>
              <input type="tel" name="phone" value="<?= e($editing['phone']??'') ?>" placeholder="+256 700 000000">
            </div>
          </div>
          <!-- Photo upload with preview -->
          <div>
            <label style="display:block;margin-bottom:8px">Profile Photo (optional)</label>
            <div class="photo-upload-wrap">
              <div class="photo-preview" id="photo-preview-box">
                <?php if (!empty($editing['photo_path']) && file_exists(__DIR__.'/uploads/photos/'.$editing['photo_path'])): ?>
                  <img src="<?= e(photo_url($editing['photo_path'], 480)) ?>" id="photo-preview-img" alt="Current photo">
                <?php else: ?>
                  <svg viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" width="28" height="28" id="photo-preview-placeholder"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
                  <img id="photo-preview-img" src="" alt="" style="display:none;width:100%;height:100%;object-fit:cover">
                <?php endif; ?>
              </div>
              <div style="flex:1">
                <label for="photo-input" style="display:inline-flex;align-items:center;gap:7px;padding:9px 16px;background:var(--navy-50);border:1px solid var(--border);border-radius:8px;cursor:pointer;font-size:12px;font-weight:600;color:var(--navy-700);text-transform:none;letter-spacing:0;transition:background .12s">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                  Choose Photo
                </label>
                <input type="file" id="photo-input" name="photo" accept="image/jpeg,image/png,image/webp" style="display:none">
                <div id="photo-filename" style="font-size:11px;color:var(--muted);margin-top:6px">JPG, PNG or WebP — max 5MB</div>
              </div>
            </div>
          </div>
        </div>

      </form>
    </div>

    <div class="modal-foot">
      <button class="btn-icon bi-gold bi-lg" type="submit" form="personnel-form" style="gap:8px;padding:0 20px;width:auto;font-size:13px;font-weight:600">
        <?= ICO_SAVE ?> <span><?= $editing ? 'Save Changes' : 'Add Personnel' ?></span>
      </button>
      <button class="btn-icon bi-secondary bi-lg" id="btn-close-modal-foot" type="button" style="gap:8px;padding:0 16px;width:auto;font-size:13px">
        <?= ICO_CANCEL ?> <span>Cancel</span>
      </button>
      <?php if ($editing): ?>
      <div style="flex:1;text-align:right;font-size:12px;color:var(--muted)">
        Editing: <strong style="color:var(--navy-800)"><?= e($editing['full_name']) ?></strong>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ════════════════════════════ SCRIPTS ════════════════════════════ -->
<script>
(function(){
  var modal = document.getElementById('personnel-modal');
  var openBtn = document.getElementById('btn-open-modal');
  var closeBtns = [document.getElementById('btn-close-modal'), document.getElementById('btn-close-modal-foot')];

  function openModal(){ modal.classList.add('open'); document.body.style.overflow='hidden'; }
  function closeModal(){ modal.classList.remove('open'); document.body.style.overflow=''; }

  openBtn.addEventListener('click', openModal);
  closeBtns.forEach(function(b){ if(b) b.addEventListener('click', closeModal); });
  modal.addEventListener('click', function(e){ if(e.target===modal) closeModal(); });
  document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeModal(); });

  <?php if ($editing || isset($_GET['add'])): ?>
  openModal();
  <?php endif; ?>

  // Photo preview
  var photoInput = document.getElementById('photo-input');
  var previewImg = document.getElementById('photo-preview-img');
  var placeholder = document.getElementById('photo-preview-placeholder');
  var fileLabel = document.getElementById('photo-filename');
  if(photoInput) {
    photoInput.addEventListener('change', function(){
      var file = this.files[0];
      if(!file) return;
      fileLabel.textContent = file.name;
      var reader = new FileReader();
      reader.onload = function(e){
        previewImg.src = e.target.result;
        previewImg.style.display = 'block';
        if(placeholder) placeholder.style.display = 'none';
      };
      reader.readAsDataURL(file);
    });
  }

  // Detail view — change photo: file name, size check and live preview
  (function(){
    var input = document.getElementById('detail-photo-input');
    if(!input) return;
    var fileOut = document.getElementById('dp-file');
    var thumb   = document.getElementById('dp-thumb');
    var thumbImg= document.getElementById('dp-thumb-img');
    var thumbPh = document.getElementById('dp-thumb-ph');
    var upload  = document.getElementById('dp-upload');
    var MAX_BYTES = 5 * 1024 * 1024;
    var ALLOWED = ['image/jpeg','image/png','image/webp'];

    function prettySize(bytes){
      return bytes >= 1048576 ? (bytes/1048576).toFixed(2)+' MB' : Math.max(1, Math.round(bytes/1024))+' KB';
    }
    function reset(msg, isError){
      fileOut.textContent = msg || 'No file selected';
      fileOut.className = 'detail-photo-file' + (isError ? ' is-error' : '');
      upload.disabled = true;
      thumb.classList.remove('is-new');
    }
    input.addEventListener('change', function(){
      var file = this.files[0];
      if(!file){ reset(); return; }
      if(ALLOWED.indexOf(file.type) === -1){
        this.value = '';
        reset('Unsupported file — choose a JPG, PNG or WebP image', true);
        return;
      }
      if(file.size > MAX_BYTES){
        this.value = '';
        reset('File is ' + prettySize(file.size) + ' — the limit is 5 MB', true);
        return;
      }
      fileOut.textContent = file.name + ' · ' + prettySize(file.size);
      fileOut.className = 'detail-photo-file has-file';
      upload.disabled = false;
      thumb.classList.add('is-new');
      var reader = new FileReader();
      reader.onload = function(ev){
        thumbImg.src = ev.target.result;
        thumbImg.style.display = 'block';
        thumbPh.style.display = 'none';
      };
      reader.readAsDataURL(file);
    });
  })();

  // Bulk CSV drop zone
  var dropZone = document.getElementById('bulk-drop-zone');
  var bulkFile = document.getElementById('bulk-file');
  var bulkName = document.getElementById('bulk-file-name');
  if(dropZone && bulkFile){
    bulkFile.addEventListener('change', function(){
      if(this.files[0]){ bulkName.textContent = this.files[0].name; bulkName.style.display='block'; }
    });
    dropZone.addEventListener('dragover', function(e){ e.preventDefault(); this.classList.add('drag-over'); });
    dropZone.addEventListener('dragleave', function(){ this.classList.remove('drag-over'); });
    dropZone.addEventListener('drop', function(e){
      e.preventDefault(); this.classList.remove('drag-over');
      var f = e.dataTransfer.files[0];
      if(f){ bulkFile.files = e.dataTransfer.files; bulkName.textContent = f.name; bulkName.style.display='block'; }
    });
  }
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
