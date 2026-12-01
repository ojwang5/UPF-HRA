<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.settings.manage');

$tab = (string)($_GET['tab'] ?? 'general');
if (!in_array($tab, ['general','ranks','permissions'], true)) $tab = 'general';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'settings') {
        $keys = [
            'fm_elevated_lifetime' => ['Elevated mode lifetime (seconds)', 60, 86400],
            'fm_elevated_idle' => ['Elevated idle expiry (seconds)', 60, 7200],
            'fm_verify_max_attempts' => ['Failed verification attempts before lockout', 1, 20],
            'fm_verify_lockout_minutes' => ['Verification lockout (minutes)', 1, 1440],
            'fm_alert_approaching_days' => ['Approaching return window (days)', 1, 90],
            'fm_inventory_stale_days' => ['Inventory considered stale after (days)', 1, 365],
            'fm_document_max_bytes' => ['Maximum document size (bytes)', 1024, 52428800],
            'fm_file_no_prefix' => ['Generated file number prefix', null, null],
            'fm_overdue_escalation_days' => ['Overdue escalation after (days)', 1, 90],
        ];
        foreach ($keys as $key => $rule) {
            if (!isset($_POST[$key])) continue;
            $raw = trim((string)$_POST[$key]);
            if ($rule[1] !== null) {
                $num = (int)$raw;
                if ($num < $rule[1] || $num > $rule[2]) {
                    $notice = 'Invalid value for ' . $rule[0] . '.';
                    break;
                }
                $raw = (string)$num;
            } elseif ($raw === '') {
                $notice = $rule[0] . ' cannot be empty.';
                break;
            }
            fm_set_setting($key, $raw);
        }
        if ($notice === '') {
            $notice = 'Settings saved.';
            fm_audit('File settings updated', 'settings', 0, '', 'Configuration values changed');
        }
    } elseif ($action === 'rank_add') {
        $rank = strtoupper(trim((string)($_POST['rank'] ?? '')));
        $registry = (string)($_POST['registry_code'] ?? '');
        if ($rank === '' || !in_array($registry, FM_REGISTRY_CODES, true)) {
            $notice = 'A rank and registry are required.';
        } elseif (($fixedRegistry = fm_fixed_registry_for_rank($rank)) !== null) {
            $notice = 'The standard rank ' . $rank . ' is fixed to ' . fm_registry_name($fixedRegistry) . '.';
        } else {
            db()->prepare("INSERT INTO fm_rank_registry_rules (rank,registry_code,notes,active)
                           VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE registry_code=VALUES(registry_code),
                           active=1, notes=VALUES(notes)")
                ->execute([$rank, $registry, trim((string)($_POST['notes'] ?? '')) ?: null]);
            fm_audit('Rank rule updated', 'settings', 0, $rank, 'Registry: ' . fm_registry_name($registry));
            $notice = 'Rank rule saved.';
        }
    } elseif ($action === 'rank_delete') {
        $id = (int)($_POST['id'] ?? 0);
        $rankStmt = db()->prepare('SELECT rank FROM fm_rank_registry_rules WHERE id=?');
        $rankStmt->execute([$id]);
        $rank = (string)$rankStmt->fetchColumn();
        if ($rank === '') {
            $notice = 'Could not remove the rank rule: it no longer exists.';
        } elseif (($fixedRegistry = fm_fixed_registry_for_rank($rank)) !== null) {
            $notice = 'The standard rank ' . $rank . ' has a fixed registry assignment.';
        } else {
            db()->prepare('DELETE FROM fm_rank_registry_rules WHERE id=?')->execute([$id]);
            $notice = 'Rank rule removed.';
            fm_audit('Rank rule removed', 'settings', $id, $rank, '');
        }
    } elseif ($action === 'permissions') {
        $matrix = $_POST['perm'] ?? [];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("INSERT INTO fm_permissions (role_code,permission_code,allowed) VALUES (?,?,?)
                                 ON DUPLICATE KEY UPDATE allowed=VALUES(allowed)");
            foreach (array_keys(FM_ROLES) as $role) {
                foreach (FM_PERMISSIONS as $perm) {
                    $allowed = isset($matrix[$role][$perm]) ? 1 : 0;
                    // The platform super admin cannot accidentally lose access.
                    if ($role === 'fm_super_admin') $allowed = 1;
                    $st->execute([$role, $perm, $allowed]);
                }
            }
            $pdo->commit();
            $notice = 'Permission matrix saved.';
            fm_audit('Permission matrix updated', 'settings', 0, '', 'Role permissions changed');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $notice = 'Could not save the permission matrix.';
        }
    }
}

