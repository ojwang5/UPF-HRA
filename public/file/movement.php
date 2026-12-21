<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.movement.view');

$id = (int)($_GET['id'] ?? 0);
$m = $id ? fm_get_movement($id) : null;
if (!$m) { http_response_code(404); exit('Movement not found.'); }
$file = fm_get_file((int)$m['file_id']);
if (!$file || !fm_can('fm.movement.view', (string)$m['file_registry'], $user)) {
    http_response_code(403); exit('Access denied to this movement.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'approve' || $action === 'reject') {
        $r = fm_decide_movement($id, $action === 'approve' ? 'approved' : 'rejected', $user, (string)($_POST['notes'] ?? ''));
    } elseif ($action === 'dispatch') {
        $r = fm_dispatch_movement($id, $user, trim((string)($_POST['dispatch_ref'] ?? '')),
            trim((string)($_POST['dispatching_officer'] ?? '')));
    } elseif ($action === 'acknowledge') {
        if (!fm_can('fm.movement.return', (string)$m['file_registry'], $user)) {
            $r = ['ok' => false, 'error' => 'You are not authorised to acknowledge movements.'];
        } else {
            $r = fm_acknowledge_movement($id, $user, trim((string)($_POST['ack_ref'] ?? '')), (string)($_POST['note'] ?? ''));
        }
    } elseif ($action === 'return') {
        $r = fm_return_movement($id, $user, $_POST);
    } elseif ($action === 'cancel') {
        $r = fm_cancel_movement($id, $user, trim((string)($_POST['reason'] ?? 'Cancelled by authorised officer')));
    } else {
        $r = ['ok' => false, 'error' => 'Unknown action.'];
    }
    fm_redirect('/file/movement.php?id=' . $id,
        !empty($r['ok']) ? 'Movement updated successfully.' : '',
        empty($r['ok']) ? (string)($r['error'] ?? '') : '');
}

