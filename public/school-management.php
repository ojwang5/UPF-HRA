<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/training_data.php';
$user = require_training_manager();
$page = 'school_management';
$page_title = 'School Management';
$page_css = '/assets/training.css';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'add_school') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') throw new InvalidArgumentException('Enter the school name.');
            $pdo->prepare('INSERT IGNORE INTO training_schools (name,place,created_by) VALUES (?,?,?)')
                ->execute([$name, trim((string)($_POST['place'] ?? '')) ?: null, $user['id']]);
            log_activity('Added training school', 'training_school', $name);
            flash('msg', 'Training school added.');
        } elseif ($action === 'update_school' && $id) {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') throw new InvalidArgumentException('Enter the school name.');
            $pdo->prepare('UPDATE training_schools SET name=?, place=? WHERE id=?')
                ->execute([$name, trim((string)($_POST['place'] ?? '')) ?: null, $id]);
            log_activity('Updated training school', 'training_school', $name, $id);
            flash('msg', 'Training school updated.');
        } elseif ($action === 'delete_school' && $id) {
            $pdo->prepare('DELETE FROM training_schools WHERE id=?')->execute([$id]);
            log_activity('Deleted training school', 'training_school', '#'.$id, $id);
            flash('msg', 'Training school deleted.');
        } elseif ($action === 'add_staff' || $action === 'update_staff') {
            $schoolId = (int)($_POST['school_id'] ?? 0);
            $role = (string)($_POST['role'] ?? '');
            if (!$schoolId) throw new InvalidArgumentException('Select a training school.');
            if (!isset(TRAINING_STAFF_ROLES[$role])) throw new InvalidArgumentException('Choose a valid management role.');
            $empId = (int)($_POST['employee_id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $rank = trim((string)($_POST['rank'] ?? ''));
            if ($empId) {
                $st = $pdo->prepare('SELECT full_name, rank FROM employees WHERE id=? AND active=1');
                $st->execute([$empId]);
                if (!$emp = $st->fetch()) throw new InvalidArgumentException('Select an active employee.');
                $name = (string)$emp['full_name'];
                $rank = (string)$emp['rank'];
            } elseif ($name === '') {
                throw new InvalidArgumentException('Enter a name or select an employee.');
            }
            $start = trim((string)($_POST['start_date'] ?? ''));
            $end = trim((string)($_POST['end_date'] ?? ''));
            if ($start !== '' && !valid_date($start)) throw new InvalidArgumentException('Invalid start date.');
            if ($end !== '' && !valid_date($end)) throw new InvalidArgumentException('Invalid end date.');
            if ($start !== '' && $end !== '' && $end < $start) throw new InvalidArgumentException('End date cannot be before start date.');
            $fields = [$schoolId, $role, $empId ?: null, $name, $rank ?: null,
                trim((string)($_POST['phone'] ?? '')) ?: null, trim((string)($_POST['email'] ?? '')) ?: null,
                $start ?: null, $end ?: null, trim((string)($_POST['notes'] ?? '')) ?: null,
                !empty($_POST['active']) ? 1 : 0];
            if ($action === 'add_staff') {
                $pdo->prepare('INSERT INTO training_school_staff
                    (school_id,role,employee_id,name,rank,phone,email,start_date,end_date,notes,active,created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([...$fields, $user['id']]);
                flash('msg', TRAINING_STAFF_ROLES[$role].' added to the school management team.');
            } else {
                if (!$id) throw new InvalidArgumentException('Record not found.');
                $pdo->prepare('UPDATE training_school_staff SET school_id=?,role=?,employee_id=?,name=?,rank=?,
                    phone=?,email=?,start_date=?,end_date=?,notes=?,active=? WHERE id=?')
                    ->execute([...$fields, $id]);
                flash('msg', 'Management record updated.');
            }
            log_activity($action === 'add_staff' ? 'Added school management' : 'Updated school management',
                'training_school_staff', $name, $id);
            $_GET['school'] = (string)$schoolId;
        } elseif ($action === 'delete_staff' && $id) {
            $pdo->prepare('DELETE FROM training_school_staff WHERE id=?')->execute([$id]);
            log_activity('Removed school management', 'training_school_staff', '#'.$id, $id);
            flash('msg', 'Management record removed. Intake snapshots are unaffected.');
        }
    } catch (Throwable $e) {
        flash('err', $e->getMessage());
    }
    $target = (int)($_GET['school'] ?? 0);
    header('Location: /school-management.php'.($target ? '?school='.$target : ''));
    exit;
}

$schools = $pdo->query('SELECT t.*,
    (SELECT COUNT(*) FROM training_school_staff s WHERE s.school_id=t.id AND s.active=1) AS team_size,
    (SELECT COUNT(*) FROM course_records cr WHERE cr.school_id=t.id) AS intakes
    FROM training_schools t ORDER BY t.name')->fetchAll();
$selectedId = (int)($_GET['school'] ?? ($schools[0]['id'] ?? 0));
$selected = null;
foreach ($schools as $s) if ((int)$s['id'] === $selectedId) { $selected = $s; break; }
$showHistory = !empty($_GET['history']);
$roster = $selected ? training_staff_roster($pdo, $selectedId, null, $showHistory) : [];
if (!$showHistory) {
    $today = date('Y-m-d');
    $roster = array_values(array_filter($roster, static function (array $r) use ($today): bool {
        return (empty($r['start_date']) || $r['start_date'] <= $today)
            && (empty($r['end_date']) || $r['end_date'] >= $today);
    }));
}
$employees = $pdo->query("SELECT e.id, e.service_no, e.rank, e.full_name, e.directorate, e.unit
                          FROM employees e WHERE e.active=1 ORDER BY e.rank, e.full_name")->fetchAll();
$staffCounts = [];
foreach ($roster as $r) $staffCounts[$r['role']] = ($staffCounts[$r['role']] ?? 0) + 1;
$runningCourses = (int)$pdo->query("SELECT COUNT(*) FROM course_records WHERE status='ongoing'")->fetchColumn();
$totalPoliceCourses = (int)$pdo->query("SELECT COUNT(*) FROM courses")->fetchColumn();
$totalTrainingSchools = count($schools);

include __DIR__ . '/../includes/header.php';
?>
<nav class="course-module-nav" aria-label="Course and training modules">
  <a href="/courses.php">On Courses</a>
  <a href="/course-records.php">Course Records</a>
  <a href="/new-course-record.php">New Course Record</a>
  <a class="active" href="/school-management.php" aria-current="page">School Management</a>
</nav>
<div class="page-header">
  <div><h1>School Management</h1><div class="desc">Manage training schools and the management bodies attached to each school. Intake snapshots keep the team as it was at that time.</div></div>
  <div class="action-bar">
    <button class="btn-icon btn-labeled bi-gold" type="button" id="open-add-school" style="width:auto;padding:0 14px;gap:6px">+ Add School</button>
    <a class="btn-icon bi-secondary" href="/course-records.php" style="width:auto;padding:0 14px;gap:6px">Course Records</a>
  </div>
</div>
<?php if ($m=flash('msg')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>
<?php if ($m=flash('err')): ?><div class="alert alert-error"><?= e($m) ?></div><?php endif; ?>

<div class="cr-stat-grid">
  <div class="cr-stat-card cr-stat-running">
    <span class="cr-stat-label">Courses running</span>
    <strong><?= $runningCourses ?></strong>
    <span class="cr-stat-hint">Ongoing course intakes</span>
  </div>
  <div class="cr-stat-card cr-stat-courses">
    <span class="cr-stat-label">Police courses</span>
    <strong><?= $totalPoliceCourses ?></strong>
    <span class="cr-stat-hint">Registered course names</span>
  </div>
  <div class="cr-stat-card cr-stat-schools">
    <span class="cr-stat-label">Training schools</span>
    <strong><?= $totalTrainingSchools ?></strong>
    <span class="cr-stat-hint">Registered institutions</span>
  </div>
</div>

<dialog class="cr-dialog" id="add-school-dialog">
  <form method="post" class="cr-dialog-form">
    <div class="cr-dialog-head">
      <div><h2>Add Training School</h2><p>Register a new training institution.</p></div>
      <button class="cr-dialog-close" type="button" data-close-cr-dialog="add-school-dialog" aria-label="Close">&times;</button>
    </div>
    <div class="cr-dialog-body cr-dialog-grid">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_school">
      <label>School name <span class="cr-required">Required</span><input name="name" required placeholder="e.g. Police Training School Kabalye"></label>
      <label>Place<input name="place" placeholder="Town / location"></label>
    </div>
    <div class="cr-dialog-foot">
      <button class="btn-icon bi-secondary" type="button" data-close-cr-dialog="add-school-dialog">Cancel</button>
      <button class="btn-icon bi-gold" type="submit">Add School</button>
    </div>
  </form>
</dialog>

<div class="cr-school-layout">
  <aside class="card cr-school-list">
    <div class="chr"><h3>Training schools</h3><span class="badge badge-admin"><?= count($schools) ?></span></div>
    <div class="cr-school-list-tools">
      <button class="btn-icon bi-gold bi-sm" type="button" id="open-add-school-list" style="width:auto;padding:0 12px">+ Add School</button>
    </div>
    <?php foreach ($schools as $s): ?>
      <a class="cr-school-item<?= (int)$s['id']===$selectedId?' is-active':'' ?>" href="/school-management.php?school=<?= (int)$s['id'] ?>">
        <strong><?= e($s['name']) ?></strong>
        <span><?= e($s['place'] ?: 'No place recorded') ?></span>
        <small><?= (int)$s['team_size'] ?> in post · <?= (int)$s['intakes'] ?> intakes</small>
      </a>
    <?php endforeach; ?>
    <?php if (!$schools): ?><p class="muted" style="padding:14px">No training schools yet. Add the first one above.</p><?php endif; ?>
  </aside>

  <section class="cr-school-main">
    <?php if (!$selected): ?>
      <div class="card"><p class="muted" style="padding:24px">Select or add a training school to manage its team.</p></div>
    <?php else: ?>
    <div class="card">
      <div class="chr cr-selected-school">
        <div><h3><?= e($selected['name']) ?></h3><span class="muted" style="font-size:12px"><?= e($selected['place'] ?: 'No place recorded') ?></span></div>
        <div class="action-bar">
          <button class="btn-icon bi-secondary bi-sm" type="button" id="open-edit-school" style="width:auto;padding:0 12px">Edit School</button>
          <a class="btn-icon bi-gold bi-sm" href="/new-course-record.php?school=<?= (int)$selected['id'] ?>" style="width:auto;padding:0 12px;gap:6px">+ New Course Record</a>
          <form method="post" data-confirm="Delete this school? Management records will be removed; course records using it must be reassigned first." style="margin:0">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_school"><input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
            <button class="btn-icon bi-danger bi-sm" type="submit" style="width:auto;padding:0 12px">Delete</button>
          </form>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="chr">
        <div><h3>Management body</h3><span class="muted" style="font-size:12px">Roles currently in post at <?= e($selected['name']) ?></span></div>
        <div class="action-bar">
          <button class="btn-icon bi-gold bi-sm" type="button" id="open-add-staff" style="width:auto;padding:0 12px">+ Add Member</button>
          <a class="btn-icon bi-secondary bi-sm" href="/school-management.php?school=<?= (int)$selected['id'] ?><?= $showHistory?'':'&history=1' ?>" style="width:auto;padding:0 12px"><?= $showHistory?'Show current only':'Show history' ?></a>
        </div>
      </div>
      <div class="cr-role-grid">
        <?php foreach (TRAINING_STAFF_ROLES as $slug=>$label): ?>
          <?php $people = array_values(array_filter($roster, static fn($r) => $r['role']===$slug)); ?>
          <div class="cr-role-card">
            <h4><?= e($label) ?> <span class="badge"><?= count($people) ?></span></h4>
            <?php if ($people): foreach ($people as $p): ?>
              <div class="cr-person">
                <strong><?= e($p['name']) ?></strong>
                <span><?= e($p['rank'] ?: 'No rank') ?><?= $p['phone']?' · '.e($p['phone']):'' ?></span>
                <small><?= e($p['start_date'] ?: 'Start not set') ?> → <?= e($p['end_date'] ?: 'present') ?></small>
                <div class="cr-person-actions">
                  <button type="button" class="btn-icon bi-secondary bi-sm" data-cr-edit-staff="<?= (int)$p['id'] ?>" style="width:auto;padding:0 8px">Edit</button>
                  <form method="post" style="display:inline" data-confirm="Remove this management member?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_staff"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button class="btn-icon bi-danger bi-sm" type="submit" style="width:auto;padding:0 8px">Remove</button>
                  </form>
                </div>
              </div>
            <?php endforeach; else: ?><p class="muted">No one recorded for this role.</p><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <dialog class="cr-dialog" id="edit-school-dialog">
      <form method="post" class="cr-dialog-form">
        <div class="cr-dialog-head">
          <div><h2>Edit Training School</h2><p>Update school details or remove the institution.</p></div>
          <button class="cr-dialog-close" type="button" data-close-cr-dialog="edit-school-dialog" aria-label="Close">&times;</button>
        </div>
        <div class="cr-dialog-body cr-dialog-grid">
          <?= csrf_field() ?><input type="hidden" name="action" value="update_school"><input type="hidden" name="id" value="<?= (int)$selected['id'] ?>">
          <label>School name <span class="cr-required">Required</span><input name="name" value="<?= e($selected['name']) ?>" required></label>
          <label>Place<input name="place" value="<?= e($selected['place'] ?? '') ?>"></label>
        </div>
        <div class="cr-dialog-foot">
          <button class="btn-icon bi-secondary" type="button" data-close-cr-dialog="edit-school-dialog">Cancel</button>
          <button class="btn-icon bi-gold" type="submit">Save Changes</button>
        </div>
      </form>
    </dialog>

    <dialog class="cr-dialog cr-staff-dialog" id="staff-dialog">
      <form method="post" class="cr-dialog-form" id="cr-staff-form">
        <div class="cr-dialog-head">
          <div><h2 id="staff-dialog-title">Add Management Member</h2><p>Assign a current or historical member to this training school.</p></div>
          <button class="cr-dialog-close" type="button" data-close-cr-dialog="staff-dialog" aria-label="Close">&times;</button>
        </div>
        <div class="cr-dialog-body cr-staff-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_staff"><input type="hidden" name="id" value="0" id="cr-staff-id">
          <input type="hidden" name="school_id" value="<?= (int)$selected['id'] ?>">
          <label>Role<select name="role" required><?php foreach (TRAINING_STAFF_ROLES as $slug=>$label): ?><option value="<?= e($slug) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
          <label>Employee <span class="muted">(optional)</span><select name="employee_id" data-personnel-search data-ps-placeholder="Search service number, rank or name…"><option value="">— enter a name instead —</option><?php foreach ($employees as $emp): ?><option value="<?= (int)$emp['id'] ?>"><?= e(strtoupper($emp['rank']).' '.strtoupper($emp['full_name'])) ?><?= $emp['directorate']?' — '.e($emp['directorate']):'' ?></option><?php endforeach; ?></select></label>
          <label>Name <span class="muted">(if no employee)</span><input name="name" id="cr-staff-name" placeholder="Full name"></label>
          <label>Rank<input name="rank" id="cr-staff-rank" placeholder="e.g. SSP"></label>
          <label>Start date<input type="date" name="start_date"></label>
          <label>End date<input type="date" name="end_date" placeholder="Leave blank if still in post"></label>
          <label>Phone<input name="phone"></label>
          <label>Email<input type="email" name="email"></label>
          <label class="cr-wide">Notes<textarea name="notes" rows="2"></textarea></label>
          <label class="cr-check cr-wide"><input type="checkbox" name="active" value="1" checked> In post / active</label>
        </div>
        <div class="cr-dialog-foot">
          <button class="btn-icon bi-secondary" type="button" id="cr-staff-reset">Clear</button>
          <button class="btn-icon bi-gold" type="submit" id="cr-staff-submit">Add Member</button>
        </div>
      </form>
    </dialog>
    <?php endif; ?>
  </section>
</div>

<script id="cr-staff-data" type="application/json"><?= json_encode($roster, JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?></script>
<script>
(function(){
  function openDialog(id){ var dialog=document.getElementById(id); if(dialog) dialog.showModal(); }
  function closeDialog(id){ var dialog=document.getElementById(id); if(dialog) dialog.close(); }
  document.querySelectorAll('[data-close-cr-dialog]').forEach(function(btn){
    btn.addEventListener('click', function(){ closeDialog(btn.getAttribute('data-close-cr-dialog')); });
  });
  ['add-school-dialog'].forEach(function(id){
    var dialog=document.getElementById(id);
    if(dialog) dialog.addEventListener('click', function(e){ if(e.target===dialog) dialog.close(); });
  });
  var addSchoolHeader=document.getElementById('open-add-school');
  var addSchoolList=document.getElementById('open-add-school-list');
  if(addSchoolHeader) addSchoolHeader.addEventListener('click', function(){ openDialog('add-school-dialog'); });
  if(addSchoolList) addSchoolList.addEventListener('click', function(){ openDialog('add-school-dialog'); });
  var editSchool=document.getElementById('open-edit-school');
  if(editSchool) editSchool.addEventListener('click', function(){ openDialog('edit-school-dialog'); });

  var people = JSON.parse(document.getElementById('cr-staff-data').textContent || '[]');
  var form = document.getElementById('cr-staff-form');
  if (!form) return;
  var byId = {};
  people.forEach(function(p){ byId[p.id] = p; });
  var staffDialog=document.getElementById('staff-dialog');
  var staffTitle=document.getElementById('staff-dialog-title');
  var addStaff=document.getElementById('open-add-staff');
  if(addStaff) addStaff.addEventListener('click', function(){
    form.reset();
    form.querySelector('[name="action"]').value='add_staff';
    document.getElementById('cr-staff-id').value='0';
    staffTitle.textContent='Add Management Member';
    document.getElementById('cr-staff-submit').textContent='Add Member';
    openDialog('staff-dialog');
  });
  document.querySelectorAll('[data-cr-edit-staff]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var p = byId[btn.getAttribute('data-cr-edit-staff')];
      if (!p) return;
      form.querySelector('[name="action"]').value = 'update_staff';
      document.getElementById('cr-staff-id').value = p.id;
      form.querySelector('[name="role"]').value = p.role;
      document.getElementById('cr-staff-name').value = p.name || '';
      document.getElementById('cr-staff-rank').value = p.rank || '';
      form.querySelector('[name="start_date"]').value = p.start_date || '';
      form.querySelector('[name="end_date"]').value = p.end_date || '';
      form.querySelector('[name="phone"]').value = p.phone || '';
      form.querySelector('[name="email"]').value = p.email || '';
      form.querySelector('[name="notes"]').value = p.notes || '';
      form.querySelector('[name="active"]').checked = Number(p.active) === 1;
      staffTitle.textContent='Edit Management Member';
      document.getElementById('cr-staff-submit').textContent = 'Save changes';
      openDialog('staff-dialog');
    });
  });
  document.getElementById('cr-staff-reset').addEventListener('click', function(){
    form.reset();
    form.querySelector('[name="action"]').value='add_staff';
    document.getElementById('cr-staff-id').value='0';
    staffTitle.textContent='Add Management Member';
    document.getElementById('cr-staff-submit').textContent='Add Member';
  });
  if(staffDialog) staffDialog.addEventListener('click', function(e){ if(e.target===staffDialog) staffDialog.close(); });
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
