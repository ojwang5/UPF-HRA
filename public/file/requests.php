<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

$user = fm_require_permission('fm.request.view');
fm_init_schema();

$filters = [
    'status' => (string)($_GET['status'] ?? ''),
    'term'   => trim((string)($_GET['term'] ?? '')),
];
$focusId = (int)($_GET['request'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $requestId = (int)($_POST['request_id'] ?? 0);
    $result = ['ok' => false, 'error' => 'Unknown action.'];

    if ($action === 'decide') {
        $result = fm_decide_file_request($requestId, (string)($_POST['decision'] ?? ''), $user,
            trim((string)($_POST['notes'] ?? '')));
        if (!empty($result['ok'])) {
            fm_redirect('/file/requests.php?request=' . $requestId, 'The request has been decided.');
        }
    } elseif ($action === 'dispatch') {
        $result = fm_dispatch_file_request($requestId, $user, trim((string)($_POST['dispatch_ref'] ?? '')));
        if (!empty($result['ok'])) {
            fm_redirect('/file/requests.php?request=' . $requestId, 'The file has been released to the requester.');
        }
    } elseif ($action === 'receive') {
        $result = fm_receive_file_request($requestId, $user, $_POST);
        if (!empty($result['ok'])) {
            fm_redirect('/file/requests.php?request=' . $requestId, 'The file has been received back into the registry.');
        }
    } elseif ($action === 'cancel') {
        $result = fm_cancel_file_request($requestId, $user, trim((string)($_POST['notes'] ?? '')));
        if (!empty($result['ok'])) {
            fm_redirect('/file/requests.php?request=' . $requestId, 'The request has been cancelled.');
        }
    }

    fm_redirect('/file/requests.php?request=' . $requestId, '', (string)($result['error'] ?? 'The action could not be completed.'));
}

$allRequests = fm_requests_query(['limit' => 500], $user);
$requests = fm_requests_query($filters + ['limit' => 500], $user);

$counts = ['pending' => 0, 'approved' => 0, 'dispatched' => 0, 'acknowledged' => 0, 'returned' => 0];
foreach ($allRequests as $r) {
    if (isset($counts[$r['status']])) $counts[$r['status']]++;
}

$focus = null;
$focusEvents = [];
if ($focusId > 0) {
    $candidate = fm_get_request($focusId);
    if ($candidate && ((int)$candidate['requested_by'] === (int)$user['id']
        || fm_can('fm.request.view', (string)$candidate['file_registry'], $user))) {
        $focus = $candidate;
        $focusEvents = fm_request_events($focusId);
    }
}

fm_page_start('Personnel File Requests', 'requests', $user);
fm_heading('Personnel File Requests',
    'Requests raised by DPC and above for personnel files under their command. Approve, release, and receive files back into the registry.');
?>

<div class="fm-stats">
  <?php
  fm_stat_card('Awaiting decision', $counts['pending'], 'amber', '/file/requests.php?status=pending');
  fm_stat_card('Approved — not released', $counts['approved'], 'gold', '/file/requests.php?status=approved');
  fm_stat_card('Released — awaiting receipt', $counts['dispatched'], 'red', '/file/requests.php?status=dispatched');
  fm_stat_card('Received by requester', $counts['acknowledged'], '', '/file/requests.php?status=acknowledged');
  fm_stat_card('Returned to registry', $counts['returned'], 'green', '/file/requests.php?status=returned');
  ?>
</div>

<?php if ($focus): ?>
<div class="fm-card">
  <div class="fm-card-head">
    <h2>Request <?= e((string)$focus['ref']) ?> <?= fm_request_badge((string)$focus['status']) ?></h2>
    <a class="fm-btn fm-btn-light fm-btn-sm" href="/file/requests.php">Back to register</a>
  </div>
  <div class="fm-card-body">
    <div class="fm-form-grid">
      <div class="fm-field"><label>Officer</label><div><?= e(personnel_label($focus)) ?></div></div>
      <div class="fm-field"><label>File</label><div>
        <a href="/file/file.php?id=<?= (int)$focus['file_id'] ?>"><?= e((string)$focus['file_no']) ?></a>
        · <?= e(fm_registry_name((string)$focus['file_registry'])) ?>
      </div></div>
      <div class="fm-field"><label>Requested by</label><div>
        <?= e((string)$focus['requester_name']) ?><br>
        <span class="muted" style="font-size:11px"><?= e((string)$focus['requester_role']) ?><?= $focus['requester_scope'] ? ' · ' . e((string)$focus['requester_scope']) : '' ?></span>
      </div></div>
      <div class="fm-field"><label>Needed by</label><div><?= $focus['needed_by'] ? e(date('j M Y', strtotime((string)$focus['needed_by']))) : '—' ?></div></div>
      <div class="fm-field wide"><label>Purpose</label><div><?= e((string)$focus['purpose']) ?></div></div>
    </div>

    <?php if (!empty($focus['decision_notes'])): ?>
      <div class="fm-alert fm-alert-info"><strong>Decision note:</strong> <?= e((string)$focus['decision_notes']) ?></div>
    <?php endif; ?>
    <?php if (!empty($focus['return_note'])): ?>
      <div class="fm-alert fm-alert-info"><strong>Return note:</strong> <?= e((string)$focus['return_note']) ?></div>
    <?php endif; ?>

    <div class="fm-card-body tight" style="padding:0">
      <table class="fm-table">
        <thead><tr><th style="width:160px">When</th><th>Event</th><th>Actor</th></tr></thead>
        <tbody>
        <?php foreach ($focusEvents as $ev): ?>
          <tr>
            <td style="white-space:nowrap"><?= e(date('j M Y H:i', strtotime((string)$ev['created_at']))) ?></td>
            <td><?= e(fm_file_action_label((string)$ev['event_type'])) ?><?= $ev['details'] ? ' — ' . e((string)$ev['details']) : '' ?></td>
            <td><?= e((string)($ev['actor'] ?? 'System')) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$focusEvents): ?><tr><td colspan="3" class="muted" style="text-align:center;padding:18px">No events recorded.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="fm-card">
  <div class="fm-card-head"><h2>Request register</h2><span class="badge badge-slate"><?= count($requests) ?> shown</span></div>
  <div class="fm-card-body">
    <form method="get" class="fm-filters">
      <div class="fm-field">
        <label for="term">Search</label>
        <input class="fm-control" type="text" id="term" name="term" value="<?= e($filters['term']) ?>" placeholder="Reference, requester, file no, officer">
      </div>
      <div class="fm-field">
        <label for="status">Status</label>
        <select class="fm-control" id="status" name="status">
          <option value="">All statuses</option>
          <?php foreach (['pending', 'approved', 'dispatched', 'acknowledged', 'returned', 'rejected', 'cancelled'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(fm_request_status_label($s)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field">
        <button class="fm-btn fm-btn-primary" type="submit">Apply filters</button>
      </div>
    </form>
  </div>

  <div class="fm-table-wrap">
    <table class="fm-table">
      <thead><tr>
        <th>Reference</th><th>Requester</th><th>Officer / file</th><th>Purpose</th>
        <th>Needed</th><th>Status</th><th style="width:270px">Action</th>
      </tr></thead>
      <tbody>
      <?php foreach ($requests as $r): ?>
        <?php
          $registry = (string)$r['file_registry'];
          $canManage = fm_can('fm.request.manage', $registry, $user);
          $canDispatch = fm_can('fm.request.dispatch', $registry, $user);
          $canReturn = fm_can('fm.request.return', $registry, $user);
          $rid = (int)$r['id'];
        ?>
        <tr>
          <td>
            <a href="/file/requests.php?request=<?= $rid ?>"><strong><?= e((string)$r['ref']) ?></strong></a>
            <div class="muted" style="font-size:11px"><?= e(date('j M Y', strtotime((string)$r['created_at']))) ?></div>
          </td>
          <td>
            <?= e((string)$r['requester_name']) ?>
            <div class="muted" style="font-size:11px"><?= e((string)$r['requester_role']) ?></div>
          </td>
          <td>
            <strong><?= e((string)$r['full_name']) ?></strong>
            <div class="muted" style="font-size:11px"><?= e((string)$r['rank']) ?> · <?= e((string)$r['service_no']) ?></div>
            <div style="font-size:11px"><?= e((string)$r['file_no']) ?> · <?= e(fm_registry_name($registry)) ?></div>
          </td>
          <td style="max-width:230px;font-size:12px"><?= e((string)$r['purpose']) ?></td>
          <td style="white-space:nowrap;font-size:12px"><?= $r['needed_by'] ? e(date('j M y', strtotime((string)$r['needed_by']))) : '—' ?></td>
          <td>
            <?= fm_request_badge((string)$r['status']) ?>
            <?php if ($r['status'] === 'acknowledged' && !empty($r['return_confirmed_at'])): ?>
              <div class="badge badge-green" style="margin-top:4px">Return confirmed</div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['status'] === 'pending' && $canManage): ?>
              <form method="post" class="fm-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="request_id" value="<?= $rid ?>">
                <input type="hidden" name="decision" value="approved">
                <input class="fm-control" type="text" name="notes" placeholder="Decision note (optional)" style="margin-bottom:5px">
                <button class="fm-btn fm-btn-primary fm-btn-sm" type="submit">Approve</button>
              </form>
              <form method="post" class="fm-inline" style="margin-top:5px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="request_id" value="<?= $rid ?>">
                <input type="hidden" name="decision" value="rejected">
                <button class="fm-btn fm-btn-danger fm-btn-sm" type="submit">Reject</button>
              </form>
            <?php elseif ($r['status'] === 'approved' && $canDispatch): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="dispatch">
                <input type="hidden" name="request_id" value="<?= $rid ?>">
                <input class="fm-control" type="text" name="dispatch_ref" placeholder="Release reference" required style="margin-bottom:5px">
                <button class="fm-btn fm-btn-primary fm-btn-sm" type="submit">Release file</button>
              </form>
            <?php elseif ($r['status'] === 'acknowledged' && $canReturn && !empty($r['return_confirmed_at'])): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="receive">
                <input type="hidden" name="request_id" value="<?= $rid ?>">
                <select class="fm-control" name="return_condition" style="margin-bottom:5px">
                  <?php foreach (FM_REQUEST_CONDITIONS as $c): ?>
                    <option value="<?= e($c) ?>" <?= $c === 'good' ? 'selected' : '' ?>><?= e(ucfirst($c)) ?></option>
                  <?php endforeach; ?>
                </select>
                <input class="fm-control" type="text" name="return_note" placeholder="Return note (optional)" style="margin-bottom:5px">
                <button class="fm-btn fm-btn-primary fm-btn-sm" type="submit">Receive back</button>
              </form>
            <?php elseif ($r['status'] === 'acknowledged' && empty($r['return_confirmed_at'])): ?>
              <span class="muted" style="font-size:12px">Awaiting return confirmation from the requester.</span>
            <?php elseif (in_array($r['status'], ['pending', 'approved'], true) && $canManage): ?>
              <form method="post" onsubmit="return confirm('Cancel this request?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="request_id" value="<?= $rid ?>">
                <button class="fm-btn fm-btn-light fm-btn-sm" type="submit">Cancel</button>
              </form>
            <?php else: ?>
              <span class="muted" style="font-size:12px">
                <?= $r['status'] === 'returned' && $r['received_at'] ? 'Received ' . e(date('j M Y', strtotime((string)$r['received_at']))) : '—' ?>
              </span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests): ?>
        <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">No personnel file requests match this view.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php fm_page_end(); ?>
