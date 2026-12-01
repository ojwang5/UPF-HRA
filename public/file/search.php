<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_permission('fm.file.search');

$term = trim((string)($_GET['q'] ?? ''));
$filters = [
    'registry' => (string)($_GET['registry'] ?? ''),
    'status'   => (string)($_GET['status'] ?? ''),
];
$rows = $term !== '' ? fm_universal_search($term, $filters, $user) : [];
$registries = array_values(array_intersect(FM_REGISTRY_CODES, fm_user_registries($user)));

fm_page_start('Universal Search', 'search', $user);
fm_heading('Universal File Search',
    'Search across force number, file number, name, rank, registry, department, region, movement reference, external institution and physical shelf location.');
?>

<form method="get" action="/file/search.php" class="fm-card">
  <div class="fm-card-body">
    <div class="fm-filters">
      <div class="fm-field" style="grid-column:span 2">
        <label for="q">Search term</label>
        <input class="fm-control" id="q" name="q" value="<?= e($term) ?>" placeholder="Force no, file no, name, movement ref, institution, shelf…" autofocus>
      </div>
      <div class="fm-field">
        <label for="registry">Registry</label>
        <select class="fm-control" id="registry" name="registry">
          <option value="">All permitted registries</option>
          <?php foreach ($registries as $code): ?>
            <option value="<?= e($code) ?>" <?= $filters['registry'] === $code ? 'selected' : '' ?>><?= e(fm_registry_name($code)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field">
        <label for="status">Status</label>
        <select class="fm-control" id="status" name="status">
          <option value="">Any status</option>
          <?php foreach (['in_registry','outside_registry','in_transit','missing','retired','transferred'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(fm_status_label($s)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fm-field" style="justify-content:flex-end">
        <button type="submit" class="fm-btn fm-btn-primary">Search</button>
      </div>
    </div>
  </div>
</form>

<section class="fm-card">
  <div class="fm-card-head"><h2>Results</h2>
    <?php if ($term !== ''): ?><span class="badge badge-slate"><?= count($rows) ?> found</span><?php endif; ?>
  </div>
  <div class="fm-card-body tight">
    <?php if ($term === ''): ?>
      <div class="fm-empty"><strong>Enter a search term</strong>Results are limited to registries your role is authorised to view.</div>
    <?php elseif (!$rows): ?>
      <div class="fm-empty"><strong>No matching files</strong>Try a different term or clear the filters.</div>
    <?php else: ?>
    <div class="fm-table-wrap"><table class="fm-table">
      <thead><tr><th>File number</th><th>Force number</th><th>Officer</th><th>Rank</th><th>Registry</th><th>Directorate</th><th>Storage</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e((string)$r['file_no']) ?></strong></td>
          <td><?= e((string)$r['service_no']) ?></td>
          <td><?= e((string)$r['full_name']) ?></td>
          <td><?= e((string)$r['rank']) ?></td>
          <td><?= e(fm_registry_name((string)$r['registry_code'])) ?></td>
          <td><?= e((string)($r['directorate'] ?: '—')) ?></td>
          <td style="font-size:11px"><?= e((string)($r['storage_address'] ?: '—')) ?></td>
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
