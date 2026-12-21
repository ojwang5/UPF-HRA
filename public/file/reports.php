<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
require_once __DIR__ . '/../../includes/file/export.php';
$user = fm_require_permission('fm.report.view');

$type = (string)($_GET['type'] ?? 'registry');
$types = [
    'registry'      => 'Registry inventory',
    'movements'     => 'Movement register',
    'external'      => 'External institution movements',
    'condition'     => 'Physical condition report',
    'transfers'     => 'Registry transfers',
    'documents'     => 'Digital document register',
    'alerts'        => 'Alerts &amp; overdue',
    'audit'         => 'Audit trail',
];
if (!isset($types[$type])) $type = 'registry';

$allowed = fm_user_registries($user);
if (!$allowed) $allowed = ['__none__'];
$in = implode(',', array_fill(0, count($allowed), '?'));
$registry = (string)($_GET['registry'] ?? '');
if ($registry !== '' && !in_array($registry, $allowed, true)) $registry = '';
$from = (string)($_GET['from'] ?? '');
$to = (string)($_GET['to'] ?? '');
if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = '';
if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = '';
$period = (string)($_GET['period'] ?? 'monthly');
if (!in_array($period, ['daily','weekly','monthly','quarterly','annually'], true)) $period = 'monthly';

$headers = [];
$rows = [];
$params = $allowed;
$conditions = ["f.registry_code IN ($in)"];
if ($registry !== '') { $conditions[] = 'f.registry_code=?'; $params[] = $registry; }

