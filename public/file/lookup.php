<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';
$user = fm_require_access();
header('Content-Type: application/json; charset=utf-8');

$term = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($term) < 2) {
    echo json_encode(['ok' => false, 'error' => 'Enter at least two characters.']);
    exit;
}

$allowed = fm_user_registries($user);
$maySearch = false;
foreach ($allowed as $registry) {
    if (fm_can('fm.file.register', $registry, $user) || fm_can('fm.file.search', $registry, $user)) {
        $maySearch = true;
        break;
    }
}
if (!$maySearch) {
    echo json_encode(['ok' => false, 'error' => 'Not authorised.']);
    exit;
}

$rows = [];
$st = db()->prepare("SELECT e.id, e.service_no, e.full_name, e.rank, e.directorate, e.unit,
                            rg.name AS region_name, st.name AS station_name
                     FROM employees e
                     LEFT JOIN regions rg ON rg.id=e.region_id
                     LEFT JOIN stations st ON st.id=e.station_id
                     WHERE e.service_no LIKE ? OR e.full_name LIKE ?
                     ORDER BY e.service_no LIMIT 20");
$like = '%' . $term . '%';
$st->execute([$like, $like]);
foreach ($st->fetchAll() as $r) {
    $registry = fm_classify_rank((string)$r['rank']);
    if (!in_array($registry, $allowed, true)) continue;
    $rows[] = [
        'id' => (int)$r['id'],
        'service_no' => (string)$r['service_no'],
        'full_name' => (string)$r['full_name'],
        'rank' => (string)$r['rank'],
        'registry' => $registry,
        'registry_name' => fm_registry_name($registry),
        'directorate' => (string)($r['directorate'] ?? ''),
        'region' => (string)($r['region_name'] ?? ''),
    ];
}
echo json_encode(['ok' => true, 'rows' => $rows]);