$settings = [];
foreach (db()->query('SELECT `key`,`value` FROM fm_settings')->fetchAll() as $s) $settings[$s['key']] = $s['value'];
$rules = db()->query('SELECT * FROM fm_rank_registry_rules ORDER BY registry_code, rank')->fetchAll();
$permissionRows = [];
foreach (db()->query('SELECT role_code,permission_code,allowed FROM fm_permissions')->fetchAll() as $r) {
    $permissionRows[$r['role_code']][$r['permission_code']] = (int)$r['allowed'];
}

fm_page_start('File Management Settings', 'settings', $user);
fm_heading('File Management Settings',
    'Runtime configuration is stored in the shared database. Changes take effect on the next request.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'Invalid') || str_contains($notice,'Could not') || str_contains($notice,'required') || str_contains($notice,'cannot') || str_contains($notice,'fixed') ? 'fm-alert-error' : 'fm-alert-success' ?>"><?= e($notice) ?></div><?php endif; ?>

<div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">
  <a class="fm-btn <?= $tab==='general'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/settings.php?tab=general">General &amp; security</a>
  <a class="fm-btn <?= $tab==='ranks'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/settings.php?tab=ranks">Rank rules</a>
  <a class="fm-btn <?= $tab==='permissions'?'fm-btn-navy':'fm-btn-outline' ?> fm-btn-sm" href="/file/settings.php?tab=permissions">Permission matrix</a>
</div>

<?php if ($tab === 'general'): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>General &amp; security settings</h2><span class="badge badge-slate">Schema v<?= FM_SCHEMA_VERSION ?></span></div>
  <div class="fm-card-body">
    <form method="post" action="/file/settings.php?tab=general">
      <?= csrf_field() ?><input type="hidden" name="action" value="settings">
      <div class="fm-form-grid">
        <div class="fm-field"><label>Elevated mode lifetime (seconds)</label>
          <input class="fm-control" type="number" min="60" max="86400" name="fm_elevated_lifetime" value="<?= e((string)($settings['fm_elevated_lifetime'] ?? '7200')) ?>"></div>
        <div class="fm-field"><label>Elevated idle expiry (seconds)</label>
          <input class="fm-control" type="number" min="60" max="7200" name="fm_elevated_idle" value="<?= e((string)($settings['fm_elevated_idle'] ?? '900')) ?>"></div>
        <div class="fm-field"><label>Failed attempts before lockout</label>
          <input class="fm-control" type="number" min="1" max="20" name="fm_verify_max_attempts" value="<?= e((string)($settings['fm_verify_max_attempts'] ?? '5')) ?>"></div>
        <div class="fm-field"><label>Lockout duration (minutes)</label>
          <input class="fm-control" type="number" min="1" max="1440" name="fm_verify_lockout_minutes" value="<?= e((string)($settings['fm_verify_lockout_minutes'] ?? '15')) ?>"></div>
        <div class="fm-field"><label>Approaching return window (days)</label>
          <input class="fm-control" type="number" min="1" max="90" name="fm_alert_approaching_days" value="<?= e((string)($settings['fm_alert_approaching_days'] ?? '7')) ?>"></div>
        <div class="fm-field"><label>Inventory stale after (days)</label>
          <input class="fm-control" type="number" min="1" max="365" name="fm_inventory_stale_days" value="<?= e((string)($settings['fm_inventory_stale_days'] ?? '90')) ?>"></div>
        <div class="fm-field"><label>Maximum document size (bytes)</label>
          <input class="fm-control" type="number" min="1024" max="52428800" name="fm_document_max_bytes" value="<?= e((string)($settings['fm_document_max_bytes'] ?? '10485760')) ?>"></div>
        <div class="fm-field"><label>Generated file number prefix</label>
          <input class="fm-control" name="fm_file_no_prefix" value="<?= e((string)($settings['fm_file_no_prefix'] ?? 'UPF/FM')) ?>"></div>
        <div class="fm-field"><label>Overdue escalation after (days)</label>
          <input class="fm-control" type="number" min="1" max="90" name="fm_overdue_escalation_days" value="<?= e((string)($settings['fm_overdue_escalation_days'] ?? '7')) ?>"></div>
      </div>
      <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Save settings</button></div>
    </form>
  </div>
</section>
<?php elseif ($tab === 'ranks'): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Physical registry arrangement</h2><span class="badge badge-slate">Fixed rule</span></div>
  <div class="fm-card-body">
    <div class="fm-form-grid">
      <div class="fm-field"><label>AP Registry</label><input class="fm-control" value="Force number — ascending" disabled></div>
      <div class="fm-field"><label>Open Registry</label><input class="fm-control" value="Grouped alphabetically — A–Z ascending" disabled></div>
      <div class="fm-field"><label>Confidential Registry</label><input class="fm-control" value="Grouped alphabetically — A–Z ascending" disabled></div>
      <div class="fm-field"><label>Pension Registry</label><input class="fm-control" value="Force number — ascending" disabled></div>
    </div>
    <p style="font-size:11px;color:var(--fm-muted);margin:10px 0 0">
      Rank rules decide which registry a file belongs to. The arrangement above controls the order in which files are displayed and filed.
    </p>
  </div>
</section>
<section class="fm-card">
  <div class="fm-card-head"><h2>Add rank rule</h2></div>
  <div class="fm-card-body">
    <form method="post" action="/file/settings.php?tab=ranks">
      <?= csrf_field() ?><input type="hidden" name="action" value="rank_add">
      <div class="fm-form-grid">
        <div class="fm-field"><label>Rank (exact, e.g. SGT)</label><input class="fm-control" name="rank" required></div>
        <div class="fm-field"><label>Registry</label><select class="fm-control" name="registry_code">
          <?php foreach (FM_REGISTRY_CODES as $code): ?><option value="<?= e($code) ?>"><?= e(fm_registry_name($code)) ?></option><?php endforeach; ?>
        </select></div>
        <div class="fm-field wide"><label>Notes</label><input class="fm-control" name="notes"></div>
      </div>
      <p style="font-size:11px;color:var(--fm-muted);margin:10px 0 0">
        Standard UPF ranks are fixed: Civilian through HCM → AP; AIP and above → Open. Additional HRAS rank names can be mapped here.
      </p>
      <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Save rule</button></div>
    </form>
  </div>
</section>
<section class="fm-card">
  <div class="fm-card-head"><h2>Configured rank rules</h2><span class="badge badge-slate"><?= count($rules) ?></span></div>
  <div class="fm-card-body tight"><div class="fm-table-wrap"><table class="fm-table">
    <thead><tr><th>Rank</th><th>Registry</th><th>Notes</th><th>Active</th><th></th></tr></thead>
    <tbody><?php foreach ($rules as $r):
      $fixedRegistry = fm_fixed_registry_for_rank((string)$r['rank']);
      $displayRegistry = $fixedRegistry ?? fm_normalize_registry((string)$r['registry_code']);
    ?><tr>
      <td><strong><?= e((string)$r['rank']) ?></strong></td>
      <td><?= e(fm_registry_name($displayRegistry)) ?></td>
      <td><?= e((string)($r['notes'] ?: '—')) ?></td>
      <td><?= $fixedRegistry !== null ? '<span class="badge badge-blue">Fixed</span>' : ($r['active'] ? '<span class="badge badge-green">Yes</span>' : '<span class="badge badge-slate">No</span>') ?></td>
      <td><?php if ($fixedRegistry === null): ?><form method="post" action="/file/settings.php?tab=ranks"><?= csrf_field() ?>
        <input type="hidden" name="action" value="rank_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="fm-btn fm-btn-danger fm-btn-sm" type="submit">Remove</button></form><?php else: ?>—<?php endif; ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div></div>
</section>
<?php else: ?>
<form method="post" action="/file/settings.php?tab=permissions">
  <?= csrf_field() ?><input type="hidden" name="action" value="permissions">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Role permission matrix</h2>
      <span class="badge badge-slate">Super Administrator is always unrestricted</span></div>
    <div class="fm-card-body tight">
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th style="min-width:220px">Permission</th>
          <?php foreach (FM_ROLES as $label): ?><th style="text-align:center;font-size:10px"><?= e($label) ?></th><?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach (FM_PERMISSIONS as $perm): ?>
          <tr><td style="font-size:12px"><?= e($perm) ?></td>
          <?php foreach (FM_ROLES as $code => $label):
            $allowed = $permissionRows[$code][$perm] ?? (in_array($perm, fm_default_permissions()[$code] ?? [], true) ? 1 : 0);
          ?>
            <td style="text-align:center">
              <input type="checkbox" name="perm[<?= e($code) ?>][<?= e($perm) ?>]" value="1"
                     <?= $allowed ? 'checked' : '' ?> <?= $code==='fm_super_admin'?'disabled checked':'' ?>
                     aria-label="<?= e($label . ' — ' . $perm) ?>">
            </td>
          <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </section>
  <div style="margin-bottom:24px"><button class="fm-btn fm-btn-primary" type="submit">Save permission matrix</button></div>
</form>
<?php endif; ?>

<?php fm_page_end(); ?>
