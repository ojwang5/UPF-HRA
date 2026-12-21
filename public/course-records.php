<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/training_data.php';

$user = require_login();
$page = 'course_records';
$page_title = 'Course Records';
$page_css = '/assets/training.css';
$pdo = db();
$canManage = can_manage_training($user);
$ref = training_reference($pdo);
$statuses = TRAINING_STATUSES;
$roles = TRAINING_STAFF_ROLES;

$sortOptions = [
    'start'       => 'Start date',
    'end'         => 'End date',
    'course'      => 'Course',
    'school'      => 'School',
    'intake'      => 'Intake',
    'directorate' => 'Directorate',
    'units'       => 'Units',
    'status'      => 'Status',
    'code'        => 'Record code',
];
$sortKey = strtolower(trim((string)($_GET['sort'] ?? 'start')));
if (!isset($sortOptions[$sortKey])) $sortKey = 'start';
$sortDir = strtolower(trim((string)($_GET['dir'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';
$dirSql  = strtoupper($sortDir);

$q       = trim((string)($_GET['q'] ?? ''));
$courseF = trim((string)($_GET['course'] ?? ''));
$schoolF = trim((string)($_GET['school'] ?? ''));
$dirF    = trim((string)($_GET['directorate'] ?? ''));
$unitF   = trim((string)($_GET['unit'] ?? ''));
$statusF = strtolower(trim((string)($_GET['status'] ?? '')));
if (!isset($statuses[$statusF])) $statusF = '';
$dateFrom = valid_date((string)($_GET['date_from'] ?? '')) ? (string)$_GET['date_from'] : '';
$dateTo   = valid_date((string)($_GET['date_to'] ?? '')) ? (string)$_GET['date_to'] : '';

$pageNo = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

/* ── Filters ─────────────────────────────────────────────────────────── */
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $like = '%'.strtolower($q).'%';
    $where[] = "(LOWER(cr.course_name) LIKE ? OR LOWER(cr.school) LIKE ? OR LOWER(cr.intake) LIKE ?
                 OR LOWER(COALESCE(cr.directorate,'')) LIKE ? OR LOWER(COALESCE(cr.code,'')) LIKE ?)";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}
if ($courseF !== '') { $where[] = 'LOWER(cr.course_name)=LOWER(?)'; $params[] = $courseF; }
if ($schoolF !== '') { $where[] = 'LOWER(cr.school)=LOWER(?)'; $params[] = $schoolF; }
if ($dirF !== '') { $where[] = 'LOWER(COALESCE(cr.directorate,\'\'))=LOWER(?)'; $params[] = $dirF; }
if ($unitF !== '') {
    $where[] = "EXISTS (SELECT 1 FROM course_record_units cru
                WHERE cru.course_record_id=cr.id AND LOWER(cru.unit_name)=LOWER(?))";
    $params[] = $unitF;
}
if ($statusF !== '') { $where[] = 'cr.status=?'; $params[] = $statusF; }
if ($dateFrom !== '') { $where[] = 'cr.end_date>=?'; $params[] = $dateFrom; }
if ($dateTo !== '') { $where[] = 'cr.start_date<=?'; $params[] = $dateTo; }
$whereSql = implode(' AND ', $where);

$orderSql = match ($sortKey) {
    'course'      => "cr.course_name $dirSql, cr.start_date DESC, cr.intake ASC",
    'school'      => "cr.school $dirSql, cr.start_date DESC, cr.intake ASC",
    'intake'      => "cr.intake $dirSql, cr.start_date DESC, cr.course_name ASC",
    'directorate' => "COALESCE(cr.directorate,'') $dirSql, cr.course_name ASC, cr.start_date DESC",
    'units'       => "(SELECT MIN(cru.unit_name) FROM course_record_units cru WHERE cru.course_record_id=cr.id) $dirSql, cr.course_name ASC",
    'status'      => "cr.status $dirSql, cr.start_date DESC, cr.course_name ASC",
    'code'        => "COALESCE(cr.code,'') $dirSql, cr.course_name ASC",
    'end'         => "cr.end_date $dirSql, cr.course_name ASC",
    default       => "cr.start_date $dirSql, cr.course_name ASC, cr.intake ASC",
};

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM course_records cr WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$pageNo = min($pageNo, $pages);
$offset = ($pageNo - 1) * $perPage;

$listStmt = $pdo->prepare("SELECT cr.*,
    (SELECT GROUP_CONCAT(cru.unit_name, ', ') FROM course_record_units cru WHERE cru.course_record_id=cr.id) AS unit_names,
    (SELECT COUNT(*) FROM on_courses oc WHERE oc.course_record_id=cr.id) AS officers
    FROM course_records cr
    WHERE $whereSql
    ORDER BY $orderSql
    LIMIT $perPage OFFSET $offset");
$listStmt->execute($params);
$records = $listStmt->fetchAll();

$statusCounts = array_fill_keys(array_keys($statuses), 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM course_records GROUP BY status') as $row) {
    if (isset($statusCounts[$row['status']])) $statusCounts[$row['status']] = (int)$row['n'];
}
$totalRecords = array_sum($statusCounts);

/** Build a sortable column heading that preserves all active filters. */
$sortLink = static function (string $key, string $label) use (
    $q, $courseF, $schoolF, $dirF, $unitF, $statusF, $dateFrom, $dateTo, $sortKey, $sortDir
): string {
    $args = array_filter([
        'q' => $q, 'course' => $courseF, 'school' => $schoolF, 'directorate' => $dirF,
        'unit' => $unitF, 'status' => $statusF, 'date_from' => $dateFrom, 'date_to' => $dateTo,
    ], static fn($v) => $v !== '');
    $args['sort'] = $key;
    $args['dir'] = ($sortKey === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    $arrow = $sortKey === $key ? ($sortDir === 'asc' ? ' ↑' : ' ↓') : '';
    return '<a href="/course-records.php?'.e(http_build_query($args)).'">'.e($label).$arrow.'</a>';
};

$pageLink = static function (int $n) use (
    $q, $courseF, $schoolF, $dirF, $unitF, $statusF, $dateFrom, $dateTo, $sortKey, $sortDir
): string {
    $args = array_filter([
        'q' => $q, 'course' => $courseF, 'school' => $schoolF, 'directorate' => $dirF,
        'unit' => $unitF, 'status' => $statusF, 'date_from' => $dateFrom, 'date_to' => $dateTo,
        'sort' => $sortKey, 'dir' => $sortDir,
    ], static fn($v) => $v !== '');
    $args['page'] = $n;
    return '/course-records.php?'.e(http_build_query($args));
};

$exportArgs = array_filter([
    'q' => $q, 'course' => $courseF, 'school' => $schoolF, 'directorate' => $dirF,
    'unit' => $unitF, 'status' => $statusF, 'date_from' => $dateFrom, 'date_to' => $dateTo,
    'sort' => $sortKey, 'dir' => $sortDir,
], static fn($v) => $v !== '');

$groupField = in_array($sortKey, ['course', 'school', 'directorate'], true) ? $sortKey : null;
$lastGroup = null;

include __DIR__ . '/../includes/header.php';
?>
<nav class="course-module-nav" aria-label="Course and training modules">
  <a href="/courses.php">On Courses</a>
  <a class="active" href="/course-records.php" aria-current="page">Course Records</a>
  <?php if ($canManage): ?><a href="/new-course-record.php">New Course Record</a><?php endif; ?>
  <?php if ($canManage): ?><a href="/school-management.php">School Management</a><?php endif; ?>
</nav>
<div class="page-header">
  <div>
    <h1>Course Records</h1>
    <div class="desc">One record per intake · <?= (int)$totalRecords ?> total · <?= (int)$statusCounts['ongoing'] ?> ongoing · <?= (int)$statusCounts['completed'] ?> completed</div>
  </div>
  <div class="action-bar">
    <span class="badge <?= $canManage ? 'badge-present' : 'badge-leave' ?>"><?= $canManage ? 'Can manage' : 'View only' ?></span>
    <a class="btn-icon bi-secondary" href="/records-export.php?module=course_records&format=csv&<?= e(http_build_query($exportArgs)) ?>" style="width:auto;padding:0 12px" title="Export course records to CSV">CSV</a>
    <a class="btn-icon bi-secondary" href="/records-export.php?module=course_records&format=xlsx&<?= e(http_build_query($exportArgs)) ?>" style="width:auto;padding:0 12px" title="Export course records to Excel">Excel</a>
    <?php if ($canManage): ?>
    <a class="btn-icon btn-labeled bi-primary" href="/new-course-record.php" style="width:auto;padding:0 14px;gap:6px">New Course Record</a>
    <?php endif; ?>
    <a class="btn-icon bi-secondary" href="/school-management.php" style="width:auto;padding:0 12px">School Management</a>
    <a class="btn-icon bi-secondary" href="/courses.php" style="width:auto;padding:0 12px">On Courses</a>
  </div>
</div>

<?php if ($m=flash('msg')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>
<?php if ($m=flash('err')): ?><div class="alert alert-error"><?= e($m) ?></div><?php endif; ?>

<div class="card cr-summary">
  <div class="chr"><h3>At a glance</h3><span class="muted" style="font-size:12px">All registered course intakes</span></div>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;padding:14px">
    <div class="course-summary-card"><span class="course-summary-label">All records</span><strong><?= (int)$totalRecords ?></strong></div>
    <?php foreach ($statuses as $key => $label): ?>
    <a class="course-summary-card" href="/course-records.php?status=<?= e($key) ?>">
      <span class="course-summary-label"><?= e($label) ?></span><strong><?= (int)$statusCounts[$key] ?></strong>
    </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="card cr-filter-card">
  <div class="chr"><h3>Search &amp; arrange course records</h3><span class="badge badge-admin"><?= (int)$total ?> found</span></div>
  <form method="get" class="cr-filters">
    <label class="cr-search">Search<input type="text" name="q" value="<?= e($q) ?>" placeholder="Course, school, intake, directorate, code…"></label>
    <label>Course<input type="text" name="course" list="cr-filter-courses" value="<?= e($courseF) ?>" placeholder="All courses"></label>
    <label>School<input type="text" name="school" list="cr-filter-schools" value="<?= e($schoolF) ?>" placeholder="All schools"></label>
    <label>Directorate<input type="text" name="directorate" list="cr-filter-dirs" value="<?= e($dirF) ?>" placeholder="All"></label>
    <label>Unit<input type="text" name="unit" list="cr-filter-units" value="<?= e($unitF) ?>" placeholder="All"></label>
    <label>Status<select name="status"><option value="">All</option><?php foreach ($statuses as $key => $label): ?>
      <option value="<?= e($key) ?>" <?= $statusF === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>From date<input type="date" name="date_from" value="<?= e($dateFrom) ?>"></label>
    <label>To date<input type="date" name="date_to" value="<?= e($dateTo) ?>"></label>
    <label>Arrange by<select name="sort"><?php foreach ($sortOptions as $key => $label): ?>
      <option value="<?= e($key) ?>" <?= $sortKey === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label>Order<select name="dir"><option value="desc" <?= $sortDir === 'desc' ? 'selected' : '' ?>>Descending</option><option value="asc" <?= $sortDir === 'asc' ? 'selected' : '' ?>>Ascending</option></select></label>
    <div class="cr-filter-actions">
      <button class="btn-icon bi-secondary bi-sm" type="submit" style="width:auto;padding:0 14px;gap:6px">Apply</button>
      <a class="btn-icon bi-secondary bi-sm" href="/course-records.php" style="width:auto;padding:0 12px">Reset</a>
    </div>
    <datalist id="cr-filter-courses"><?php foreach ($ref['courses'] as $c): ?><option value="<?= e($c['name']) ?>"><?php endforeach; ?></datalist>
    <datalist id="cr-filter-schools"><?php foreach ($ref['schools'] as $s): ?><option value="<?= e($s['name']) ?>"><?php endforeach; ?></datalist>
    <datalist id="cr-filter-dirs"><?php foreach ($ref['directorates'] as $d): ?><option value="<?= e($d['name']) ?>"><?php endforeach; ?></datalist>
    <datalist id="cr-filter-units"><?php foreach ($ref['units'] as $u): ?><option value="<?= e($u['name']) ?>"><?php endforeach; ?></datalist>
  </form>
</div>

<div class="card">
  <div class="chr"><h3>Course Records</h3><span class="muted" style="font-size:12px">Each intake keeps the management body that was in post when it started.</span></div>
  <div class="table-wrap">
    <table class="cr-table">
      <thead><tr>
        <th><?= $sortLink('code', 'Code') ?></th>
        <th><?= $sortLink('course', 'Course') ?></th>
        <th><?= $sortLink('school', 'School / Intake') ?></th>
        <th><?= $sortLink('directorate', 'Directorate / Units') ?></th>
        <th><?= $sortLink('start', 'Start') ?></th>
        <th><?= $sortLink('end', 'End') ?></th>
        <th><?= $sortLink('status', 'Status') ?></th>
        <th>Management at intake</th>
        <th>Officers</th>
        <th style="width:90px">Action</th>
      </tr></thead>
      <tbody>
      <?php foreach ($records as $r):
        $detail = training_record_detail($pdo, (int)$r['id']) ?? ['units'=>[], 'management'=>[]];
        if ($groupField !== null) {
            $groupValue = (string)($r[$groupField] ?? '');
            if ($groupValue !== $lastGroup) {
                echo '<tr class="cr-group-row"><td colspan="10">'.e($groupValue !== '' ? $groupValue : 'Unspecified').'</td></tr>';
                $lastGroup = $groupValue;
            }
        }
      ?>
        <tr>
          <td style="font-family:monospace;font-size:12px"><?= e($r['code'] ?: '—') ?></td>
          <td><strong><?= e($r['course_name']) ?></strong><span class="cr-sub muted"><?= e($r['course_nature']) ?></span></td>
          <td><?= e($r['school']) ?><span class="cr-sub muted"><?= e($r['place'] ?: '') ?></span><br><span class="badge badge-appointments"><?= e($r['intake']) ?></span></td>
          <td style="font-size:12px"><?= e($r['directorate'] ?: '—') ?><?php if ($r['unit_names']): ?><span class="cr-sub muted"><?= e($r['unit_names']) ?></span><?php endif; ?></td>
          <td style="white-space:nowrap;font-size:12px"><?= e(date('j M y', strtotime((string)$r['start_date']))) ?></td>
          <td style="white-space:nowrap;font-size:12px"><?= e(date('j M y', strtotime((string)$r['end_date']))) ?></td>
          <td><span class="badge cr-status-<?= e($r['status']) ?>"><?= e($statuses[$r['status']] ?? $r['status']) ?></span></td>
          <td>
            <details><summary><span class="badge badge-admin"><?= count($detail['management']) ?> in post</span></summary>
              <div style="padding:8px 0;min-width:320px">
                <p class="muted" style="font-size:11px">Frozen as at <?= e($r['start_date']) ?></p>
                <?php if ($detail['management']): ?>
                <table class="cr-mini"><thead><tr><th>Role</th><th>Name</th><th>Term</th></tr></thead><tbody>
                  <?php foreach ($detail['management'] as $m): ?>
                  <tr><td><?= e($roles[$m['role']] ?? $m['role']) ?></td>
                      <td><?= e(trim(($m['rank'] ? $m['rank'].' ' : '').$m['name'])) ?><?= $m['position'] ? '<br><span class="muted">'.e($m['position']).'</span>' : '' ?></td>
                      <td style="white-space:nowrap"><?= e($m['start_date'] ?: '—') ?> → <?= e($m['end_date'] ?: 'present') ?></td></tr>
                  <?php endforeach; ?>
                </tbody></table>
                <?php else: ?><p class="muted" style="font-size:11px">No management body was captured for this intake. Add the roster in School Management, then refresh the record.</p><?php endif; ?>
              </div>
            </details>
          </td>
          <td><span class="badge badge-leave_approved"><?= (int)$r['officers'] ?> officers</span></td>
          <td class="cr-actions">
            <?php if ($canManage): ?>
            <a class="btn-icon bi-secondary bi-sm" href="/new-course-record.php?id=<?= (int)$r['id'] ?>" style="width:auto;padding:0 10px;gap:4px">Edit</a>
            <?php else: ?>
            <span class="muted">—</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$records): ?><tr><td colspan="10" style="text-align:center;padding:24px;color:var(--muted)">No course records match the selected filters.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
<div class="cr-pagination">
  <?php if ($pageNo > 1): ?><a class="btn-icon bi-secondary bi-sm" href="<?= $pageLink($pageNo - 1) ?>" style="width:auto;padding:0 10px">Previous</a><?php endif; ?>
  <?php for ($p = 1; $p <= $pages; $p++): ?>
    <?php if ($p === $pageNo || $p === 1 || $p === $pages || abs($p - $pageNo) <= 2): ?>
    <a class="btn-icon <?= $p === $pageNo ? 'bi-primary' : 'bi-secondary' ?> bi-sm" href="<?= $pageLink($p) ?>" style="width:auto;padding:0 10px"><?= $p ?></a>
    <?php endif; ?>
  <?php endfor; ?>
  <?php if ($pageNo < $pages): ?><a class="btn-icon bi-secondary bi-sm" href="<?= $pageLink($pageNo + 1) ?>" style="width:auto;padding:0 10px">Next</a><?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
