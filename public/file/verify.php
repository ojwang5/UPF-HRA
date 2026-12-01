<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

/**
 * Second-factor step for the HRAS Super Administrator. This is not a second
 * login and not a second password: it re-checks the password already stored
 * for the signed-in HRAS account before granting short-lived file-mode access.
 */
$user = current_user();
if (!$user) {
    header('Location: /login.php');
    exit;
}
if (!fm_can_access_portal($user)) {
    http_response_code(403);
    exit('Access denied: this account is not authorised for File Management.');
}
if (!fm_is_superadmin($user)) {
    // Ordinary users switch modes through their assigned role, not here.
    header('Location: /file/index.php');
    exit;
}
if (fm_elevated_valid(false)) {
    header('Location: /file/index.php');
    exit;
}

$error = '';
$username = (string)($user['username'] ?? '');
$lock = fm_verification_lockout($username);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($lock > 0) {
        $error = "Too many failed verification attempts. Try again in {$lock} minute" . ($lock === 1 ? '' : 's') . '.';
        fm_audit('File mode verification blocked', 'session', (int)$user['id'], $username,
                 'Verification attempt blocked by lockout', 'file');
    } elseif (!fm_check_password((string)($_POST['password'] ?? ''), $user)) {
        fm_record_verification($username, (int)$user['id'], false, 'Invalid account password');
        fm_audit('File mode verification failed', 'session', (int)$user['id'], $username,
                 'Incorrect password supplied for elevated File Management authorization', 'file');
        log_activity('File Mode Verification Failed', 'user', $username, (int)$user['id'],
                     'Incorrect password for File Management elevation');
        $lock = fm_verification_lockout($username);
        $error = $lock > 0
            ? "Incorrect password. Account verification is now locked for {$lock} minute" . ($lock === 1 ? '' : 's') . '.'
            : 'The password entered does not match your HRAS account password.';
    } else {
        fm_record_verification($username, (int)$user['id'], true, '');
        fm_grant_elevation((int)$user['id']);
        fm_audit('File mode verification succeeded', 'session', (int)$user['id'], $username,
                 'Elevated File Management authorization granted; session ID rotated', 'file');
        log_activity('File Mode Verification Success', 'user', $username, (int)$user['id'],
                     'Entered File Management mode');
        flash('ok', 'FILE MANAGEMENT MODE ACTIVE — your session is authorised for ' . round(fm_elevated_lifetime() / 60) . ' minutes.');
        header('Location: /file/index.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Additional Authentication Required — File Management — <?= e(APP_ORG) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="<?= e(asset_url('/assets/file.css')) ?>">
</head>
<body class="fm-verify-page">
<div class="fm-verify-card" role="main">
  <div class="fm-verify-head">
    <div class="org">UGANDA POLICE FORCE</div>
    <div class="sys">FILE MANAGEMENT SYSTEM</div>
    <div class="divider"></div>
    <h1>Additional Authentication Required</h1>
  </div>

  <form method="post" action="/file/verify.php">
    <?= csrf_field() ?>
    <div class="fm-verify-body">
      <?php if ($lock > 0): ?>
        <div class="fm-lockout">Verification is temporarily locked. Please try again in <?= (int)$lock ?> minute<?= $lock === 1 ? '' : 's' ?>.</div>
      <?php endif; ?>
      <?php if ($error !== ''): ?><div class="fm-alert fm-alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

      <div class="notice">
        You are signed in to HRAS as <strong><?= e($user['full_name']) ?></strong>.
        Confirm your existing account password to enter the secure File Management mode.
        No separate password is used.
      </div>

      <div class="fm-field">
        <label for="fm-verify-password">Account password</label>
        <div class="fm-pw-wrap">
          <input class="fm-control" type="password" id="fm-verify-password" name="password"
                 required autocomplete="current-password" autofocus <?= $lock > 0 ? 'disabled' : '' ?>>
          <button class="fm-pw-toggle" type="button" data-fm-toggle="fm-verify-password">Show</button>
        </div>
        <span class="hint">The same password you use to sign in to HRAS.</span>
      </div>
    </div>

    <div class="fm-verify-foot">
      <a href="/" class="fm-btn fm-btn-outline fm-btn-sm">Cancel</a>
      <div style="display:flex;gap:8px;align-items:center">
        <span>Attempts are recorded</span>
        <button class="fm-btn fm-btn-primary fm-btn-sm" type="submit" <?= $lock > 0 ? 'disabled' : '' ?>>Verify and Continue</button>
      </div>
    </div>
  </form>
</div>
<script>
document.querySelectorAll('[data-fm-toggle]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var input=document.getElementById(btn.getAttribute('data-fm-toggle'));
    if(!input) return;
    var show=input.type==='password';
    input.type=show?'text':'password';
    btn.textContent=show?'Hide':'Show';
    btn.setAttribute('aria-label',show?'Hide password':'Show password');
  });
});
</script>
</body>
</html>