switch ($type) {
    case 'movements':
    case 'external':
        $headers = ['ref'=>'Reference','file_no'=>'File no','service_no'=>'Force no','full_name'=>'Officer',
            'registry'=>'Registry','movement_type'=>'Type','destination'=>'Destination',
            'recipient'=>'Recipient','reason'=>'Reason','office_action'=>'Office action',
            'dispatch_date'=>'Dispatch','expected_return_date'=>'Expected return','actual_return_date'=>'Returned',
            'status'=>'Status'];
        if ($type === 'external') $conditions[] = "m.movement_type='external'";
        if ($from !== '') { $conditions[] = 'm.dispatch_date>=?'; $params[] = $from; }
        if ($to !== '') { $conditions[] = 'm.dispatch_date<=?'; $params[] = $to; }
        $sql = "SELECT m.ref, f.file_no, e.service_no, e.full_name, f.registry_code registry,
                       m.movement_type, COALESCE(i.name,m.destination_label) destination,
                       m.recipient_name recipient, COALESCE(m.reason_label,'—') reason,
                       COALESCE(m.office_action_status,'—') office_action,
                       m.dispatch_date, m.expected_return_date, m.actual_return_date, m.status
                FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                JOIN employees e ON e.id=f.employee_id
                LEFT JOIN fm_external_institutions i ON i.id=m.institution_id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY m.dispatch_date DESC, m.id DESC LIMIT 5000";
        break;

    case 'condition':
        $headers = ['file_no'=>'File no','service_no'=>'Force no','full_name'=>'Officer','rank'=>'Rank',
            'registry'=>'Registry','file_condition'=>'Condition','current_location'=>'Location',
            'status'=>'Status','last_verified'=>'Last verified'];
        $sql = "SELECT f.file_no, e.service_no, e.full_name, e.rank, f.registry_code registry,
                       f.file_condition, f.current_location, f.status,
                       DATE_FORMAT(inv.last_verified_at,'%Y-%m-%d') last_verified
                FROM fm_files f JOIN employees e ON e.id=f.employee_id
                LEFT JOIN fm_file_inventory inv ON inv.file_id=f.id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY FIELD(f.file_condition,'poor','damaged','fair','good'), f.file_no LIMIT 5000";
        break;

    case 'transfers':
        $headers = ['file_no'=>'File no','service_no'=>'Force no','full_name'=>'Officer',
            'from_registry'=>'From','to_registry'=>'To','change_type'=>'Type',
            'authorisation_ref'=>'Authority','created_at'=>'When'];
        if ($from !== '') { $conditions[] = 'h.created_at>=?'; $params[] = $from . ' 00:00:00'; }
        if ($to !== '') { $conditions[] = 'h.created_at<=?'; $params[] = $to . ' 23:59:59'; }
        $sql = "SELECT f.file_no, e.service_no, e.full_name, h.from_registry, h.to_registry,
                       h.change_type, h.authorisation_ref, h.created_at
                FROM fm_file_registry_history h
                JOIN fm_files f ON f.id=h.file_id JOIN employees e ON e.id=f.employee_id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY h.id DESC LIMIT 5000";
        break;

    case 'documents':
        $headers = ['title'=>'Document','file_no'=>'File no','service_no'=>'Force no','full_name'=>'Officer',
            'category'=>'Category','version'=>'Version','original_name'=>'Filename',
            'size_bytes'=>'Bytes','uploaded_at'=>'Uploaded'];
        if ($from !== '') { $conditions[] = 'd.uploaded_at>=?'; $params[] = $from . ' 00:00:00'; }
        if ($to !== '') { $conditions[] = 'd.uploaded_at<=?'; $params[] = $to . ' 23:59:59'; }
        $sql = "SELECT d.title, f.file_no, e.service_no, e.full_name, d.category, d.version,
                       d.original_name, d.size_bytes, d.uploaded_at
                FROM fm_documents d JOIN fm_files f ON f.id=d.file_id
                JOIN employees e ON e.id=f.employee_id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY d.uploaded_at DESC LIMIT 5000";
        break;

    case 'alerts':
        $headers = ['alert_date'=>'Raised','alert_type'=>'Alert','severity'=>'Severity','title'=>'Title',
            'file_no'=>'File no','full_name'=>'Officer','ref'=>'Movement','status'=>'Status'];
        if ($from !== '') { $conditions[] = 'a.alert_date>=?'; $params[] = $from; }
        if ($to !== '') { $conditions[] = 'a.alert_date<=?'; $params[] = $to; }
        $sql = "SELECT a.alert_date, a.alert_type, a.severity, a.title, f.file_no, e.full_name, m.ref, a.status
                FROM fm_alerts a JOIN fm_files f ON f.id=a.file_id
                JOIN employees e ON e.id=f.employee_id
                LEFT JOIN fm_movements m ON m.id=a.movement_id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY a.alert_date DESC, a.id DESC LIMIT 5000";
        break;

    case 'audit':
        $headers = ['created_at'=>'When','user_name'=>'User','action'=>'Action','entity_type'=>'Entity',
            'entity_label'=>'Reference','details'=>'Details','ip_address'=>'IP'];
        $auditRegistries = $registry !== '' ? [$registry] : $allowed;
        $auditIn = implode(',', array_fill(0, count($auditRegistries), '?'));
        $auditScope = "( (entity_type='file' AND entity_id IN
                            (SELECT id FROM fm_files WHERE registry_code IN ($auditIn)))
                         OR (entity_type='movement' AND entity_id IN
                            (SELECT m.id FROM fm_movements m JOIN fm_files f ON f.id=m.file_id WHERE f.registry_code IN ($auditIn)))
                         OR (entity_type='document' AND entity_id IN
                            (SELECT d.id FROM fm_documents d JOIN fm_files f ON f.id=d.file_id WHERE f.registry_code IN ($auditIn)))
                         OR (entity_type='alert' AND entity_id IN
                            (SELECT a.id FROM fm_alerts a JOIN fm_files f ON f.id=a.file_id WHERE f.registry_code IN ($auditIn))) )";
        $auditCond = ["mode='file'", $auditScope];
        $auditParams = array_merge($auditRegistries, $auditRegistries, $auditRegistries, $auditRegistries);
        if ($from !== '') { $auditCond[] = 'created_at>=?'; $auditParams[] = $from . ' 00:00:00'; }
        if ($to !== '') { $auditCond[] = 'created_at<=?'; $auditParams[] = $to . ' 23:59:59'; }
        $sql = "SELECT created_at, user_name, action, entity_type, entity_label, details, ip_address
                FROM fm_audit_logs WHERE " . implode(' AND ', $auditCond) . " ORDER BY id DESC LIMIT 5000";
        $params = $auditParams;
        break;

    default:
        $headers = ['file_no'=>'File no','service_no'=>'Force no','full_name'=>'Officer','rank'=>'Rank',
            'registry'=>'Registry','opened_on'=>'Opened','file_condition'=>'Condition',
            'current_location'=>'Location','status'=>'Status'];
        if ($from !== '') { $conditions[] = 'f.opened_on>=?'; $params[] = $from; }
        if ($to !== '') { $conditions[] = 'f.opened_on<=?'; $params[] = $to; }
        $sql = "SELECT f.file_no, e.service_no, e.full_name, e.rank, f.registry_code registry,
                       f.opened_on, f.file_condition, f.current_location, f.status
                FROM fm_files f JOIN employees e ON e.id=f.employee_id
                WHERE " . implode(' AND ', $conditions) . " ORDER BY f.file_no LIMIT 5000";
}

