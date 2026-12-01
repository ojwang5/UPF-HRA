<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.user.manage');

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'assign') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $role = (string)($_POST['role_code'] ?? '');
        $registry = fm_normalize_registry((string)($_POST['registry_code'] ?? ''));
        if ($uid <= 0 || !isset(FM_ROLES[$role])) {
            $notice = 'Select a user and a valid role.';
        } elseif ($registry !== '' && !in_array($registry, FM_REGISTRY_CODES, true)) {
            $notice = 'Invalid registry selection.';
        } else {
            if (isset(FM_REGISTRY_ROLE_MAP[$role])) $registry = FM_REGISTRY_ROLE_MAP[$role];
            if (in_array($role, ['fm_super_admin'], true)) $registry = '';
            try {
                db()->prepare("INSERT IGNORE INTO fm_user_roles (user_id,role_code,registry_code,created_by,created_at)
                               VALUES (?,?,?,?,NOW())")
                    ->execute([$uid, $role, $registry ?: null, (int)$user['id']]);
                $target = db()->prepare('SELECT full_name FROM users WHERE id=?');
                $target->execute([$uid]);
                fm_audit('File role assigned', 'user', $uid, (string)$target->fetchColumn(),
                    fm_role_label($role) . ($registry ? ' / ' . fm_registry_name($registry) : ''));
                $notice = 'Role assigned.';
            } catch (\Throwable $e) { $notice = 'Could not assign the role.'; }
        }
    } elseif ($action === 'remove') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $role = (string)($_POST['role_code'] ?? '');
        db()->prepare('DELETE FROM fm_user_roles WHERE user_id=? AND role_code IN (?,?)')
            ->execute([$uid, $role, fm_normalize_role($role)]);
        fm_audit('File role removed', 'user', $uid, $role, 'Role assignment revoked');
        $notice = 'Role removed.';
    } elseif ($action === 'override') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $perm = (string)($_POST['permission_code'] ?? '');
        $allow = isset($_POST['allowed']) ? 1 : 0;
        if ($uid > 0 && in_array($perm, FM_PERMISSIONS, true)) {
            db()->prepare("INSERT INTO fm_user_permissions (user_id,permission_code,allowed) VALUES (?,?,?)
                           ON DUPLICATE KEY UPDATE allowed=VALUES(allowed)")
                ->execute([$uid, $perm, $allow]);
            fm_audit('Permission override set', 'user', $uid, $perm, $allow ? 'Explicitly allowed' : 'Explicitly denied');
            $notice = 'Permission override saved.';
        }
    } elseif ($action === 'reset_password') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $targetStmt = db()->prepare('SELECT username, full_name FROM users WHERE id=?');
        $targetStmt->execute([$uid]);
        $target = $targetStmt->fetch();
        if ($uid <= 0 || !$target) {
            $notice = 'Could not reset password: select a valid account.';
        } elseif ($password !== $confirm) {
            $notice = 'Could not reset password: the passwords do not match.';
        } elseif (!password_policy_ok($password)) {
            $notice = 'Could not reset password: ' . password_policy_hint();
        } else {
            $reset = false;
            try {
                db()->prepare('UPDATE users SET password_hash=? WHERE id=?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
                $reset = true;
            } catch (\Throwable $e) {
                $notice = 'Could not reset the password.';
            }
            if ($reset) {
                record_login_attempt((string)$target['username'], true);
                fm_audit('Password reset', 'user', $uid, (string)$target['full_name'],
                    'Password reset by a File Management administrator.');
                log_activity('File Management password reset', 'user', (string)$target['username'], $uid,
                    'Password reset by an authorised File Management administrator.');
                $notice = 'Password reset successfully.';
            }
        }
    } elseif ($action === 'revoke_access') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $targetStmt = db()->prepare('SELECT username, full_name, role FROM users WHERE id=?');
        $targetStmt->execute([$uid]);
        $target = $targetStmt->fetch();
        if ($uid <= 0 || !$target) {
            $notice = 'Could not revoke access: select a valid account.';
        } elseif ($uid === (int)$user['id']) {
            $notice = 'Could not revoke your own File Management access.';
        } elseif (($target['role'] ?? '') === 'superadmin') {
            $notice = 'Could not revoke access: HRAS Super Administrators have inherent File Management access.';
        } else {
            $pdo = db();
            $revoked = false;
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM fm_user_roles WHERE user_id=?')->execute([$uid]);
                $pdo->prepare('DELETE FROM fm_user_permissions WHERE user_id=?')->execute([$uid]);
                $pdo->commit();
                $revoked = true;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $notice = 'Could not revoke File Management access.';
            }
            if ($revoked) {
                fm_audit('File Management access revoked', 'user', $uid, (string)$target['full_name'],
                    'All File Management roles and permission overrides removed; HRAS login retained.');
                log_activity('File Management access revoked', 'user', (string)$target['username'], $uid,
                    'All File Management roles and permission overrides removed; HRAS login retained.');
                $notice = 'File Management access revoked. The HRAS account remains.';
            }
        }
    } elseif ($action === 'create_file_user') {
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role_code'] ?? 'fm_readonly');
        if ($username === '' || $fullName === '' || strlen($password) < 8 || !isset(FM_ROLES[$role])) {
            $notice = 'Username, full name, a role and a password of at least 8 characters are required.';
        } else {
            try {
                db()->prepare("INSERT INTO users (username,password_hash,full_name,role)
                               VALUES (?,?,?,'file_user')")
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName]);
                $newId = (int)db()->lastInsertId();
                $registry = FM_REGISTRY_ROLE_MAP[$role] ?? '';
                db()->prepare("INSERT INTO fm_user_roles (user_id,role_code,registry_code,created_by,created_at)
                               VALUES (?,?,?,?,NOW())")
                    ->execute([$newId, $role, $registry ?: null, (int)$user['id']]);
                fm_audit('File-only account created', 'user', $newId, $username, fm_role_label($role));
                log_activity('File-only account created', 'user', $username, (int)$user['id'], fm_role_label($role));
                $notice = 'File-only account created. It signs in at the shared HRAS login page and lands in File Management.';
            } catch (\PDOException $e) {
                $notice = str_contains($e->getMessage(), 'username') ? 'That username already exists.' : 'Could not create the account.';
            }
        }
    }
}

