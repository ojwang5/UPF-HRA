<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.document.view');
$canUpload = fm_can('fm.document.upload');

$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canUpload && isset($_FILES['document'])) {
    $result = fm_store_document($_FILES['document'], $_POST, $user);
    if (!empty($result['ok'])) {
        fm_redirect('/file/documents.php?file_id=' . (int)($_POST['file_id'] ?? 0), 'Document stored securely.');
    }
    $notice = (string)($result['error'] ?? 'Upload failed.');
}

$allowed = fm_user_registries($user);
$in = implode(',', array_fill(0, max(1, count($allowed)), '?'));
$params = $allowed ?: [0];
$where = "f.registry_code IN ($in)";
$fileFilter = (int)($_GET['file_id'] ?? 0);
if ($fileFilter > 0) { $where .= ' AND d.file_id=?'; $params[] = $fileFilter; }
$catFilter = (string)($_GET['category'] ?? '');
if ($catFilter !== '' && isset(FM_DOC_CATEGORIES[$catFilter])) { $where .= ' AND d.category=?'; $params[] = $catFilter; }
$currentOnly = ($_GET['scope'] ?? 'current') !== 'all';
if ($currentOnly) $where .= ' AND d.is_current=1';
$st = db()->prepare("SELECT d.*, f.file_no, f.registry_code, e.service_no, e.full_name, u.full_name uploader
                     FROM fm_documents d JOIN fm_files f ON f.id=d.file_id
                     JOIN employees e ON e.id=f.employee_id
                     LEFT JOIN users u ON u.id=d.uploaded_by
                     WHERE $where ORDER BY d.uploaded_at DESC LIMIT 300");
$st->execute($params);
$rows = $st->fetchAll();

$files = fm_files_query(['limit' => 500], $user);
$fileRow = $fileFilter ? fm_get_file($fileFilter) : null;

fm_page_start('Digital Documents', 'documents', $user);
fm_heading('Digital Document Store',
    'PDF and approved images are encrypted at rest, stored outside the public web directory and logged on every view or download.');
?>

<?php if ($notice !== ''): ?><div class="fm-alert fm-alert-error"><?= e($notice) ?></div><?php endif; ?>

<?php if ($canUpload): ?>
<section class="fm-card">
  <div class="fm-card-head"><h2>Upload a document</h2><span class="badge badge-slate">Max <?= round((int)fm_setting('fm_document_max_bytes','10485760')/1048576) ?> MB</span></div>
  <div class="fm-card-body">
    <form method="post" action="/file/documents.php" enctype="multipart/form-data" id="fm-document-form">
      <?= csrf_field() ?>
      <div class="fm-form-grid">
        <div class="fm-field wide"><label for="up_file">File record *</label>
          <select class="fm-control" id="up_file" name="file_id" required>
            <option value="0">— Select file —</option>
            <?php foreach ($files as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fileFilter===(int)$f['id']?'selected':'' ?>><?= e($f['file_no'].' — '.$f['full_name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fm-field"><label for="category">Category *</label>
          <select class="fm-control" id="category" name="category" required>
            <?php foreach (FM_DOC_CATEGORIES as $c => $l): ?><option value="<?= e($c) ?>"><?= e($l) ?></option><?php endforeach; ?>
          </select></div>
        <div class="fm-field"><label for="title">Title</label><input class="fm-control" id="title" name="title" placeholder="Optional — defaults to category"></div>
        <div class="fm-field wide"><label for="description">Description</label><textarea class="fm-control" id="description" name="description"></textarea></div>
        <div class="fm-field wide">
          <label>Document source *</label>
          <div class="fm-capture-tabs" role="group" aria-label="Document source">
            <button type="button" class="fm-btn fm-btn-outline fm-btn-sm active" id="fm-source-upload" data-fm-source="upload">Upload from device</button>
            <button type="button" class="fm-btn fm-btn-outline fm-btn-sm" id="fm-source-camera" data-fm-source="camera">Camera / page capture</button>
          </div>

          <div id="fm-upload-pane">
            <input class="fm-control" type="file" id="document" name="document"
                   accept="application/pdf,image/png,image/jpeg" required>
            <span class="hint">PDF, PNG or JPG. The file is encrypted after upload.</span>
          </div>

          <div id="fm-camera-pane" class="fm-camera-pane" hidden>
            <div class="fm-camera-controls">
              <select class="fm-control" id="fm-camera-device" aria-label="Camera device" style="max-width:280px">
                <option value="">Default camera</option>
              </select>
              <button type="button" class="fm-btn fm-btn-primary fm-btn-sm" id="fm-camera-start">Start camera</button>
              <button type="button" class="fm-btn fm-btn-gold fm-btn-sm" id="fm-camera-capture" disabled>Capture page</button>
              <button type="button" class="fm-btn fm-btn-outline fm-btn-sm" id="fm-camera-retake" disabled>Retake</button>
            </div>
            <div class="fm-camera-stage">
              <video id="fm-camera-video" playsinline muted hidden></video>
              <canvas id="fm-camera-canvas" hidden></canvas>
              <img id="fm-camera-preview" alt="Captured page preview" hidden>
              <span class="fm-camera-hint" id="fm-camera-hint">Start the camera, place the page in frame, then capture it as a JPG.</span>
            </div>
            <div class="fm-camera-status" id="fm-camera-status" role="status"></div>
            <span class="fm-camera-hint">Camera access needs HTTPS or localhost. You can switch back to a normal upload at any time.</span>
          </div>
        </div>
      </div>
      <div class="fm-form-actions"><button class="fm-btn fm-btn-primary" type="submit">Upload &amp; encrypt</button></div>
    </form>
  </div>
</section>
<?php endif; ?>

<form method="get" action="/file/documents.php" class="fm-card">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field"><label for="file_id">File</label><select class="fm-control" id="file_id" name="file_id">
        <option value="0">All files</option>
        <?php foreach ($files as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fileFilter===(int)$f['id']?'selected':'' ?>><?= e($f['file_no'].' — '.$f['full_name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="fm-field"><label for="category">Category</label><select class="fm-control" id="category_f" name="category">
        <option value="">All categories</option>
        <?php foreach (FM_DOC_CATEGORIES as $c => $l): ?><option value="<?= e($c) ?>" <?= $catFilter===$c?'selected':'' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></div>
      <div class="fm-field"><label for="scope">Versions</label><select class="fm-control" id="scope" name="scope">
        <option value="current" <?= $currentOnly?'selected':'' ?>>Current only</option>
        <option value="all" <?= !$currentOnly?'selected':'' ?>>All versions</option>
      </select></div>
      <div class="fm-field" style="justify-content:flex-end"><button class="fm-btn fm-btn-navy" type="submit">Filter</button></div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head"><h2>Document register</h2><span class="badge badge-slate"><?= count($rows) ?></span></div>
  <div class="fm-card-body tight">
    <?php if (!$rows): ?><div class="fm-empty"><strong>No documents found</strong>Upload a PDF or approved image to begin.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>Document ID</th><th>Title</th><th>File</th><th>Officer</th><th>Category</th><th>Version</th><th>Uploaded</th><th>Actions</th></tr></thead>
      <tbody><?php foreach ($rows as $d): ?>
        <tr><td style="font-family:monospace;font-size:11px;white-space:nowrap"><?= e((string)($d['document_uid'] ?: '—')) ?></td>
          <td><strong><?= e((string)$d['title']) ?></strong>
              <div style="font-size:11px;color:var(--fm-muted)"><?= e((string)$d['original_name']) ?> · <?= number_format((int)$d['size_bytes']) ?> bytes</div></td>
          <td><?= e((string)$d['file_no']) ?></td><td><?= e((string)$d['full_name']) ?></td>
          <td><?= e(FM_DOC_CATEGORIES[$d['category']] ?? (string)$d['category']) ?></td>
          <td><span class="badge badge-slate">v<?= (int)$d['version'] ?></span><?= $d['is_current']?' <span class="badge badge-green">current</span>':'' ?></td>
          <td><?= e((string)$d['uploaded_at']) ?><br><span style="font-size:11px;color:var(--fm-muted)"><?= e((string)($d['uploader'] ?: '—')) ?></span></td>
          <td>
            <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/document.php?action=preview&id=<?= (int)$d['id'] ?>">Preview</a>
            <?php if (fm_can('fm.document.download', $d['registry_code'], $user)): ?>
              <a class="fm-btn fm-btn-primary fm-btn-sm" href="/file/document.php?action=download&id=<?= (int)$d['id'] ?>">Download</a>
            <?php endif; ?>
            <a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/document.php?action=versions&id=<?= (int)$d['id'] ?>">History</a>
          </td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<script>
(function(){
  const form        = document.getElementById('fm-document-form');
  const uploadTab   = document.getElementById('fm-source-upload');
  const cameraTab   = document.getElementById('fm-source-camera');
  const uploadPane  = document.getElementById('fm-upload-pane');
  const cameraPane  = document.getElementById('fm-camera-pane');
  const fileInput   = document.getElementById('document');
  const deviceSel   = document.getElementById('fm-camera-device');
  const startBtn    = document.getElementById('fm-camera-start');
  const captureBtn  = document.getElementById('fm-camera-capture');
  const retakeBtn   = document.getElementById('fm-camera-retake');
  const video       = document.getElementById('fm-camera-video');
  const canvas      = document.getElementById('fm-camera-canvas');
  const preview     = document.getElementById('fm-camera-preview');
  const hint        = document.getElementById('fm-camera-hint');
  const status      = document.getElementById('fm-camera-status');
  if (!form || !fileInput || !cameraPane) return;

  let stream = null;
  let mode = 'upload';
  let previewUrl = '';

  function say(text, tone){
    status.textContent = text || '';
    status.className = 'fm-camera-status' + (tone ? ' ' + tone : '');
  }
  function stopCamera(){
    if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
    video.srcObject = null;
    video.hidden = true;
    captureBtn.disabled = true;
  }
  function clearCapture(){
    if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = ''; }
    preview.removeAttribute('src');
    preview.hidden = true;
    canvas.hidden = true;
    hint.hidden = false;
    retakeBtn.disabled = true;
    try { fileInput.value = ''; } catch(e){ fileInput.value = null; }
  }
  function setMode(next){
    mode = next;
    const camera = next === 'camera';
    uploadPane.hidden = camera;
    cameraPane.hidden = !camera;
    uploadTab.classList.toggle('active', !camera);
    cameraTab.classList.toggle('active', camera);
    fileInput.required = !camera;
    if (!camera) { stopCamera(); clearCapture(); say(''); }
  }

  uploadTab.addEventListener('click', () => setMode('upload'));
  cameraTab.addEventListener('click', () => setMode('camera'));

  async function populateDevices(){
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
      const devices = await navigator.mediaDevices.enumerateDevices();
      const current = deviceSel.value;
      deviceSel.innerHTML = '<option value="">Default camera</option>';
      devices.filter(d => d.kind === 'videoinput').forEach((d, i) => {
        const opt = document.createElement('option');
        opt.value = d.deviceId;
        opt.textContent = d.label || ('Camera ' + (i + 1));
        deviceSel.appendChild(opt);
      });
      let found = false;
      for (const option of deviceSel.options) if (option.value === current) { found = true; break; }
      if (found) deviceSel.value = current;
    } catch(e){ /* device list is optional */ }
  }

  async function startCamera(){
    if (!window.isSecureContext) {
      say('Camera capture requires HTTPS or localhost. Use a normal upload instead.', 'error');
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      say('This browser does not support camera capture. Use a normal upload instead.', 'error');
      return;
    }
    stopCamera();
    clearCapture();
    say('Requesting camera access…');
    const deviceId = deviceSel.value;
    const videoConstraints = deviceId
      ? { deviceId: { exact: deviceId }, width: { ideal: 1920 }, height: { ideal: 1080 } }
      : { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } };
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false });
      video.srcObject = stream;
      video.hidden = false;
      hint.hidden = true;
      await video.play();
      captureBtn.disabled = false;
      retakeBtn.disabled = false;
      say('Camera ready. Place the whole page in frame and capture.', 'ok');
      populateDevices();
    } catch(e){
      stopCamera();
      hint.hidden = false;
      say('Camera unavailable: ' + (e && e.message ? e.message : 'permission denied') + '. Use a normal upload instead.', 'error');
    }
  }

  function capturePage(){
    if (!stream || !video.videoWidth || !video.videoHeight) {
      say('The camera is not ready yet.', 'error');
      return;
    }
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const ctx = canvas.getContext('2d');
    if (!ctx) { say('Your browser could not process the captured image.', 'error'); return; }
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    canvas.toBlob(function(blob){
      if (!blob) { say('Capture failed. Try again.', 'error'); return; }
      const stamp = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
      const file = new File([blob], 'page-capture-' + stamp + '.jpg',
                            { type: 'image/jpeg', lastModified: Date.now() });
      if (typeof DataTransfer === 'undefined') {
        say('This browser cannot attach the captured image. Use a normal upload.', 'error');
        return;
      }
      const transfer = new DataTransfer();
      transfer.items.add(file);
      fileInput.files = transfer.files;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(file);
      preview.src = previewUrl;
      preview.hidden = false;
      canvas.hidden = true;
      video.hidden = true;
      hint.hidden = true;
      stopCamera();
      say('Captured ' + file.name + ' (' + Math.round(blob.size / 1024) + ' KB). It will be uploaded and encrypted with this form.', 'ok');
    }, 'image/jpeg', 0.92);
  }

  startBtn.addEventListener('click', startCamera);
  captureBtn.addEventListener('click', capturePage);
  deviceSel.addEventListener('change', function(){ if (stream) startCamera(); });
  retakeBtn.addEventListener('click', function(){ clearCapture(); startCamera(); });
  form.addEventListener('submit', function(e){
    if (mode === 'camera' && (!fileInput.files || !fileInput.files.length)) {
      e.preventDefault();
      say('Capture a page or switch back to a normal upload before submitting.', 'error');
    }
  });
  window.addEventListener('beforeunload', stopCamera);
})();
</script>

<?php fm_page_end(); ?>