$st = db()->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

// Movement trend used by the report chart. Aggregation is done in PHP so
// daily, weekly, monthly, quarterly and annual periods work on both MySQL and SQLite.
$movementTrend = [];
if (in_array($type, ['movements','external'], true)) {
    $trendParams = $allowed;
    $trendWhere = ["f.registry_code IN ($in)"];
    if ($registry !== '') { $trendWhere[] = 'f.registry_code=?'; $trendParams[] = $registry; }
    if ($type === 'external') $trendWhere[] = "m.movement_type='external'";
    if ($from !== '') { $trendWhere[] = 'm.dispatch_date>=?'; $trendParams[] = $from; }
    if ($to !== '') { $trendWhere[] = 'm.dispatch_date<=?'; $trendParams[] = $to; }
    $trendSql = "SELECT m.dispatch_date, m.actual_return_date, m.status
                 FROM fm_movements m JOIN fm_files f ON f.id=m.file_id
                 WHERE " . implode(' AND ', $trendWhere) . "
                 ORDER BY m.dispatch_date";
    $trendRows = db()->prepare($trendSql);
    $trendRows->execute($trendParams);
    foreach ($trendRows->fetchAll() as $trend) {
        $date = (string)$trend['dispatch_date'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) continue;
        $timestamp = strtotime(substr($date, 0, 10));
        switch ($period) {
            case 'daily': $bucket = date('Y-m-d', $timestamp); break;
            case 'weekly':
                $bucket = date('Y-m-d', strtotime('monday this week', $timestamp));
                break;
            case 'quarterly':
                $quarter = (int)floor(((int)date('n', $timestamp) - 1) / 3) + 1;
                $bucket = date('Y', $timestamp) . ' Q' . $quarter;
                break;
            case 'annually': $bucket = date('Y', $timestamp); break;
            default: $bucket = date('Y-m', $timestamp); break;
        }
        if (!isset($movementTrend[$bucket])) $movementTrend[$bucket] = ['out' => 0, 'returned' => 0];
        ++$movementTrend[$bucket]['out'];
        if ((string)$trend['status'] === 'returned' || !empty($trend['actual_return_date'])) {
            ++$movementTrend[$bucket]['returned'];
        }
    }
    ksort($movementTrend);
}

if (isset($_GET['export'])) {
    $export = (string)$_GET['export'];
    $safeTitle = $types[$type] . ($registry !== '' ? ' — ' . fm_registry_name($registry) : '');
    $dateText = $from || $to ? "From: " . ($from ?: 'beginning') . " To: " . ($to ?: 'today') : 'All dates';
    $filename = 'fm_' . $type . '_' . date('Ymd_His');
    if ($export === 'xls') fm_export_xls($filename, $safeTitle, $headers, $rows, $dateText);
    if ($export === 'pdf') fm_export_pdf($filename, $safeTitle, $headers, $rows, $dateText);
}

fm_page_start('Reports & Exports', 'reports', $user);
fm_heading('Reports & Exports',
    'All reports read live File Management records and respect your registry authorisation. Export to Excel or PDF.');
?>

