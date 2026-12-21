<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.document.view');

$id = (int)($_GET['id'] ?? 0);
$action = (string)($_GET['action'] ?? 'preview');

if ($action === 'preview' || $action === 'download') {
    $doc = fm_document_access($id, $action, $user);
    if (!$doc) {
        http_response_code(403);
        exit('Access denied: your role does not permit access to this document.');
    }
    fm_stream_document($doc, $action === 'download');
    exit;
}

// Version history and access audit are views, so use the normal view permission log.
$doc = fm_document_access($id, 'version_list', $user);
if (!$doc) { http_response_code(403); exit('Access denied.'); }

$versions = fm_documents_for((int)$doc['file_id']);
$versions = array_values(array_filter($versions, fn($v) => $v['category'] === $doc['category']));
$access = fm_document_access_log($id);

fm_page_start('Document ' . $doc['title'], 'documents', $user);
fm_heading($doc['title'],
    (string)$doc['file_no'] . ' — ' . (string)$doc['full_name'] . ' · ' . (string)$doc['service_no'],
    '<a class="fm-btn fm-btn-outline" href="/file/documents.php?file_id=' . (int)$doc['file_id'] . '">Back to documents</a>'
);
?>

<div class="fm-two-col">
  <section class="fm-card">
    <div class="fm-card-head"><h2>Document record</h2><span class="badge badge-slate">v<?= (int)$doc['version'] ?></span></div>
    <div class="fm-card-body">
      <dl class="fm-dl">
        <div><dt>Unique document ID</dt><dd style="font-family:monospace;font-weight:600"><?= e((string)($doc['document_uid'] ?: '—')) ?></dd></div>
        <div><dt>Category</dt><dd><?= e(FM_DOC_CATEGORIES[$doc['category']] ?? (string)$doc['category']) ?></dd></div>
        <div><dt>Original filename</dt><dd><?= e((string)$doc['original_name']) ?></dd></div>
        <div><dt>Type</dt><dd><?= e((string)$doc['mime_type']) ?></dd></div>
        <div><dt>Size</dt><dd><?= number_format((int)$doc['size_bytes']) ?> bytes</dd></div>
        <div><dt>SHA-256</dt><dd style="font-size:11px;word-break:break-all"><?= e((string)$doc['sha256']) ?></dd></div>
        <div><dt>Uploaded by</dt><dd><?= e((string)($doc['uploader'] ?? '—')) ?></dd></div>
        <div><dt>Uploaded at</dt><dd><?= e((string)$doc['uploaded_at']) ?></dd></div>
        <div><dt>Description</dt><dd><?= e((string)($doc['description'] ?: '—')) ?></dd></div>
      </dl>
      <div class="fm-form-actions">
        <a class="fm-btn fm-btn-primary" href="/file/document.php?action=preview&id=<?= $id ?>">Preview securely</a>
        <?php if (fm_can('fm.document.download', $doc['registry_code'], $user)): ?>
          <a class="fm-btn fm-btn-navy" href="/file/document.php?action=download&id=<?= $id ?>">Download</a>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="fm-card">
    <div class="fm-card-head"><h2>Access history</h2><span class="badge badge-slate"><?= count($access) ?></span></div>
    <div class="fm-card-body tight">
      <?php if (!$access): ?><div class="fm-empty">No access recorded.</div><?php else: ?>
      <div class="fm-table-wrap"><table class="fm-table">
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>IP</th></tr></thead>
        <tbody><?php foreach ($access as $a): ?><tr>
          <td><?= e((string)$a['created_at']) ?></td>
          <td><?= e((string)($a['full_name'] ?: 'Unknown')) ?></td>
          <td><span class="badge badge-slate"><?= e((string)$a['action']) ?></span></td>
          <td><?= e((string)($a['ip_address'] ?: '—')) ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </section>
</div>

<section class="fm-card">
  <div class="fm-card-head"><h2>Version history</h2></div>
  <div class="fm-card-body tight">
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Version</th><th>Title</th><th>Original name</th><th>Uploaded</th><th>Status</th><th></th></tr></thead>
      <tbody><?php foreach ($versions as $v): ?><tr>
        <td>v<?= (int)$v['version'] ?></td><td><?= e((string)$v['title']) ?></td>
        <td><?= e((string)$v['original_name']) ?></td><td><?= e((string)$v['uploaded_at']) ?></td>
        <td><?= $v['id']==$doc['id'] ? '<span class="badge badge-blue">This document</span>' : ($v['is_current'] ? '<span class="badge badge-green">Current</span>' : '<span class="badge badge-slate">Superseded</span>') ?></td>
        <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/document.php?action=preview&id=<?= (int)$v['id'] ?>">Preview</a></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
  </div>
</section>

<?php fm_page_end(); ?>