$users = db()->query("SELECT u.id, u.username, u.full_name, u.role, u.email,
                             GROUP_CONCAT(CONCAT(fr.role_code, IFNULL(CONCAT(':',fr.registry_code),'')) SEPARATOR ',') fm_roles
                      FROM users u LEFT JOIN fm_user_roles fr ON fr.user_id=u.id
                      GROUP BY u.id ORDER BY u.full_name LIMIT 500")->fetchAll();
$selectedId = (int)($_GET['user_id'] ?? 0);
$selected = null;
foreach ($users as $u) if ((int)$u['id'] === $selectedId) $selected = $u;
$assigned = $selected ? db()->prepare('SELECT role_code, registry_code FROM fm_user_roles WHERE user_id=? ORDER BY role_code') : null;
if ($assigned) { $assigned->execute([$selectedId]); $assigned = $assigned->fetchAll(); }
$overrides = $selected ? db()->prepare('SELECT permission_code, allowed FROM fm_user_permissions WHERE user_id=?') : null;
if ($overrides) { $overrides->execute([$selectedId]); $ov = []; foreach ($overrides->fetchAll() as $o) $ov[$o['permission_code']] = (int)$o['allowed']; $overrides = $ov; }

fm_page_start('Users & Roles', 'users', $user);
fm_heading('File Management Users & Roles',
    'Roles are assigned to existing HRAS accounts using the same users.id. The Overall Registry In-Charge supervises every registry; each registry has its own Officer-in-Charge.');
?>

<section class="fm-card">
  <div class="fm-card-head"><h2>Registry command structure</h2><span class="badge badge-gold">Hierarchy</span></div>
  <div class="fm-card-body">
    <div class="fm-hierarchy">
      <div class="fm-hierarchy-node"><strong><?= e(fm_role_label('fm_registry_incharge')) ?></strong>
        <span>Overall in-charge for AP, Open, Confidential and Pension registries</span></div>
      <div class="fm-hierarchy-children">
        <?php foreach (FM_REGISTRY_ROLE_MAP as $role => $code): ?>
          <div class="fm-hierarchy-node"><strong><?= e(fm_role_label($role)) ?></strong>
            <span><?= e(fm_registry_name($code)) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
    <p style="font-size:11px;color:var(--fm-muted);margin:12px 0 0">
      Officer-in-Charge roles are strictly registry-scoped. Only the Overall Registry In-Charge or Super Administrator inherits all four registries, including Confidential.
    </p>
  </div>
</section>

<?php if ($notice !== ''): ?><div class="fm-alert <?= str_contains($notice,'Could not') || str_contains($notice,'required') || str_contains($notice,'exists') || str_contains($notice,'Invalid') || str_contains($notice,'Select') ? 'fm-alert-error' : 'fm-alert-success' ?><?= e($notice) ?></div><?php endif; ?>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Account role assignments</h2><span class="badge badge-slate"><?= count($users) ?></span></div>
    <div class="fm-card-body tight">
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>Name</th><th>Username</th><th>HRAS role</th><th>File roles</th><th></th></tr></thead>
        <tbody><?php foreach ($users as $u): ?>
          <tr><td><strong><?= e((string)$u['full_name']) ?></strong></td>
            <td><?= e((string)$u['username']) ?></td>
            <td><?= e((string)$u['role']) ?></td>
            <td style="font-size:11px"><?= $u['fm_roles'] ? e(str_replace(',', '<br>', (string)$u['fm_roles'])) : '—' ?></td>
            <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/users.php?user_id=<?= (int)$u['id'] ?>">Manage</a></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </div>
  </section>

  <div>
    <?php if (!$selected): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Create a file-only account</h2></div>
      <div class="fm-card-body">
        <form method="post" action="/file/users.php">
          <?= csrf_field() ?><input type="hidden" name="action" value="create_file_user">
          <div class="fm-form-grid">
            <div class="fm-field"><label>Username *</label><input class="fm-control" name="username" autocomplete="off" required></div>
            <div class="fm-field"><label>Full name *</label><input class="fm-control" name="full_name" required></div>
            <div class="fm-field"><label>Role *</label><select class="fm-control" name="role_code">
              <?php foreach (fm_role_groups() as $group => $codes): ?>
                <optgroup label="<?= e($group) ?>">
                <?php foreach ($codes as $code): if ($code === 'fm_super_admin') continue; ?>
                  <option value="<?= e($code) ?>"><?= e(fm_role_label($code)) ?></option>
                <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select></div>
            <div class="fm-field"><label>Initial password *</label><input class="fm-control" type="password" name="password" minlength="8" required></div>
          </div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-navy" type="submit">Create account</button></div>
        </form>
      </div>
    </section>
    <?php else: ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Manage <?= e((string)$selected['full_name']) ?></h2>
        <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/users.php">Clear</a></div>
      <div class="fm-card-body">
        <h3 style="font-size:13px;margin:0 0 10px">Reset password</h3>
        <form method="post" action="/file/users.php?user_id=<?= $selectedId ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset_password">
          <input type="hidden" name="user_id" value="<?= $selectedId ?>">
          <div class="fm-form-grid">
            <div class="fm-field"><label>New password</label>
              <input class="fm-control" type="password" name="password" minlength="7" autocomplete="new-password" required></div>
            <div class="fm-field"><label>Confirm new password</label>
              <input class="fm-control" type="password" name="password_confirm" minlength="7" autocomplete="new-password" required></div>
          </div>
          <p style="font-size:11px;color:var(--fm-muted);margin:8px 0 0">Must include an uppercase letter, a lowercase letter, and a special character; minimum 7 characters.</p>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Reset password</button></div>
        </form>

        <div style="border-top:1px solid var(--fm-border);margin:18px 0"></div>
        <h3 style="font-size:13px;margin:0 0 8px">Remove File Management access</h3>
        <p style="font-size:11px;color:var(--fm-muted);margin:0 0 10px">
          This keeps the HRAS account but removes all File Management roles and permission overrides.
          A dedicated File Management account cannot sign in again until a role is assigned.
        </p>
        <?php if ((int)$selected['id'] === (int)$user['id']): ?>
          <p style="font-size:11px;color:var(--fm-muted)">You cannot revoke your own access.</p>
        <?php elseif (($selected['role'] ?? '') === 'superadmin'): ?>
          <p style="font-size:11px;color:var(--fm-muted)">HRAS Super Administrators have inherent File Management access.</p>
        <?php else: ?>
          <form method="post" action="/file/users.php?user_id=<?= $selectedId ?>"
                onsubmit="return confirm('Remove all File Management roles and permission overrides? The HRAS account will remain.');">
            <?= csrf_field() ?><input type="hidden" name="action" value="revoke_access">
            <input type="hidden" name="user_id" value="<?= $selectedId ?>">
            <button class="fm-btn fm-btn-danger fm-btn-sm" type="submit">Revoke File Management access</button>
          </form>
        <?php endif; ?>

        <div style="border-top:1px solid var(--fm-border);margin:18px 0"></div>
        <h3 style="font-size:13px;margin:0 0 10px">Assign role</h3>
        <form method="post" action="/file/users.php?user_id=<?= $selectedId ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="assign">
          <input type="hidden" name="user_id" value="<?= $selectedId ?>">
          <div class="fm-form-grid">
            <div class="fm-field"><label>Role</label><select class="fm-control" name="role_code">
              <?php foreach (fm_role_groups() as $group => $codes): ?>
                <optgroup label="<?= e($group) ?>">
                <?php foreach ($codes as $code): if ($code === 'fm_super_admin') continue; ?>
                  <option value="<?= e($code) ?>"><?= e(fm_role_label($code)) ?></option>
                <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select></div>
            <div class="fm-field"><label>Registry (where applicable)</label>
              <select class="fm-control" name="registry_code"><option value="">Auto / none</option>
                <?php foreach (FM_REGISTRY_CODES as $code): ?><option value="<?= e($code) ?>"><?= e(fm_registry_name($code)) ?></option><?php endforeach; ?>
              </select></div>
          </div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Assign role</button></div>
        </form>

        <h3 style="font-size:13px;margin:20px 0 10px">Current roles</h3>
        <?php if (!$assigned): ?><p style="font-size:12px;color:var(--fm-muted)">No File Management roles assigned.</p><?php else: ?>
        <table class="fm-mini-table"><?php foreach ($assigned as $a): ?><tr>
          <td><?= e(fm_role_label((string)$a['role_code'])) ?><?= $a['registry_code'] ? ' · ' . e(fm_registry_name(fm_normalize_registry((string)$a['registry_code']))) : '' ?></td>
          <td><form method="post" action="/file/users.php?user_id=<?= $selectedId ?>"><?= csrf_field() ?>
            <input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= $selectedId ?>">
            <input type="hidden" name="role_code" value="<?= e((string)$a['role_code']) ?>">
            <button class="fm-btn fm-btn-danger fm-btn-sm" type="submit">Remove</button>
          </form></td></tr><?php endforeach; ?></table>
        <?php endif; ?>

        <h3 style="font-size:13px;margin:20px 0 10px">Permission overrides</h3>
        <form method="post" action="/file/users.php?user_id=<?= $selectedId ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="override">
          <input type="hidden" name="user_id" value="<?= $selectedId ?>">
          <div class="fm-form-grid">
            <div class="fm-field"><label>Permission</label><select class="fm-control" name="permission_code">
              <?php foreach (FM_PERMISSIONS as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
            </select></div>
            <div class="fm-field"><label>Set to</label><select class="fm-control" name="allowed">
              <option value="1">Explicitly allow</option><option value="0">Explicitly deny</option>
            </select></div>
          </div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-outline" type="submit">Save override</button></div>
        </form>
        <?php if ($overrides): ?>
          <p style="font-size:11px;color:var(--fm-muted);margin-top:12px">Current overrides:</p>
          <div style="font-size:11px;word-break:break-word">
            <?php foreach ($overrides as $p => $allow): ?><span class="badge <?= $allow?'badge-green':'badge-red' ?>"><?= e($p) ?></span> <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>
  </div>
</div>

<?php fm_page_end(); ?>
