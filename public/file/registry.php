<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

$code = fm_normalize_registry((string)($_GET['code'] ?? ''));
if (!in_array($code, FM_REGISTRY_CODES, true)) $code = fm_user_registries()[0] ?? 'ap';
$user = fm_require_registry($code);
$groupByLetter = in_array($code, ['open', 'confidential'], true);

$filters = [
    'registry' => $code,
    'status'   => (string)($_GET['status'] ?? ''),
    'term'     => (string)($_GET['term'] ?? ''),
    'from'     => (string)($_GET['from'] ?? ''),
    'to'       => (string)($_GET['to'] ?? ''),
    'limit'    => 300,
];
$rows = fm_files_query($filters, $user);

fm_page_start(fm_registry_name($code), $code, $user);
fm_heading(fm_registry_name($code),
    $code === 'confidential'
        ? 'Authorised confidential copies, grouped alphabetically by officer and arranged A–Z. Every copy is linked to its original Open Registry file.'
        : ($code === 'pension'
            ? 'Files of retired personnel transferred through an authorised process. Filed by force number; original registry references are preserved.'
            : ($code === 'ap'
                ? 'Personnel files arranged by force number in ascending order, with current status and physical location.'
                : 'Personnel files grouped alphabetically by officer and arranged A–Z, with current status and physical location.')),
    fm_can('fm.file.register') ? '<a class="fm-btn fm-btn-primary" href="/file/register.php?registry=' . e($code) . '">Register file</a>' : ''
);
?>

<form method="get" action="/file/registry.php" class="fm-card">
  <input type="hidden" name="code" value="<?= e($code) ?>">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field"><label for="term">Search</label><input class="fm-control" id="term" name="term" value="<?= e($filters['term']) ?>" placeholder="File no, force no, name…"></div>
      <div class="fm-field"><label for="status">Status</label>
        <select class="fm-control" id="status" name="status"><option value="">Any</option>
          <?php foreach (['in_registry','outside_registry','in_transit','missing','retired','transferred'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(fm_status_label($s)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field"><label for="from">Opened from</label><input class="fm-control" type="date" id="from" name="from" value="<?= e($filters['from']) ?>"></div>
      <div class="fm-field"><label for="to">Opened to</label><input class="fm-control" type="date" id="to" name="to" value="<?= e($filters['to']) ?>"></div>
      <div class="fm-field" style="justify-content:flex-end"><button type="submit" class="fm-btn fm-btn-navy">Filter</button></div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head"><h2>Registry inventory</h2><span class="badge badge-slate"><?= count($rows) ?> file(s)</span></div>
  <div class="fm-card-body tight">
    <?php if (!$rows): ?><div class="fm-empty"><strong>No files found</strong>Register a file or adjust the filters.</div><?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>File no</th><th>Force no</th><th>Officer</th><th>Rank</th><th>Directorate / Region</th><th>Opened</th><th>Location</th><th>Condition</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php $currentLetter = ''; ?>
      <?php foreach ($rows as $r): ?>
        <?php if ($groupByLetter):
          $letter = strtoupper(substr(trim((string)$r['full_name']), 0, 1));
          if ($letter !== $currentLetter) { $currentLetter = $letter; ?>
            <tr class="fm-group-row"><td colspan="10"><?= e($letter !== '' ? $letter : '#') ?></td></tr>
          <?php }
        endif; ?>
        <tr>
          <td><strong><?= e((string)$r['file_no']) ?></strong></td>
          <td><?= e((string)$r['service_no']) ?></td>
          <td><?= e((string)$r['full_name']) ?></td>
          <td><?= e((string)$r['rank']) ?></td>
          <td style="font-size:11px"><?= e((string)($r['directorate'] ?: '—')) ?><br><?= e((string)($r['region_name'] ?: '—')) ?></td>
          <td><?= e((string)$r['opened_on']) ?></td>
          <td style="font-size:11px;max-width:220px"><?= e((string)($r['current_location'] ?: '—')) ?></td>
          <td><?= e(fm_condition_label((string)$r['file_condition'])) ?></td>
          <td><?= fm_status_badge((string)$r['status']) ?></td>
          <td><a class="fm-btn fm-btn-outline fm-btn-sm" href="/file/file.php?id=<?= (int)$r['id'] ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php fm_page_end(); ?>
