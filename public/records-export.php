<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/communications.php';
require_once __DIR__ . '/../includes/training_data.php';
require_once __DIR__ . '/../includes/training_upload.php';
$user = require_login();
$pdo  = db();
[$scopeW, $scopeP] = scope_where($user, 'e');

$module = $_GET['module'] ?? '';
if ($module === 'course_records') {
    // Any logged-in user may read the course-level registry and export it.
} elseif ($module !== 'courses' && role_rank($user['role']) < role_rank('post_commander')) {
    http_response_code(403);
    exit('Access denied.');
}
$today  = date('Y-m-d');

/** Open a CSV download handle with a UTF-8 BOM (Excel-friendly). */
function csv_begin(string $filename) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    return $out;
}

if ($module === 'course_records') {
    $where = ['1=1'];
    $params = [];
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $like = '%'.strtolower($q).'%';
        $where[] = "(LOWER(cr.course_name) LIKE ? OR LOWER(cr.school) LIKE ? OR LOWER(cr.intake) LIKE ?
                     OR LOWER(COALESCE(cr.directorate,'')) LIKE ? OR LOWER(COALESCE(cr.code,'')) LIKE ?)";
        $params = array_merge($params, [$like, $like, $like, $like, $like]);
    }
    foreach (['course' => 'cr.course_name', 'school' => 'cr.school'] as $key => $col) {
        $v = trim((string)($_GET[$key] ?? ''));
        if ($v !== '') { $where[] = "LOWER($col)=LOWER(?)"; $params[] = $v; }
    }
    $dirF = trim((string)($_GET['directorate'] ?? ''));
    if ($dirF !== '') { $where[] = "LOWER(COALESCE(cr.directorate,''))=LOWER(?)"; $params[] = $dirF; }
    $unitF = trim((string)($_GET['unit'] ?? ''));
    if ($unitF !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM course_record_units cru WHERE cru.course_record_id=cr.id AND LOWER(cru.unit_name)=LOWER(?))';
        $params[] = $unitF;
    }
    $statusF = strtolower(trim((string)($_GET['status'] ?? '')));
    if (isset(TRAINING_STATUSES[$statusF])) { $where[] = 'cr.status=?'; $params[] = $statusF; }
    $dateFrom = valid_date((string)($_GET['date_from'] ?? '')) ? (string)$_GET['date_from'] : '';
    $dateTo   = valid_date((string)($_GET['date_to'] ?? '')) ? (string)$_GET['date_to'] : '';
    if ($dateFrom !== '') { $where[] = 'cr.end_date>=?'; $params[] = $dateFrom; }
    if ($dateTo !== '') { $where[] = 'cr.start_date<=?'; $params[] = $dateTo; }

    $sortMap = [
        'course' => 'cr.course_name', 'school' => 'cr.school', 'intake' => 'cr.intake',
        'directorate' => "COALESCE(cr.directorate,'')", 'status' => 'cr.status',
        'code' => "COALESCE(cr.code,'')", 'end' => 'cr.end_date',
        'start' => 'cr.start_date',
    ];
    $sortKey = strtolower(trim((string)($_GET['sort'] ?? 'start')));
    if (!isset($sortMap[$sortKey])) $sortKey = 'start';
    $sortDir = strtolower(trim((string)($_GET['dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';

    $stmt = $pdo->prepare("SELECT cr.*,
        (SELECT GROUP_CONCAT(cru.unit_name, ', ') FROM course_record_units cru WHERE cru.course_record_id=cr.id) AS unit_names,
        (SELECT COUNT(*) FROM on_courses oc WHERE oc.course_record_id=cr.id) AS officers,
        (SELECT GROUP_CONCAT(crm.name SEPARATOR '; ') FROM course_record_management crm WHERE crm.course_record_id=cr.id) AS management_names
        FROM course_records cr
        WHERE ".implode(' AND ', $where)."
        ORDER BY {$sortMap[$sortKey]} $sortDir, cr.start_date DESC, cr.intake ASC
        LIMIT 5000");
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt as $r) {
        $rows[] = [
            $r['code'], $r['course_name'], $r['course_nature'], $r['school'], $r['place'],
            $r['intake'], $r['directorate'], $r['unit_names'], $r['start_date'], $r['end_date'],
            $r['duration_days'], $r['sponsor'], $r['status'], (int)$r['officers'],
            $r['management_names'], $r['notes'], $r['created_at'],
        ];
    }
    $headers = ['code','course_name','course_nature','school','place','intake','directorate','units',
                'start_date','end_date','duration_days','sponsor','status','officers',
                'management_names','notes','created_at'];
    $format = strtolower((string)($_GET['format'] ?? 'csv'));
    if ($format === 'xlsx') {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="course-records-'.$today.'.xlsx"');
        echo training_xlsx_bytes(array_merge([$headers], $rows), 'Course Records');
        exit;
    }
    $out = csv_begin('course-records-'.$today.'.csv');
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out); exit;
}

if ($module === 'courses') {
    $courseWhere = is_hrd_user($user) ? '1=1' : $scopeW;
    $courseParams = is_hrd_user($user) ? [] : $scopeP;
    $stmt = $pdo->prepare("SELECT oc.*, e.service_no, e.rank, e.full_name, e.directorate, e.unit,
                                  rg.name AS region_name, dv.name AS division_name,
                                  st.name AS station_name, pt.name AS post_name
                           FROM on_courses oc
                           JOIN employees e ON e.id=oc.employee_id
                           LEFT JOIN regions   rg ON rg.id=e.region_id
                           LEFT JOIN divisions dv ON dv.id=e.division_id
                           LEFT JOIN stations  st ON st.id=e.station_id
                           LEFT JOIN posts     pt ON pt.id=e.post_id
                           WHERE $courseWhere
                           ORDER BY oc.start_date DESC, " . personnel_order_sql('e') . "
                           LIMIT 5000");
    $stmt->execute($courseParams);
    $out = csv_begin('courses-'.$today.'.csv');
    fputcsv($out, ['service_no','rank','full_name','course_name','course_nature','school','place','intake',
                   'start_date','end_date','duration_days','sponsor','status','notes',
                   'directorate','unit','region','division','station','post']);
    foreach ($stmt as $r) {
        fputcsv($out, [$r['service_no'],$r['rank'],$r['full_name'],$r['course_name'],$r['course_nature'],
                       $r['school'],$r['place'],$r['intake'],$r['start_date'],$r['end_date'],$r['duration_days'],
                       $r['sponsor'],$r['status'],$r['notes'],$r['directorate'],$r['unit'],
                       $r['region_name'],$r['division_name'],$r['station_name'],$r['post_name']]);
    }
    fclose($out); exit;
}

if ($module === 'assignments') {
    $stmt = $pdo->prepare("SELECT sa.*, e.service_no, e.rank, e.full_name, e.directorate, e.unit,
                                  rg.name AS region_name, dv.name AS division_name,
                                  st.name AS station_name, pt.name AS post_name
                           FROM special_assignments sa
                           JOIN employees e ON e.id=sa.employee_id
                           LEFT JOIN regions   rg ON rg.id=e.region_id
                           LEFT JOIN divisions dv ON dv.id=e.division_id
                           LEFT JOIN stations  st ON st.id=e.station_id
                           LEFT JOIN posts     pt ON pt.id=e.post_id
                           WHERE $scopeW
                           ORDER BY sa.start_date DESC, " . personnel_order_sql('e') . "
                           LIMIT 5000");
    $stmt->execute($scopeP);
    $out = csv_begin('special-assignments-'.$today.'.csv');
    fputcsv($out, ['service_no','rank','full_name','title','nature','place','start_date','end_date',
                   'status','notes','end_remarks','directorate','unit','region','division','station','post']);
    foreach ($stmt as $r) {
        fputcsv($out, [$r['service_no'],$r['rank'],$r['full_name'],$r['title'],$r['nature'],$r['place'],
                       $r['start_date'],$r['end_date'],$r['status'],$r['notes'],$r['end_remarks'],
                       $r['directorate'],$r['unit'],$r['region_name'],$r['division_name'],
                       $r['station_name'],$r['post_name']]);
    }
    fclose($out); exit;
}

if ($module === 'transfers') {
    $stmt = $pdo->prepare("SELECT t.*, e.service_no, e.rank, e.full_name AS emp_name,
                                  fr.name AS from_region, fdv.name AS from_division, fst.name AS from_station, fpt.name AS from_post,
                                  tr.name AS to_region,   tdv.name AS to_division,   tst.name AS to_station,   tpt.name AS to_post,
                                  fd.name AS from_dir, fu.name AS from_unit, td.name AS to_dir, tu.name AS to_unit,
                                  resp.name AS responsibility
                           FROM transfers t
                           LEFT JOIN responsibilities resp ON resp.id=t.responsibility_id
                           JOIN employees e ON e.id=t.employee_id
                           LEFT JOIN regions    fr  ON fr.id=t.from_region_id
                           LEFT JOIN divisions  fdv ON fdv.id=t.from_division_id
                           LEFT JOIN stations   fst ON fst.id=t.from_station_id
                           LEFT JOIN posts      fpt ON fpt.id=t.from_post_id
                           LEFT JOIN regions    tr  ON tr.id=t.to_region_id
                           LEFT JOIN divisions  tdv ON tdv.id=t.to_division_id
                           LEFT JOIN stations   tst ON tst.id=t.to_station_id
                           LEFT JOIN posts      tpt ON tpt.id=t.to_post_id
                           LEFT JOIN directorates fd ON fd.id=t.from_directorate_id
                           LEFT JOIN units      fu  ON fu.id=t.from_unit_id
                           LEFT JOIN directorates td ON td.id=t.to_directorate_id
                           LEFT JOIN units      tu  ON tu.id=t.to_unit_id
                           WHERE $scopeW
                           ORDER BY t.requested_at DESC, " . personnel_order_sql('e') . "
                           LIMIT 5000");
    $stmt->execute($scopeP);
    $out = csv_begin('transfers-'.$today.'.csv');
    fputcsv($out, ['service_no','rank','full_name','transfer_scope','from','to','reason','responsibility',
                   'transfer_date','effective_date','status','report_status','requested_at']);
    foreach ($stmt as $r) {
        if (($r['transfer_scope'] ?? 'hierarchy') === 'hierarchy') {
            $from = trim(($r['from_region']??'').' › '.($r['from_division']??'').' › '.($r['from_station']??'').' › '.($r['from_post']??''), ' › ');
            $to   = trim(($r['to_region']??'').' › '.($r['to_division']??'').' › '.($r['to_station']??'').' › '.($r['to_post']??''), ' › ');
        } else {
            $from = trim(($r['from_dir']??'—').' › '.($r['from_unit']??'—'), ' ›');
            $to   = trim(($r['to_dir']??'—').' › '.($r['to_unit']??'—'), ' ›');
        }
        fputcsv($out, [$r['service_no'],$r['rank'],$r['emp_name'],$r['transfer_scope'],$from,$to,
                       $r['reason'],$r['responsibility'] ?? '',$r['transfer_date'],$r['effective_date'],$r['status'],
                       $r['report_status'] ?? 'pending',$r['requested_at']]);
    }
    fclose($out); exit;
}

http_response_code(400);
flash('err', 'Unknown export module.');
header('Location: /index.php'); exit;
