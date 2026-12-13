<?php
require_once __DIR__ . '/../includes/file/bootstrap.php';

$user = require_min_rank('division_commander');
$page = 'file_requests';
$page_title = 'Personnel File Requests';
fm_init_schema();

/* Status colours are defined by the module stylesheet; the HRAS shell does
   not load it, so mirror the six badge variants this page uses. */
$page_style = '
.badge-amber{background:#fef3c7;color:#92400e}
.badge-blue{background:#dbeafe;color:#1e40af}
.badge-red{background:#fee2e2;color:#991b1b}
.badge-purple{background:#ede9fe;color:#5b21b6}
.badge-green{background:#dcfce7;color:#166534}
.badge-slate{background:#e2e8f0;color:#334155}
.req-actions{display:flex;gap:6px;flex-wrap:wrap}
.req-note{font-size:11px;color:var(--muted)}
';

/** HRAS pages flash successes under `msg`, unlike the File Management portal. */
function hr_request_redirect_ok(string $message): void {
    flash('msg', $message);
    header('Location: /file-requests.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $requestId = (int)($_POST['request_id'] ?? 0);
    $result = ['ok' => false, 'error' => 'Unknown action.'];

    if ($action === 'create') {
        $result = fm_create_file_request($_POST, $user);
        if (!empty($result['ok'])) {
            hr_request_redirect_ok('Request ' . (string)$result['ref'] . ' submitted to File Management.');
        }
    } elseif ($action === 'acknowledge') {
        $result = fm_acknowledge_file_request($requestId, $user, trim((string)($_POST['note'] ?? '')));
        if (!empty($result['ok'])) hr_request_redirect_ok('Receipt of the file has been acknowledged.');
    } elseif ($action === 'confirm_return') {
        $result = fm_confirm_file_request_return($requestId, $user, trim((string)($_POST['note'] ?? '')));
        if (!empty($result['ok'])) hr_request_redirect_ok('The return has been confirmed. File Management will close the request.');
    } elseif ($action === 'cancel') {
        $result = fm_cancel_file_request($requestId, $user, trim((string)($_POST['note'] ?? '')));
        if (!empty($result['ok'])) hr_request_redirect_ok('Request cancelled.');
    }

    flash('err', (string)($result['error'] ?? 'The request could not be completed.'));
    header('Location: /file-requests.php');
    exit;
}

/* Files of officers under the requester's command that can be requested now. */
[$scopeSql, $scopeParams] = scope_where($user, 'e');
$availableStmt = db()->prepare("
    SELECT e.id AS employee_id, e.service_no, e.rank, e.full_name,
           f.id AS file_id, f.file_no, f.registry_code, f.status AS file_status
    FROM employees e
    JOIN fm_files f ON f.employee_id=e.id
    WHERE ($scopeSql)
      AND f.registry_code <> 'confidential'
      AND f.status='in_registry'
      AND NOT EXISTS (SELECT 1 FROM fm_file_requests q
                      WHERE q.file_id=f.id AND q.status IN ('pending','approved','dispatched','acknowledged'))
      AND NOT EXISTS (SELECT 1 FROM fm_movements m
                      WHERE m.file_id=f.id AND m.status IN ('pending','approved','dispatched','acknowledged'))
    ORDER BY " . personnel_order_sql('e'));
$availableStmt->execute($scopeParams);
$availableFiles = $availableStmt->fetchAll();

$requests = fm_requests_query(['mine' => 1], $user);

$focus = null;
$focusEvents = [];
$focusId = (int)($_GET['request'] ?? 0);
if ($focusId > 0) {
    $candidate = fm_get_request($focusId);
    if ($candidate && (int)$candidate['requested_by'] === (int)$user['id']) {
        $focus = $candidate;
        $focusEvents = fm_request_events($focusId);
    }
}

/** Requester-side action buttons for one request. */
function hr_request_actions(array $r, array $user): string {
    $id = (int)$r['id'];
    $token = csrf_field();
    $html = '<div class="req-actions">';

    if ($r['status'] === 'dispatched') {
        $html .= '<form method="post" onsubmit="return confirm(\'Confirm that you have physically received this file?\');">'
            . $token . '<input type="hidden" name="action" value="acknowledge">'
            . '<input type="hidden" name="request_id" value="' . $id . '">'
            . '<button class="btn-icon bi-green bi-sm" type="submit" title="Acknowledge receipt">' . ICO_SAVE . '</button></form>';
    }

    if ($r['status'] === 'acknowledged' && empty($r['return_confirmed_at'])) {
        $html .= '<form method="post" onsubmit="return confirm(\'Confirm that the file has been sent back to File Management?\');">'
            . $token . '<input type="hidden" name="action" value="confirm_return">'
            . '<input type="hidden" name="request_id" value="' . $id . '">'
            . '<button class="btn-icon bi-primary bi-sm" type="submit" title="Confirm return">' . ICO_SEND . '</button></form>';
    }

    if (in_array($r['status'], ['pending', 'approved'], true)) {
        $html .= '<form method="post" onsubmit="return confirm(\'Cancel this file request?\');">'
            . $token . '<input type="hidden" name="action" value="cancel">'
            . '<input type="hidden" name="request_id" value="' . $id . '">'
            . '<button class="btn-icon bi-danger bi-sm" type="submit" title="Cancel request">' . ICO_CANCEL . '</button></form>';
    }

    return $html . '</div>';
}

include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div>
    <h1>Personnel File Requests</h1>
    <div class="desc">
      Officers from DPC upwards can request a personnel file for an officer under their command.
      File Management approves and releases the file; you acknowledge receipt and confirm its return.
    </div>
  </div>
</div>

<?php if ($m = flash('msg')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>
<?php if ($err = flash('err')): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>

<?php if ($focus): ?>
<div class="card" style="border-left:4px solid var(--primary)">
  <div class="chr">
    <div>
      <h3 style="margin:0 0 4px">Request <?= e((string)$focus['ref']) ?> <?= fm_request_badge((string)$focus['status']) ?></h3>
      <div class="muted" style="font-size:12px">
        <?= e(personnel_label($focus)) ?> · <?= e((string)$focus['file_no']) ?> ·
        <?= e(fm_registry_name((string)$focus['file_registry'])) ?>
      </div>
    </div>
    <div class="action-bar">
      <a class="btn-icon bi-secondary bi-sm" href="/file-requests.php" title="Back to all requests"><?= ICO_CANCEL ?></a>
    </div>
  </div>
  <div class="card-body" style="padding:18px">
    <div class="kv-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;font-size:13px">
      <div><span class="muted">Purpose</span><br><?= e((string)$focus['purpose']) ?></div>
      <div><span class="muted">Needed by</span><br><?= $focus['needed_by'] ? e(date('j M Y', strtotime((string)$focus['needed_by']))) : '—' ?></div>
      <div><span class="muted">Requested</span><br><?= e(date('j M Y H:i', strtotime((string)$focus['created_at']))) ?></div>
      <div><span class="muted">Decided by</span><br><?= e((string)($focus['decided_by_name'] ?? '—')) ?></div>
      <div><span class="muted">Released</span><br><?= $focus['dispatched_at'] ? e(date('j M Y H:i', strtotime((string)$focus['dispatched_at']))) : '—' ?></div>
      <div><span class="muted">Release reference</span><br><?= e((string)($focus['dispatch_ref'] ?? '—')) ?></div>
      <div><span class="muted">Receipt acknowledged</span><br><?= $focus['acknowledged_at'] ? e(date('j M Y H:i', strtotime((string)$focus['acknowledged_at']))) : '—' ?></div>
      <div><span class="muted">Return confirmed</span><br><?= $focus['return_confirmed_at'] ? e(date('j M Y H:i', strtotime((string)$focus['return_confirmed_at']))) : '—' ?></div>
    </div>
    <?php if (!empty($focus['decision_notes'])): ?>
      <div class="alert alert-info" style="margin-top:14px"><strong>File Management:</strong> <?= e((string)$focus['decision_notes']) ?></div>
    <?php endif; ?>
    <div class="action-bar" style="margin-top:14px;justify-content:flex-start"><?= hr_request_actions($focus, $user) ?></div>

    <h4 style="margin-top:20px;margin-bottom:8px;font-size:13px">Request timeline</h4>
    <div class="table-wrap">
      <table>
        <thead><tr><th style="width:150px">When</th><th>Event</th><th>Actor</th></tr></thead>
        <tbody>
        <?php foreach ($focusEvents as $ev): ?>
          <tr>
            <td style="white-space:nowrap;font-size:12px"><?= e(date('j M Y H:i', strtotime((string)$ev['created_at']))) ?></td>
            <td style="font-size:12px"><?= e(fm_file_action_label((string)$ev['event_type'])) ?><?= $ev['details'] ? ' — ' . e((string)$ev['details']) : '' ?></td>
            <td style="font-size:12px"><?= e((string)($ev['actor'] ?? 'System')) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$focusEvents): ?><tr><td colspan="3" class="muted" style="text-align:center;padding:18px">No events recorded yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="chr"><h3>Request a personnel file</h3></div>
  <div class="card-body" style="padding:18px">
    <?php if (!$availableFiles): ?>
      <div class="muted">
        No registered personnel files for officers under your command are available to request.
        A file must be held in the registry and must not already be on an open request or movement.
      </div>
    <?php else: ?>
    <form method="post" style="display:flex;flex-direction:column;gap:14px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="form-row">
        <div class="form-group" style="flex:2">
          <label>Officer / personnel file</label>
          <select name="file_id" required data-personnel-search
                  data-ps-placeholder="Search officer, force/serial number or file number…"
                  data-ps-message="Search and select the personnel file to request.">
            <option value="">- select an officer under your command -</option>
            <?php foreach ($availableFiles as $f): ?>
              <option value="<?= (int)$f['file_id'] ?>">
                <?= e(personnel_label($f)) ?> · <?= e((string)$f['file_no']) ?> (<?= e(fm_registry_name((string)$f['registry_code'])) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Needed by</label>
          <input type="date" name="needed_by" min="<?= date('Y-m-d') ?>">
        </div>
      </div>
      <div class="form-group">
        <label>Reason for the request</label>
        <textarea name="purpose" rows="3" required maxlength="2000" placeholder="e.g. Verification of service records for a promotion board"></textarea>
      </div>
      <div class="action-bar" style="justify-content:flex-end">
        <button class="btn-icon bi-gold bi-lg" type="submit" title="Send request to File Management"><?= ICO_SEND ?></button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="chr"><h3>My file requests</h3><span class="badge badge-slate"><?= count($requests) ?></span></div>
  <div class="table-wrap">
    <table>
      <thead><tr>
        <th style="width:48px">S/No</th><th>Reference</th><th>Officer</th><th>File</th>
        <th>Purpose</th><th>Status</th><th>Updated</th><th style="width:150px"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($requests as $i => $r): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td style="font-family:monospace;font-size:12px"><?= e((string)$r['ref']) ?></td>
          <td>
            <strong><?= e((string)$r['full_name']) ?></strong>
            <div class="muted" style="font-size:11px"><?= e((string)$r['rank']) ?> · <?= e((string)$r['service_no']) ?></div>
          </td>
          <td style="font-size:12px"><?= e((string)$r['file_no']) ?><br><span class="muted"><?= e(fm_registry_name((string)$r['file_registry'])) ?></span></td>
          <td style="font-size:12px;max-width:260px"><?= e((string)$r['purpose']) ?></td>
          <td><?= fm_request_badge((string)$r['status']) ?></td>
          <td style="white-space:nowrap;font-size:12px"><?= e(date('j M Y', strtotime((string)($r['updated_at'] ?: $r['created_at'])))) ?></td>
          <td>
            <?= hr_request_actions($r, $user) ?>
            <div style="margin-top:4px"><a class="req-note" href="/file-requests.php?request=<?= (int)$r['id'] ?>">View details</a></div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests): ?>
        <tr><td colspan="8" class="muted" style="text-align:center;padding:24px">You have not requested any personnel files yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