<form method="get" action="/file/reports.php" class="fm-card">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field"><label for="type">Report</label>
        <select class="fm-control" id="type" name="type">
          <?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>" <?= $type===$k?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
        </select></div>
      <div class="fm-field"><label for="registry">Registry</label>
        <select class="fm-control" id="registry" name="registry">
          <option value="">All authorised</option>
          <?php foreach ($allowed as $code): if ($code === '__none__') continue; ?>
            <option value="<?= e($code) ?>" <?= $registry===$code?'selected':'' ?>><?= e(fm_registry_name($code)) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="fm-field"><label for="from">From</label><input class="fm-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
      <div class="fm-field"><label for="to">To</label><input class="fm-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
      <?php if (in_array($type, ['movements','external'], true)): ?>
      <div class="fm-field"><label for="period">Movement chart period</label>
        <select class="fm-control" id="period" name="period">
          <option value="daily" <?= $period==='daily'?'selected':'' ?>>Daily</option>
          <option value="weekly" <?= $period==='weekly'?'selected':'' ?>>Weekly</option>
          <option value="monthly" <?= $period==='monthly'?'selected':'' ?>>Monthly</option>
          <option value="quarterly" <?= $period==='quarterly'?'selected':'' ?>>Quarterly</option>
          <option value="annually" <?= $period==='annually'?'selected':'' ?>>Annually</option>
        </select></div>
      <?php endif; ?>
      <div class="fm-field" style="justify-content:flex-end"><button class="fm-btn fm-btn-navy" type="submit">Generate</button></div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head">
    <h2><?= $types[$type] ?></h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/reports.php?<?= e(http_build_query(array_merge($_GET, ['export'=>'xls']))) ?>">Export Excel</a>
      <a class="fm-btn fm-btn-primary fm-btn-sm" href="/file/reports.php?<?= e(http_build_query(array_merge($_GET, ['export'=>'pdf']))) ?>">Export PDF</a>
      <a class="fm-btn fm-btn-outline fm-btn-sm" href="javascript:window.print()">Print</a>
    </div>
  </div>
  <div class="fm-card-body tight">
    <?php if (in_array($type, ['movements','external'], true)): ?>
      <?php
      $maxTrend = 1;
      foreach ($movementTrend as $bucket => $values) {
        $maxTrend = max($maxTrend, (int)$values['out'], (int)$values['returned']);
      }
      ?>
      <section style="padding:14px;border-bottom:1px solid var(--fm-line)">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px">
          <strong><?= ucfirst($period) ?> file movement</strong>
          <span style="font-size:11px;color:var(--fm-muted)">
            <span style="color:#173f73">■</span> Sent out
            <span style="color:#5a9b78;margin-left:8px">■</span> Returned
          </span>
        </div>
        <?php if (!$movementTrend): ?>
          <div class="fm-empty">No movements match this period.</div>
        <?php else: ?>
          <div role="img" aria-label="<?= ucfirst($period) ?> file movement chart"
               style="display:grid;gap:8px;max-height:280px;overflow:auto">
            <?php foreach ($movementTrend as $bucket => $values):
              $outWidth = (int)round((int)$values['out'] / $maxTrend * 100);
              $returnedWidth = (int)round((int)$values['returned'] / $maxTrend * 100);
            ?>
              <div>
                <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px">
                  <span><?= e((string)$bucket) ?></span>
                  <span><?= (int)$values['out'] ?> sent · <?= (int)$values['returned'] ?> returned</span>
                </div>
                <div style="display:grid;gap:3px">
                  <div style="height:8px;border-radius:6px;background:#edf2f8"><div style="width:<?= $outWidth ?>%;height:100%;border-radius:6px;background:#173f73"></div></div>
                  <div style="height:8px;border-radius:6px;background:#edf6f1"><div style="width:<?= $returnedWidth ?>%;height:100%;border-radius:6px;background:#5a9b78"></div></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <p style="font-size:12px;color:var(--fm-muted);padding:0 12px;margin:8px 0">
      <?= count($rows) ?> record(s) · <?= e($from ?: 'All dates') ?> to <?= e($to ?: 'today') ?>
    </p>
    <?php if (!$rows): ?><div class="fm-empty"><strong>No records</strong>Adjust the report filters.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><?php foreach ($headers as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach ($rows as $r): ?><tr>
        <?php foreach (array_keys($headers) as $key): ?><td><?= e((string)($r[$key] ?? '')) ?></td><?php endforeach; ?>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
