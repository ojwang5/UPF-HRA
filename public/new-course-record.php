<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/training_data.php';
require_once __DIR__ . '/../includes/training_upload.php';
$user = require_training_manager();
$page = 'new_course_record';
$page_title = 'New Course Record';
$page_css = '/assets/training.css';
$pdo = db();
$ref = training_reference($pdo);

/* ── Template downloads ────────────────────────────────────────────────── */
if (isset($_GET['tpl'])) {
    if ($_GET['tpl'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="course_records_template.csv"');
        echo training_template_csv();
    } elseif ($_GET['tpl'] === 'xlsx') {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="course_records_template.xlsx"');
        echo training_template_xlsx();
    } else {
        http_response_code(404); exit('Unknown template format.');
    }
    exit;
}

$editingId = (int)($_GET['id'] ?? 0);
$edit = $editingId ? training_record_detail($pdo, $editingId) : null;
if ($editingId && !$edit) { flash('err', 'Course record not found.'); header('Location: /course-records.php'); exit; }
$schoolPrefill = '';
if (!$edit && !empty($_GET['school'])) {
    $sq = $pdo->prepare('SELECT name FROM training_schools WHERE id=?');
    $sq->execute([(int)$_GET['school']]);
    $schoolPrefill = (string)($sq->fetchColumn() ?: '');
}

$errors = [];
$notice = '';

/** Validate one uploaded row without writing anything. */
function cr_check_row(array $v): array {
    $errs = [];
    if ($v['course_name'] === '') $errs[] = 'course is required';
    if ($v['school'] === '') $errs[] = 'school is required';
    if ($v['intake'] === '') $errs[] = 'intake is required';
    if (!valid_date($v['start_date']) || !valid_date($v['end_date'])) $errs[] = 'start_date/end_date must be YYYY-MM-DD';
    elseif ($v['end_date'] < $v['start_date']) $errs[] = 'end_date is before start_date';
    if (!isset(TRAINING_STATUSES[$v['status']])) $errs[] = 'unknown status (use '.implode('/', array_keys(TRAINING_STATUSES)).')';
    return $errs;
}

/** Map a raw upload row (header-aware) to the course-record input shape. */
function cr_row_values(array $row, array $map): array {
    $cell = static function (string $key) use ($row, $map): string {
        if (!isset($map[$key])) return '';
        return trim((string)($row[$map[$key]] ?? ''));
    };
    $nature = $cell('nature') ?: 'Professional';
    $status = strtolower($cell('status') ?: 'pending');
    $management = [];
    foreach (['commandant','chief_instructor','course_coordinator','admin','school_accountant'] as $role) {
        $management[$role] = $cell($role);
    }
    $management['trainers'] = $cell('trainers');
    $management['other'] = $cell('other_management');
    return [
        'code' => $cell('code'), 'course_name' => $cell('course'), 'course_nature' => $nature,
        'school' => $cell('school'), 'place' => $cell('place'), 'intake' => $cell('intake'),
        'directorate' => $cell('directorate'), 'units' => $cell('units'),
        'start_date' => $cell('start_date'), 'end_date' => $cell('end_date'),
        'status' => $status, 'sponsor' => $cell('sponsor'), 'notes' => $cell('notes'),
        'management' => $management,
    ];
}

function cr_find_existing(PDO $pdo, array $v): ?int {
    $st = $pdo->prepare("SELECT id FROM course_records WHERE
        ( ? <> '' AND UPPER(code)=UPPER(?) )
        OR (LOWER(course_name)=LOWER(?) AND LOWER(school)=LOWER(?) AND LOWER(COALESCE(intake,''))=LOWER(?))
        ORDER BY id LIMIT 1");
    $st->execute([$v['code'], $v['code'], $v['course_name'], $v['school'], $v['intake']]);
    $id = $st->fetchColumn();
    return $id ? (int)$id : null;
}

/* ── POST handling ─────────────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'save_single');

    if ($action === 'save_single') {
        $d = [
            'code' => trim((string)($_POST['code'] ?? '')),
            'course_name' => trim((string)($_POST['course_name'] ?? '')),
            'course_nature' => trim((string)($_POST['course_nature'] ?? 'Professional')),
            'school' => trim((string)($_POST['school'] ?? '')),
            'place' => trim((string)($_POST['place'] ?? '')),
            'intake' => trim((string)($_POST['intake'] ?? '')),
            'directorate_id' => (int)($_POST['directorate_id'] ?? 0),
            'directorate' => trim((string)($_POST['directorate_name'] ?? '')),
            'unit_ids' => $_POST['unit_ids'] ?? [],
            'units' => trim((string)($_POST['units'] ?? '')),
            'start_date' => trim((string)($_POST['start_date'] ?? '')),
            'end_date' => trim((string)($_POST['end_date'] ?? '')),
            'status' => trim((string)($_POST['status'] ?? 'pending')),
            'sponsor' => trim((string)($_POST['sponsor'] ?? '')),
            'notes' => trim((string)($_POST['notes'] ?? '')),
            'management' => $_POST['management'] ?? [],
        ];
        if ((int)$d['directorate_id'] > 0) {
            $dr = $pdo->prepare('SELECT name FROM directorates WHERE id=?');
            $dr->execute([(int)$d['directorate_id']]);
            $d['directorate'] = (string)($dr->fetchColumn() ?: $d['directorate']);
        }
        try {
            $result = training_save_record($pdo, $d, $user, $editingId ?: null);
            log_activity($editingId ? 'Updated course record' : 'Created course record', 'course_record',
                $d['course_name'].' · '.$d['intake'], $result['id']);
            flash('msg', $result['was_update'] ? 'Course record updated.' : 'Course record '.$result['code'].' created.');
            header('Location: /course-records.php');
            exit;
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }

    if ($action === 'upload') {
        $conflict = in_array($_POST['on_conflict'] ?? '', ['skip','update'], true) ? $_POST['on_conflict'] : 'skip';
        $dry = !empty($_POST['dry_run']);
        $file = $_FILES['upload'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Choose a CSV or Excel file to upload.';
        } else {
            try {
                $table = training_normalize_table(training_read_table($file['tmp_name'], (string)$file['name']));
                $header = array_shift($table) ?: [];
                $map = training_column_map($header);
                $required = ['course','school','intake','start_date','end_date'];
                $missing = array_values(array_filter($required, static fn($k) => !isset($map[$k])));
                if ($missing) {
                    $errors[] = 'Upload is missing required column(s): '.implode(', ', array_map(static fn($k)=>TRAINING_UPLOAD_COLUMNS[$k] ?? $k, $missing)).'. Download the template for the correct format.';
                } else {
                    $staged = [];
                    foreach ($table as $i => $row) {
                        if (count(array_filter($row, static fn($v) => trim((string)$v) !== '')) === 0) continue;
                        $v = cr_row_values($row, $map);
                        $rowErrors = cr_check_row($v);
                        $existing = $rowErrors ? null : cr_find_existing($pdo, $v);
                        $staged[] = ['row'=>$i + 2, 'values'=>$v, 'errors'=>$rowErrors, 'existing'=>$existing];
                    }
                    if (!$staged) $errors[] = 'The file contained no data rows.';
                    else {
                        $_SESSION['training_import'] = [
                            'rows' => $staged, 'conflict' => $conflict, 'dry' => $dry,
                            'filename' => (string)$file['name'], 'created' => time(),
                        ];
                        $notice = count($staged).' row(s) staged from '.e((string)$file['name']).'. Review below, then confirm the import.';
                    }
                }
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    if ($action === 'confirm_import') {
        $batch = $_SESSION['training_import'] ?? null;
        if (!$batch || !is_array($batch)) {
            $errors[] = 'The preview has expired. Upload the file again.';
        } elseif (!empty($batch['dry'])) {
            unset($_SESSION['training_import']);
            flash('msg', 'Dry run complete — no records were saved.');
            header('Location: /new-course-record.php');
            exit;
        } else {
            $conflict = (string)($batch['conflict'] ?? 'skip');
            $ok = $updated = $skipped = $failed = 0;
            foreach ($batch['rows'] as $row) {
                if ($row['errors']) { $failed++; continue; }
                $v = $row['values'];
                $existingId = cr_find_existing($pdo, $v);
                if ($existingId && $conflict === 'skip') { $skipped++; continue; }
                try {
                    training_save_record($pdo, $v, $user, $existingId);
                    $existingId ? $updated++ : $ok++;
                    log_activity('Bulk course record import', 'course_record', $v['course_name'].' · '.$v['intake'], $existingId ?: 0,
                        'from '.(string)($batch['filename'] ?? 'upload'));
                } catch (Throwable $e) {
                    $failed++;
                    $errors[] = 'Row '.$row['row'].': '.$e->getMessage();
                }
            }
            unset($_SESSION['training_import']);
            flash('msg', "Import complete: {$ok} created, {$updated} updated, {$skipped} skipped, {$failed} failed.");
            header('Location: /course-records.php');
            exit;
        }
    }

    if ($action === 'clear_preview') {
        unset($_SESSION['training_import']);
        header('Location: /new-course-record.php');
        exit;
    }
}

$batch = $_SESSION['training_import'] ?? null;
$roster = training_staff_roster($pdo);
$rosterJson = json_encode($roster, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$mgRows = [];
if ($edit) {
    foreach ($edit['management'] as $m) $mgRows[$m['role']][] = $m;
}

include __DIR__ . '/../includes/header.php';
?>
<nav class="course-module-nav" aria-label="Course and training modules">
  <a href="/courses.php">On Courses</a>
  <a href="/course-records.php">Course Records</a>
  <a class="active" href="/new-course-record.php" aria-current="page"><?= $editingId ? 'Edit Course Record' : 'New Course Record' ?></a>
  <a href="/school-management.php">School Management</a>
</nav>
<div class="page-header">
  <div>
    <h1><?= $editingId ? 'Edit Course Record' : 'New Course Record' ?></h1>
    <div class="desc">One record per course intake. The school management team is captured and stays attached to that intake.</div>
  </div>
  <div class="action-bar">
    <?php if (!$editingId): ?>
    <button class="btn-icon btn-labeled bi-gold" type="button" id="open-new-record" style="width:auto;padding:0 14px;gap:6px">+ New Record</button>
    <?php endif; ?>
    <a class="btn-icon bi-secondary" href="/course-records.php" style="width:auto;padding:0 14px;gap:6px">Back to Course Records</a>
  </div>
</div>

<?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($notice !== ''): ?><div class="alert alert-success"><?= $notice ?></div><?php endif; ?>

<section class="card cr-record-workspace">
  <div class="cr-record-workspace-empty">
    <div class="cr-record-workspace-icon">+</div>
    <h2>Create a course record</h2>
    <p class="muted">Use the New Record form for a single intake or open Bulk Upload to import multiple records from CSV or Excel.</p>
    <button class="btn-icon btn-labeled bi-gold" type="button" id="open-new-record-workspace" style="width:auto;padding:0 16px;gap:7px">+ New Record</button>
  </div>
</section>

<dialog class="cr-dialog cr-record-dialog" id="new-record-dialog">
  <div class="cr-dialog-form">
    <div class="cr-dialog-head">
      <div><h2><?= $editingId ? 'Edit Course Record' : 'New Course Record' ?></h2><p><?= $editingId ? 'Update the intake details and frozen management snapshot.' : 'Create one intake or upload a batch.' ?></p></div>
      <button class="cr-dialog-close" type="button" id="close-new-record" aria-label="Close">&times;</button>
    </div>
    <div class="cr-record-tabs" role="tablist">
      <button type="button" class="is-active" data-cr-tab="single">Single Record</button>
      <button type="button" data-cr-tab="bulk">Bulk Upload</button>
    </div>
    <div class="cr-record-dialog-body">
<div class="cr-form-layout">
<section class="card cr-single-card" data-cr-tab-panel="single">
  <div class="chr"><div><h3><?= $editingId ? 'Edit record #'.(int)$editingId : 'Single course record' ?></h3><span class="muted" style="font-size:12px">Required fields are marked</span></div></div>
  <form method="post" class="cr-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_single">
    <div class="cr-form-grid">
      <label>Record code <span class="muted">(optional)</span><input name="code" value="<?= e($edit['code'] ?? '') ?>" placeholder="Auto-generated if blank"></label>
      <label>Course <span class="cr-required">Required</span><input name="course_name" required list="cr-courses" value="<?= e($edit['course_name'] ?? '') ?>" placeholder="e.g. Junior Staff Course"></label>
      <label>Course type<select name="course_nature"><?php foreach (TRAINING_NATURES as $n): ?><option<?= ($edit['course_nature'] ?? 'Professional')===$n?' selected':'' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
      <label>Training school <span class="cr-required">Required</span><input name="school" required list="cr-schools" id="cr-school" value="<?= e($edit['school'] ?? $schoolPrefill) ?>" placeholder="e.g. Police Training School Kabalye"></label>
      <label>Place<input name="place" value="<?= e($edit['place'] ?? '') ?>" placeholder="e.g. Kabalye"></label>
      <label>Intake <span class="cr-required">Required</span><input name="intake" required value="<?= e($edit['intake'] ?? '') ?>" placeholder="e.g. 2026 Intake 1"></label>
      <label>Directorate<select name="directorate_id" id="cr-directorate"><option value="">— select —</option><?php foreach ($ref['directorates'] as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($edit['directorate_id'] ?? 0)===(int)$d['id']?' selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select><input type="hidden" name="directorate_name" value="<?= e($edit['directorate'] ?? '') ?>"></label>
      <label>Units <span class="muted">(select any)</span><select name="unit_ids[]" multiple size="5" class="cr-units"><?php
        $selectedUnits = array_column($edit['units'] ?? [], 'unit_id');
        foreach ($ref['units'] as $u): ?><option value="<?= (int)$u['id'] ?>"<?= in_array((int)$u['id'], array_map('intval',$selectedUnits), true)?' selected':'' ?>><?= e($u['name']) ?><?= $u['directorate']?' — '.e($u['directorate']):'' ?></option><?php endforeach; ?></select></label>
      <label class="cr-wide">Additional units <span class="muted">(not in the registry — separate with ;)</span><input name="units" value="<?= e(implode('; ', array_filter(array_column($edit['units'] ?? [], 'unit_name'), static fn($n) => $n))) ?>" placeholder="e.g. ICT; Finance"></label>
      <label>Start date <span class="cr-required">Required</span><input type="date" name="start_date" id="cr-start" required value="<?= e($edit['start_date'] ?? date('Y-m-d')) ?>"></label>
      <label>End date <span class="cr-required">Required</span><input type="date" name="end_date" required value="<?= e($edit['end_date'] ?? date('Y-m-d')) ?>"></label>
      <label>Status<select name="status"><?php foreach (TRAINING_STATUSES as $v=>$l): ?><option value="<?= e($v) ?>"<?= ($edit['status'] ?? 'pending')===$v?' selected':'' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label>Sponsor<input name="sponsor" value="<?= e($edit['sponsor'] ?? '') ?>"></label>
      <label class="cr-wide">Notes<textarea name="notes" rows="2"><?= e($edit['notes'] ?? '') ?></textarea></label>
    </div>

    <div class="cr-management">
      <div class="cr-management-head">
        <div><h4>School management at this intake</h4><p class="muted">These entries are frozen with the intake. Fill from the school roster, then edit any name if needed.</p></div>
        <button type="button" class="btn-icon bi-secondary" id="cr-fill-roster" style="width:auto;padding:0 14px;gap:6px">Fill from roster</button>
      </div>
      <div class="cr-management-grid">
      <?php foreach (TRAINING_STAFF_ROLES as $slug=>$label):
        if ($slug === 'trainer') continue;
        $name = $mgRows[$slug][0]['name'] ?? '';
        $rank = $mgRows[$slug][0]['rank'] ?? '';
      ?>
        <div class="cr-mg-row">
          <label><?= e($label) ?><input name="management[<?= e($slug) ?>][name]" data-mg-name="<?= e($slug) ?>" value="<?= e($name) ?>" placeholder="Name"></label>
          <label>Rank<input name="management[<?= e($slug) ?>][rank]" data-mg-rank="<?= e($slug) ?>" value="<?= e($rank) ?>" placeholder="Rank"></label>
          <input type="hidden" name="management[<?= e($slug) ?>][position]" value="<?= e($label) ?>">
          <input type="hidden" name="management[<?= e($slug) ?>][employee_id]" data-mg-emp="<?= e($slug) ?>" value="<?= (int)($mgRows[$slug][0]['employee_id'] ?? 0) ?>">
        </div>
      <?php endforeach; ?>
        <label class="cr-wide">Trainers <span class="muted">(one per line)</span><textarea name="management[trainers]" data-mg-name="trainer" rows="3" placeholder="One trainer per line"><?= e(implode("\n", array_column($mgRows['trainer'] ?? [], 'name'))) ?></textarea></label>
      </div>
    </div>

    <div class="cr-form-foot">
      <button class="btn-icon bi-gold" type="submit" style="width:auto;padding:0 18px;gap:8px"><?= $editingId?'Save Changes':'Create Course Record' ?></button>
      <a class="btn-icon bi-secondary" href="/course-records.php" style="width:auto;padding:0 18px">Cancel</a>
    </div>
  </form>
  <datalist id="cr-courses"><?php foreach ($ref['courses'] as $c): ?><option value="<?= e($c['name']) ?>"><?php endforeach; ?></datalist>
  <datalist id="cr-schools"><?php foreach ($ref['schools'] as $s): ?><option value="<?= e($s['name']) ?>"><?php endforeach; ?></datalist>
</section>

<section class="card cr-bulk-card" data-cr-tab-panel="bulk" hidden>
  <div class="chr"><div><h3>Bulk upload</h3><span class="muted" style="font-size:12px">CSV or Excel (.xlsx) — column names are matched automatically</span></div></div>
  <form method="post" enctype="multipart/form-data" class="cr-upload-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <label>File<input type="file" name="upload" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
    <label>On duplicate record<select name="on_conflict"><option value="skip">Skip duplicates</option><option value="update">Update existing record</option></select></label>
    <label class="cr-check"><input type="checkbox" name="dry_run" value="1"> Preview only (do not import)</label>
    <div class="cr-form-foot">
      <button class="btn-icon bi-gold" type="submit" style="width:auto;padding:0 18px;gap:8px">Preview Upload</button>
      <a class="btn-icon bi-secondary" href="/new-course-record.php?tpl=csv" style="width:auto;padding:0 14px">CSV template</a>
      <a class="btn-icon bi-secondary" href="/new-course-record.php?tpl=xlsx" style="width:auto;padding:0 14px">Excel template</a>
    </div>
  </form>
  <div class="cr-column-help">
    <strong>Columns:</strong> <?= e(implode(' · ', array_values(TRAINING_UPLOAD_COLUMNS))) ?>
    <p class="muted">Required: course, school, intake, start_date, end_date. Dates use YYYY-MM-DD (Excel date cells are accepted). Separate multiple units with <code>;</code>.</p>
  </div>

  <?php if ($batch && is_array($batch)): ?>
  <div class="cr-preview">
    <div class="chr"><div><h3>Upload preview</h3><span class="muted" style="font-size:12px"><?= e((string)($batch['filename'] ?? '')) ?> · <?= count($batch['rows'] ?? []) ?> row(s)</span></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_preview"><button class="btn-icon bi-secondary bi-sm" type="submit" style="width:auto;padding:0 10px">Discard</button></form>
    </div>
    <div class="table-wrap"><table class="cr-mini"><thead><tr><th>Row</th><th>Course / Intake</th><th>School</th><th>Dates</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($batch['rows'] as $r): $v=$r['values']; ?>
      <tr><td><?= (int)$r['row'] ?></td><td><?= e($v['course_name']) ?><br><span class="muted"><?= e($v['intake']) ?></span></td>
        <td><?= e($v['school']) ?></td><td><?= e($v['start_date']) ?> → <?= e($v['end_date']) ?></td>
        <td><?php if ($r['errors']): ?><span class="cr-bad"><?= e(implode('; ', $r['errors'])) ?></span>
            <?php elseif ($r['existing']): ?><span class="cr-warn">Duplicate — <?= $batch['conflict']==='update'?'will update':'will skip' ?></span>
            <?php else: ?><span class="cr-ok">Ready</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if (!empty($batch['dry'])): ?><p class="muted">Dry run — no records will be saved.</p><?php endif; ?>
    <form method="post" class="cr-form-foot"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_import">
      <button class="btn-icon bi-gold" type="submit" style="width:auto;padding:0 18px;gap:8px">Confirm Import</button>
    </form>
  </div>
  <?php endif; ?>
</section>
</div>
    </div>
  </div>
</dialog>

<script id="cr-roster" type="application/json"><?= $rosterJson ?></script>
<script>
(function(){
  var recordDialog=document.getElementById('new-record-dialog');
  function openRecordDialog(){ if(recordDialog && !recordDialog.open) recordDialog.showModal(); }
  ['open-new-record','open-new-record-workspace'].forEach(function(id){
    var button=document.getElementById(id);
    if(button) button.addEventListener('click', openRecordDialog);
  });
  var closeRecord=document.getElementById('close-new-record');
  if(closeRecord) closeRecord.addEventListener('click', function(){ recordDialog.close(); });
  if(recordDialog) recordDialog.addEventListener('click', function(e){ if(e.target===recordDialog) recordDialog.close(); });
  document.querySelectorAll('[data-cr-tab]').forEach(function(tab){
    tab.addEventListener('click', function(){
      document.querySelectorAll('[data-cr-tab]').forEach(function(t){ t.classList.remove('is-active'); });
      tab.classList.add('is-active');
      document.querySelectorAll('[data-cr-tab-panel]').forEach(function(panel){
        panel.hidden = panel.getAttribute('data-cr-tab-panel') !== tab.getAttribute('data-cr-tab');
      });
      var layout=document.querySelector('.cr-record-dialog-body .cr-form-layout');
      if(layout) layout.classList.toggle('bulk-active', tab.getAttribute('data-cr-tab') === 'bulk');
    });
  });
  <?php if ($editingId || $batch): ?>openRecordDialog();<?php endif; ?>
  <?php if ($batch): ?>document.querySelector('[data-cr-tab="bulk"]').click();<?php endif; ?>
  var roster = JSON.parse(document.getElementById('cr-roster').textContent || '[]');
  var schoolInput = document.getElementById('cr-school');
  var startInput = document.getElementById('cr-start');
  function setInput(selector, value){
    var el = document.querySelector(selector);
    if (el && !el.value.trim() && value) { el.value = value; return true; }
    return false;
  }
  document.getElementById('cr-fill-roster').addEventListener('click', function(){
    var school = (schoolInput.value || '').trim().toLowerCase();
    var asOf = startInput.value || new Date().toISOString().slice(0,10);
    var count = 0;
    roster.forEach(function(m){
      if ((m.school_name || '').trim().toLowerCase() !== school) return;
      if (m.start_date && m.start_date > asOf) return;
      if (m.end_date && m.end_date < asOf) return;
      var emp = m.employee_id ? String(m.employee_id) : '0';
      if (m.role === 'trainer') {
        var ta = document.querySelector('[data-mg-name="trainer"]');
        if (ta && !ta.value.trim()) { ta.value = m.name; count++; }
        return;
      }
      if (setInput('[data-mg-name="'+m.role+'"]', m.name)) count++;
      setInput('[data-mg-rank="'+m.role+'"]', m.rank || '');
      setInput('[data-mg-emp="'+m.role+'"]', emp);
    });
    alert(count ? 'Roster members filled. Review the names before saving.' : 'No roster members are in post for this school on the selected date.');
  });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