$events = db()->prepare("SELECT * FROM fm_movement_events WHERE movement_id=? ORDER BY created_at DESC, id DESC");
$events->execute([$id]);
$events = $events->fetchAll();
$approvals = db()->prepare("SELECT * FROM fm_movement_approvals WHERE movement_id=? ORDER BY id DESC");
$approvals->execute([$id]);
$approvals = $approvals->fetchAll();
$recipients = db()->prepare("SELECT * FROM fm_movement_recipients WHERE movement_id=? ORDER BY is_primary DESC, id");
$recipients->execute([$id]);
$recipients = $recipients->fetchAll();
$overdue = in_array($m['status'], ['dispatched','acknowledged'], true) && $m['expected_return_date'] < date('Y-m-d');
$officeStep = fm_office_flow_current($id);
$officeCurrentName = $officeStep ? fm_office_flow_office((int)$officeStep['to_office_id']) : null;
$officeChain = [];
if (!empty($m['reason_label'])) {
    $officeChainStmt = db()->prepare("SELECT a.*, fo.name AS from_name, o.name AS to_name
                                      FROM fm_movement_office_actions a
                                      LEFT JOIN fm_destination_offices fo ON fo.id=a.from_office_id
                                      LEFT JOIN fm_destination_offices o ON o.id=a.to_office_id
                                      WHERE a.movement_id=? ORDER BY a.id");
    $officeChainStmt->execute([$id]);
    $officeChain = $officeChainStmt->fetchAll();
}

fm_page_start('Movement ' . $m['ref'], 'movements', $user);
fm_heading('Movement ' . $m['ref'],
    (string)$m['file_no'] . ' — ' . (string)$m['full_name'] . ' · ' . (string)$m['service_no'],
    (fm_can('fm.office.action', (string)$m['file_registry'], $user) || fm_can('fm.office.manage', null, $user)
        ? '<a class="fm-btn fm-btn-outline" href="/file/office-flow.php?movement=' . $id . '">Office flow</a> ' : '')
        . '<a class="fm-btn fm-btn-outline" href="/file/movements.php">Back to register</a>'
);
?>

<?php if ($overdue): ?><div class="fm-alert fm-alert-error"><strong>Overdue.</strong> Expected return was <?= e((string)$m['expected_return_date']) ?>. Escalate through the Alerts &amp; Overdue page.</div><?php endif; ?>

<div class="fm-two-col">
  <div>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Movement details</h2><?= fm_movement_badge((string)$m['status']) ?></div>
      <div class="fm-card-body">
        <dl class="fm-dl">
          <div><dt>Reference</dt><dd><?= e((string)$m['ref']) ?></dd></div>
          <div><dt>Type</dt><dd><?= e(ucfirst((string)$m['movement_type'])) ?></dd></div>
          <div><dt>Origin registry</dt><dd><?= e(fm_registry_name((string)$m['origin_registry'])) ?></dd></div>
          <div><dt>Home registry</dt><dd><?= e(fm_registry_name((string)$m['home_registry_code'])) ?></dd></div>
          <div><dt>Destination</dt><dd><?= e((string)($m['institution_name'] ?: $m['destination_label'])) ?></dd></div>
          <div><dt>Destination type</dt><dd><?= e(ucfirst((string)$m['destination_type'])) ?></dd></div>
          <div><dt>Primary recipient</dt><dd><?= e((string)$m['recipient_name']) ?><?= $m['recipient_designation'] ? ' · ' . e((string)$m['recipient_designation']) : '' ?></dd></div>
          <div><dt>Purpose</dt><dd><?= e((string)$m['purpose']) ?></dd></div>
          <?php if (!empty($m['reason_label'])): ?>
          <div><dt>Registry reason</dt><dd><?= e((string)$m['reason_label']) ?></dd></div>
          <div><dt>Office action</dt><dd><?= e(fm_office_status_label((string)($m['office_action_status'] ?: 'unactioned'))) ?></dd></div>
          <?php if (trim((string)($m['office_action_notes'] ?? '')) !== ''): ?>
          <div><dt>Office action notes</dt><dd><?= e((string)$m['office_action_notes']) ?></dd></div>
          <?php endif; ?>
          <?php endif; ?>
          <div><dt>Requesting officer</dt><dd><?= e((string)$m['requesting_officer']) ?></dd></div>
          <div><dt>Authorising officer</dt><dd><?= e((string)($m['authorising_officer'] ?: '—')) ?></dd></div>
          <div><dt>Dispatch reference</dt><dd><?= e((string)($m['dispatch_ref'] ?: '—')) ?></dd></div>
          <div><dt>Dispatching officer</dt><dd><?= e((string)($m['dispatching_officer'] ?: '—')) ?></dd></div>
          <div><dt>Dispatch date</dt><dd><?= e((string)$m['dispatch_date']) ?></dd></div>
          <div><dt>Expected return</dt><dd><?= e((string)$m['expected_return_date']) ?></dd></div>
          <div><dt>Acknowledged</dt><dd><?= $m['acknowledged_at'] ? e((string)$m['acknowledged_at']) . ' · ' . e((string)$m['acknowledgement_ref']) : '—' ?></dd></div>
          <div><dt>Actual return date</dt><dd><?= e((string)($m['actual_return_date'] ?: '—')) ?></dd></div>
          <div><dt>Receiving officer</dt><dd><?= e((string)($m['receiving_officer_name'] ?: ($m['receiver_user'] ?? '—'))) ?></dd></div>
          <div><dt>Condition on return</dt><dd><?= $m['return_condition'] ? e(fm_condition_label((string)$m['return_condition'])) : '—' ?></dd></div>
          <?php if ($m['return_remarks']): ?><div><dt>Return remarks</dt><dd><?= e((string)$m['return_remarks']) ?></dd></div><?php endif; ?>
          <?php if ($m['cancelled_reason']): ?><div><dt>Cancellation reason</dt><dd><?= e((string)$m['cancelled_reason']) ?></dd></div><?php endif; ?>
        </dl>
      </div>
    </section>

    <?php if ($recipients): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Additional recipients</h2></div>
      <div class="fm-card-body tight"><table class="fm-table">
        <thead><tr><th>Name</th><th>Designation</th><th>Phone</th><th>Email</th></tr></thead>
        <tbody><?php foreach ($recipients as $r): ?><tr>
          <td><?= e((string)$r['name']) ?></td><td><?= e((string)($r['designation'] ?: '—')) ?></td>
          <td><?= e((string)($r['phone'] ?: '—')) ?></td><td><?= e((string)($r['email'] ?: '—')) ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
    </section>
    <?php endif; ?>
  </div>

  <div>
    <?php if ($m['status'] === 'pending' && fm_can('fm.movement.approve', (string)$m['file_registry'], $user)): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Authorisation decision</h2><span class="badge badge-amber">Required</span></div>
      <div class="fm-card-body">
        <form method="post" action="/file/movement.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <div class="fm-field"><label for="notes">Decision notes</label><textarea class="fm-control" id="notes" name="notes"></textarea></div>
          <div class="fm-form-actions">
            <button class="fm-btn fm-btn-primary" type="submit" name="action" value="approve">Approve</button>
            <button class="fm-btn fm-btn-danger" type="submit" name="action" value="reject">Reject</button>
          </div>
        </form>
        <form method="post" action="/file/movement.php?id=<?= $id ?>" style="margin-top:10px">
          <?= csrf_field() ?>
          <input class="fm-control" name="reason" placeholder="Cancellation reason" required>
          <button class="fm-btn fm-btn-outline fm-btn-sm" style="margin-top:8px" type="submit" name="action" value="cancel">Cancel request</button>
        </form>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($m['status'] === 'approved' && fm_can('fm.movement.dispatch', (string)$m['file_registry'], $user)): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Dispatch file</h2><span class="badge badge-blue">Approved</span></div>
      <div class="fm-card-body">
        <div class="fm-alert fm-alert-info">Approved by <?= e((string)($m['authorising_officer'] ?: '—')) ?>. Record the dispatch reference to release the file.</div>
        <form method="post" action="/file/movement.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <div class="fm-field"><label for="dispatch_ref">Dispatch reference *</label><input class="fm-control" id="dispatch_ref" name="dispatch_ref" required></div>
          <div class="fm-field" style="margin-top:12px"><label for="dispatching_officer">Dispatching officer</label>
            <input class="fm-control" id="dispatching_officer" name="dispatching_officer" value="<?= e((string)($user['full_name'] ?? '')) ?>"></div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit" name="action" value="dispatch">Confirm dispatch</button></div>
        </form>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($m['status'] === 'dispatched' && fm_can('fm.movement.return', (string)$m['file_registry'], $user)): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Recipient acknowledgement</h2></div>
      <div class="fm-card-body">
        <form method="post" action="/file/movement.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <div class="fm-field"><label for="ack_ref">Acknowledgement reference *</label><input class="fm-control" id="ack_ref" name="ack_ref" required></div>
          <div class="fm-field" style="margin-top:10px"><label for="note">Note</label><input class="fm-control" id="note" name="note"></div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-navy" type="submit" name="action" value="acknowledge">Record acknowledgement</button></div>
        </form>
      </div>
    </section>
    <?php endif; ?>

    <?php if (in_array($m['status'], ['dispatched','acknowledged'], true) && fm_can('fm.movement.return', (string)$m['file_registry'], $user)): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Return to home registry</h2><span class="badge badge-green">Mandatory</span></div>
      <div class="fm-card-body">
        <p style="font-size:12px;color:var(--fm-muted);margin-top:0">
          Closing this movement returns the file to <strong><?= e(fm_registry_name((string)$m['home_registry_code'])) ?></strong>
          and restores its recorded home storage address. Only an authorised receiving registry officer may complete it.
        </p>
        <form method="post" action="/file/movement.php?id=<?= $id ?>">
          <?= csrf_field() ?>
          <div class="fm-field"><label for="actual_return_date">Return date *</label>
            <input class="fm-control" type="date" id="actual_return_date" name="actual_return_date" value="<?= e(date('Y-m-d')) ?>" required></div>
          <div class="fm-field" style="margin-top:12px"><label for="return_condition">Condition on return *</label>
            <select class="fm-control" id="return_condition" name="return_condition" required>
              <option value="good">Good</option><option value="fair">Fair</option>
              <option value="damaged">Damaged</option><option value="poor">Poor</option>
            </select></div>
          <div class="fm-field" style="margin-top:12px"><label for="return_remarks">Return remarks</label>
            <textarea class="fm-control" id="return_remarks" name="return_remarks"></textarea></div>
          <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit" name="action" value="return">Receive &amp; close movement</button></div>
        </form>
      </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($m['reason_label']) || $officeStep): ?>
    <section class="fm-card">
      <div class="fm-card-head"><h2>Office forwarding</h2>
        <?php if (fm_can('fm.office.action', (string)$m['file_registry'], $user) || fm_can('fm.office.manage', null, $user)): ?>
          <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/office-flow.php?movement=<?= $id ?>">Open chain</a>
        <?php endif; ?>
      </div>
      <div class="fm-card-body">
        <dl class="fm-dl">
          <div><dt>Recorded reason</dt><dd><?= e((string)($m['reason_label'] ?: '—')) ?></dd></div>
          <div><dt>Current office</dt><dd><?= e((string)($officeCurrentName['name'] ?? $m['destination_label'])) ?></dd></div>
          <div><dt>Office action</dt><dd><?= e(fm_office_status_label((string)($m['office_action_status'] ?: 'unactioned'))) ?></dd></div>
        </dl>
        <?php if (trim((string)($m['office_action_notes'] ?? '')) !== ''): ?>
          <p style="font-size:12px;color:var(--fm-muted)"><?= e((string)$m['office_action_notes']) ?></p>
        <?php endif; ?>
        <?php if ($officeChain): ?>
          <div style="margin-top:14px">
            <strong style="display:block;font-size:12px;margin-bottom:8px">Complete office journey</strong>
            <ol style="margin:0;padding-left:18px">
              <?php foreach ($officeChain as $step): ?>
                <li style="margin-bottom:8px">
                  <strong><?= e((string)($step['from_name'] ?: 'Registry')) ?> → <?= e((string)$step['to_name']) ?></strong>
                  <div style="font-size:11px;color:var(--fm-muted)">
                    <?= e(fm_office_status_label((string)$step['status'])) ?> · <?= e((string)$step['forwarded_at']) ?>
                    <?= !empty($step['returned_at']) ? ' · Returned ' . e((string)$step['returned_at']) : '' ?>
                  </div>
                  <?php if (trim((string)$step['notes']) !== ''): ?><div style="font-size:11px"><?= e((string)$step['notes']) ?></div><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ol>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Approval decisions</h2></div>
      <div class="fm-card-body tight">
        <?php if (!$approvals): ?><div class="fm-empty">No decision recorded yet.</div><?php else: ?>
        <table class="fm-mini-table"><?php foreach ($approvals as $a): ?><tr>
          <td><span class="badge <?= $a['decision']==='approved'?'badge-green':'badge-red' ?>"><?= e((string)$a['decision']) ?></span></td>
          <td><?= e((string)$a['actor_name']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)$a['created_at']) ?></span></td>
        </tr><?php endforeach; ?></table>
        <?php endif; ?>
      </div>
    </section>

    <section class="fm-card">
      <div class="fm-card-head"><h2>Movement history</h2></div>
      <div class="fm-card-body">
        <?php if (!$events): ?><div class="fm-empty">No events.</div><?php else: ?>
        <ul class="fm-timeline"><?php foreach ($events as $ev): ?>
          <li><div class="t-when"><?= e((string)$ev['created_at']) ?></div>
            <div class="t-title"><?= e(ucwords(str_replace('_',' ',(string)$ev['event_type']))) ?></div>
            <div class="t-detail"><?= e((string)($ev['details'] ?? '')) ?></div></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php fm_page_end(); ?>
