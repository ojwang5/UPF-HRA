<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_registry('confidential');
$links = db()->query("SELECT l.*, c.file_no conf_no, ce.service_no conf_service, ce.full_name conf_name,
                             c.opened_on conf_opened, c.status conf_status,
                             o.file_no original_no, oe.service_no original_service, oe.full_name original_name,
                             au.full_name authoriser
                      FROM fm_confidential_links l
                      JOIN fm_files c ON c.id=l.confidential_file_id
                      JOIN employees ce ON ce.id=c.employee_id
                      JOIN fm_files o ON o.id=l.original_file_id
                      JOIN employees oe ON oe.id=o.employee_id
                      LEFT JOIN users au ON au.id=l.authorised_by
                      ORDER BY l.created_at DESC")->fetchAll();
fm_page_start('Confidential Copies', 'confidential', $user);
fm_heading('Confidential Registry — Copy Control',
    'Every confidential copy is associated with an original Open Registry file and an authorisation reference. Its movement and document history remain separate.');
?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Linked confidential copies</h2><span class="badge badge-purple"><?= count($links) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$links): ?><div class="fm-empty"><strong>No confidential copies linked</strong>Copies are created when an authorised file is registered into the Confidential Registry.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Confidential file</th><th>Officer</th><th>Original Open file</th><th>Authorisation</th><th>Created</th><th></th></tr></thead>
      <tbody><?php foreach ($links as $l): ?>
        <tr><td><a href="/file/file.php?id=<?= (int)$l['confidential_file_id'] ?>"><strong><?= e((string)$l['conf_no']) ?></strong></a><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)$l['conf_service']) ?></span></td>
          <td><?= e((string)$l['conf_name']) ?></td>
          <td><a href="/file/file.php?id=<?= (int)$l['original_file_id'] ?>"><?= e((string)$l['original_no']) ?></a> — <?= e((string)$l['original_name']) ?></td>
          <td><?= e((string)$l['authorisation_ref']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)($l['authoriser'] ?: '—')) ?></span></td>
          <td><?= e((string)$l['created_at']) ?></td>
          <td><?= fm_status_badge((string)$l['conf_status']) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>
<?php fm_page_end(); ?>
