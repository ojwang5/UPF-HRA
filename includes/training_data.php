<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/communications.php';
require_once __DIR__ . '/helpers.php';

/**
 * Training domain helpers.
 *
 * Course records are course-level (one row per intake/cohort), while the
 * existing on_courses table keeps the individual officer enrolments. A course
 * record freezes the school management team that was in place when that intake
 * started, so later changes to the school roster never rewrite history.
 */

const TRAINING_STAFF_ROLES = [
    'commandant'       => 'Commandant',
    'chief_instructor' => 'Chief Instructor (CI)',
    'course_coordinator'=> 'Course Coordinator',
    'admin'            => 'Admin',
    'school_accountant'=> 'School Accountant',
    'trainer'          => 'Trainer',
    'other'            => 'Other',
];

const TRAINING_STATUSES = [
    'pending'  => 'Pending',
    'ongoing'  => 'Ongoing',
    'halted'   => 'Halted',
    'completed'=> 'Completed',
];

const TRAINING_NATURES = [
    'Professional', 'Promotional', 'Refresher', 'Specialized',
    'Technical / Vocational', 'Induction', 'Other',
];

/** HRD, the training directorate, superadmins and commanders may manage. */
function can_manage_training(array $user): bool {
    if (is_hrd_user($user)) return true;
    $role = (string)($user['role'] ?? '');
    return str_ends_with($role, '_commander') && role_rank($role) >= 3;
}

function require_training_manager(): array {
    $user = require_login();
    if (!can_manage_training($user)) {
        http_response_code(403);
        exit('Access denied. Only Human Resource Development (HRD), commanders and administrators can manage training records.');
    }
    return $user;
}

/** Registries used by the single-record form and by bulk validation. */
function training_reference(PDO $pdo): array {
    $ref = [];
    $queries = [
        'courses' => 'SELECT id, name, nature FROM courses ORDER BY name',
        'schools' => 'SELECT id, name, place FROM training_schools ORDER BY name',
        'directorates' => 'SELECT id, name, code FROM directorates ORDER BY name',
        'units' => 'SELECT u.id, u.name, u.code, d.name AS directorate
                    FROM units u LEFT JOIN directorates d ON d.id=u.directorate_id
                    ORDER BY d.name, u.name',
    ];
    foreach ($queries as $key => $sql) {
        $st = $pdo->query($sql);
        $ref[$key] = $st->fetchAll();
        $st->closeCursor();
    }
    return $ref;
}

/**
 * Current/historical management bodies for training schools.
 * $asOf (Y-m-d) narrows the roster to people in post on that date.
 */
function training_staff_roster(PDO $pdo, ?int $schoolId = null, ?string $asOf = null, bool $includeInactive = false): array {
    $sql = "SELECT s.*, e.rank AS employee_rank, e.service_no, t.name AS school_name
            FROM training_school_staff s
            JOIN training_schools t ON t.id=s.school_id
            LEFT JOIN employees e ON e.id=s.employee_id
            WHERE ".($includeInactive ? '1=1' : 's.active=1');
    $params = [];
    if ($schoolId !== null) {
        $sql .= ' AND s.school_id=?';
        $params[] = $schoolId;
    }
    $sql .= ' ORDER BY t.name, s.role, s.id';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    $st->closeCursor();
    if ($asOf === null || $asOf === '') return $rows;

    return array_values(array_filter($rows, static function (array $r) use ($asOf): bool {
        $start = trim((string)($r['start_date'] ?? ''));
        $end   = trim((string)($r['end_date'] ?? ''));
        return ($start === '' || $start <= $asOf) && ($end === '' || $end >= $asOf);
    }));
}

/** Convert form/bulk management input into snapshot rows. */
function training_management_rows(PDO $pdo, array $raw): array {
    $rows = [];
    foreach (TRAINING_STAFF_ROLES as $slug => $label) {
        if ($slug === 'trainer') continue;
        $entry = $raw[$slug] ?? ($raw['role_'.$slug] ?? '');
        $name = '';
        $employeeId = 0;
        $rank = '';
        $position = $label;
        if (is_array($entry)) {
            $name = trim((string)($entry['name'] ?? ''));
            $employeeId = (int)($entry['employee_id'] ?? 0);
            $rank = trim((string)($entry['rank'] ?? ''));
            $position = trim((string)($entry['position'] ?? '')) ?: $label;
        } else {
            $name = trim((string)$entry);
        }
        if ($name === '' && $employeeId > 0) {
            $emp = $pdo->prepare('SELECT rank, full_name FROM employees WHERE id=?');
            $emp->execute([$employeeId]);
            if ($found = $emp->fetch()) { $name = (string)$found['full_name']; $rank = (string)$found['rank']; }
            $emp->closeCursor();
        }
        if ($name !== '') {
            $rows[] = ['role'=>$slug, 'name'=>$name, 'employee_id'=>$employeeId ?: null,
                       'rank'=>$rank ?: null, 'position'=>$position,
                       'start_date'=>null, 'end_date'=>null];
        }
    }

    $trainers = $raw['trainers'] ?? ($raw['role_trainer'] ?? '');
    if (is_array($trainers)) $trainers = implode("\n", $trainers);
    foreach (preg_split('/[\r\n;|]+/', (string)$trainers) ?: [] as $name) {
        $name = trim($name);
        if ($name !== '') {
            $rows[] = ['role'=>'trainer', 'name'=>$name, 'employee_id'=>null,
                       'rank'=>null, 'position'=>'Trainer',
                       'start_date'=>null, 'end_date'=>null];
        }
    }
    return $rows;
}

/** Build the frozen team for an intake from the roster in force on its start date. */
function training_roster_snapshot(PDO $pdo, int $schoolId, string $asOf): array {
    $out = [];
    foreach (training_staff_roster($pdo, $schoolId, $asOf) as $r) {
        $out[] = [
            'role' => (string)$r['role'],
            'name' => (string)$r['name'],
            'employee_id' => $r['employee_id'] !== null ? (int)$r['employee_id'] : null,
            'rank' => $r['employee_rank'] ?? $r['rank'] ?? null,
            'position' => (TRAINING_STAFF_ROLES[(string)$r['role']] ?? (string)$r['role']),
            'start_date' => $r['start_date'] ?? null,
            'end_date' => $r['end_date'] ?? null,
        ];
    }
    return $out;
}

function training_course_id(PDO $pdo, string $name, string $nature, int $userId): ?int {
    $name = trim($name);
    if ($name === '') return null;
    $st = $pdo->prepare('SELECT id FROM courses WHERE LOWER(name)=LOWER(?)');
    $st->execute([$name]);
    $id = $st->fetchColumn();
    $st->closeCursor();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT IGNORE INTO courses (name,nature,created_by) VALUES (?,?,?)')
        ->execute([$name, $nature ?: 'Professional', $userId]);
    $st->execute([$name]);
    $id = $st->fetchColumn();
    $st->closeCursor();
    return $id ? (int)$id : null;
}

function training_school_id(PDO $pdo, string $name, string $place, int $userId): ?int {
    $name = trim($name);
    if ($name === '') return null;
    $st = $pdo->prepare('SELECT id FROM training_schools WHERE LOWER(name)=LOWER(?)');
    $st->execute([$name]);
    $id = $st->fetchColumn();
    $st->closeCursor();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT IGNORE INTO training_schools (name,place,created_by) VALUES (?,?,?)')
        ->execute([$name, $place !== '' ? $place : null, $userId]);
    $st->execute([$name]);
    $id = $st->fetchColumn();
    $st->closeCursor();
    return $id ? (int)$id : null;
}

/** Split a bulk "units" cell into names/codes. */
function training_unit_names(string $raw): array {
    $out = [];
    foreach (preg_split('/[;|]+/', $raw) ?: [] as $name) {
        $name = trim($name);
        if ($name !== '') $out[] = $name;
    }
    return $out;
}

/** Resolve unit ids/names to (id, name) pairs; unknown names are kept as text. */
function training_units(PDO $pdo, $ids, string $names, ?int $directorateId): array {
    $out = [];
    $seen = [];
    foreach ((array)$ids as $id) {
        $id = (int)$id;
        if (!$id) continue;
        $st = $pdo->prepare('SELECT id, name FROM units WHERE id=?');
        $st->execute([$id]);
        if ($u = $st->fetch()) {
            $key = strtolower((string)$u['name']);
            if (!isset($seen[$key])) { $out[] = ['id'=>(int)$u['id'], 'name'=>(string)$u['name']]; $seen[$key] = true; }
        }
        $st->closeCursor();
    }
    foreach (training_unit_names($names) as $name) {
        $key = strtolower($name);
        if (isset($seen[$key])) continue;
        $st = $pdo->prepare('SELECT id, name FROM units WHERE LOWER(name)=LOWER(?) OR LOWER(code)=LOWER(?) ORDER BY (directorate_id=?) DESC LIMIT 1');
        $st->execute([$name, $name, $directorateId]);
        if ($u = $st->fetch()) {
            $out[] = ['id'=>(int)$u['id'], 'name'=>(string)$u['name']];
        } else {
            $out[] = ['id'=>null, 'name'=>$name];
        }
        $st->closeCursor();
        $seen[$key] = true;
    }
    return $out;
}

/**
 * Insert or update one course-level record, including units, enrolment links
 * and the immutable management snapshot.
 *
 * @return array{id:int,code:string,was_update:bool}
 */
function training_save_record(PDO $pdo, array $d, array $user, ?int $id = null): array {
    $wasUpdate = $id !== null;
    $courseName = trim((string)($d['course_name'] ?? ''));
    $schoolName = trim((string)($d['school'] ?? ''));
    $intake     = trim((string)($d['intake'] ?? ''));
    $start      = trim((string)($d['start_date'] ?? ''));
    $end        = trim((string)($d['end_date'] ?? ''));
    $status     = strtolower(trim((string)($d['status'] ?? 'pending')));
    $nature     = trim((string)($d['course_nature'] ?? 'Professional')) ?: 'Professional';
    $code       = strtoupper(trim((string)($d['code'] ?? '')));

    if ($courseName === '') throw new InvalidArgumentException('Course name is required.');
    if ($schoolName === '') throw new InvalidArgumentException('Training school is required.');
    if ($intake === '') throw new InvalidArgumentException('Intake is required.');
    if (!valid_date($start) || !valid_date($end)) throw new InvalidArgumentException('Enter valid start and end dates.');
    if ($end < $start) throw new InvalidArgumentException('End date cannot be before start date.');
    if (!isset(TRAINING_STATUSES[$status])) throw new InvalidArgumentException('Choose a valid course status.');
    if (!in_array($nature, TRAINING_NATURES, true)) $nature = 'Other';
    if (strlen($code) > 64) throw new InvalidArgumentException('Record code is too long.');

    if ($code !== '') {
        $dup = $pdo->prepare('SELECT id FROM course_records WHERE UPPER(code)=UPPER(?)'.($id ? ' AND id<>?' : ''));
        $dup->execute($id ? [$code, $id] : [$code]);
        $duplicate = $dup->fetchColumn();
        $dup->closeCursor();
        if ($duplicate) throw new InvalidArgumentException('That record code is already used.');
    }

    $dirId = (int)($d['directorate_id'] ?? 0) ?: null;
    $dirName = trim((string)($d['directorate'] ?? ''));
    if ($dirId) {
        $st = $pdo->prepare('SELECT name FROM directorates WHERE id=?');
        $st->execute([$dirId]);
        $dirName = (string)($st->fetchColumn() ?: $dirName);
        $st->closeCursor();
    } elseif ($dirName !== '') {
        $st = $pdo->prepare('SELECT id, name FROM directorates WHERE LOWER(name)=LOWER(?) OR LOWER(code)=LOWER(?) LIMIT 1');
        $st->execute([$dirName, $dirName]);
        if ($dr = $st->fetch()) { $dirId = (int)$dr['id']; $dirName = (string)$dr['name']; }
        $st->closeCursor();
    }

    $courseId  = training_course_id($pdo, $courseName, $nature, (int)$user['id']);
    $schoolId  = training_school_id($pdo, $schoolName, (string)($d['place'] ?? ''), (int)$user['id']);
    $duration  = (int)($d['duration_days'] ?? 0) ?: leave_days_between($start, $end);
    $values = [
        $code !== '' ? $code : null, $courseId, $courseName, $nature,
        $schoolId, $schoolName, trim((string)($d['place'] ?? '')) ?: null,
        $intake, $dirId, $dirName !== '' ? $dirName : null,
        $start, $end, $duration, trim((string)($d['sponsor'] ?? '')) ?: null,
        $status, trim((string)($d['notes'] ?? '')) ?: null,
    ];

    if ($id) {
        $exists = $pdo->prepare('SELECT id FROM course_records WHERE id=?');
        $exists->execute([$id]);
        $found = $exists->fetchColumn();
        $exists->closeCursor();
        if (!$found) throw new InvalidArgumentException('Course record not found.');
        $pdo->prepare('UPDATE course_records SET code=?,course_id=?,course_name=?,course_nature=?,
                       school_id=?,school=?,place=?,intake=?,directorate_id=?,directorate=?,
                       start_date=?,end_date=?,duration_days=?,sponsor=?,status=?,notes=?,
                       updated_by=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
            ->execute([...$values, (int)$user['id'], $id]);
    } else {
        $pdo->prepare('INSERT INTO course_records (code,course_id,course_name,course_nature,
                       school_id,school,place,intake,directorate_id,directorate,
                       start_date,end_date,duration_days,sponsor,status,notes,created_by,updated_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([...$values, (int)$user['id'], (int)$user['id']]);
        $id = (int)$pdo->lastInsertId();
    }

    if ($code === '') {
        $code = 'CR'.date('Y').str_pad((string)$id, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE course_records SET code=? WHERE id=? AND (code IS NULL OR code=?)')
            ->execute([$code, $id, '']);
    }

    $pdo->prepare('DELETE FROM course_record_units WHERE course_record_id=?')->execute([$id]);
    $units = training_units($pdo, $d['unit_ids'] ?? [], (string)($d['units'] ?? ''), $dirId);
    $unitIns = $pdo->prepare('INSERT IGNORE INTO course_record_units (course_record_id,unit_id,unit_name) VALUES (?,?,?)');
    foreach ($units as $u) $unitIns->execute([$id, $u['id'], $u['name']]);

    $management = training_management_rows($pdo, $d['management'] ?? []);
    if (!$management) $management = training_roster_snapshot($pdo, (int)$schoolId, $start);
    $pdo->prepare('DELETE FROM course_record_management WHERE course_record_id=?')->execute([$id]);
    $mgIns = $pdo->prepare('INSERT INTO course_record_management
        (course_record_id,school_id,role,employee_id,name,rank,position,start_date,end_date)
        VALUES (?,?,?,?,?,?,?,?,?)');
    foreach ($management as $m) {
        if (!isset(TRAINING_STAFF_ROLES[$m['role']])) continue;
        $mgIns->execute([$id, $schoolId, $m['role'], $m['employee_id'], $m['name'],
            $m['rank'], $m['position'], $m['start_date'], $m['end_date']]);
    }

    // Attach existing officer enrolments that describe the same intake.
    $pdo->prepare("UPDATE on_courses SET course_record_id=?
                   WHERE course_record_id IS NULL
                     AND LOWER(course_name)=LOWER(?)
                     AND LOWER(COALESCE(school,''))=LOWER(?)
                     AND LOWER(COALESCE(intake,''))=LOWER(?)")
        ->execute([$id, $courseName, $schoolName, $intake]);

    return ['id'=>$id, 'code'=>$code, 'was_update'=>$wasUpdate];
}

/** Full detail used by the records list drawer. */
function training_record_detail(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT * FROM course_records WHERE id=?');
    $st->execute([$id]);
    $record = $st->fetch();
    $st->closeCursor();
    if (!$record) return null;
    $st = $pdo->prepare('SELECT unit_id, unit_name FROM course_record_units WHERE course_record_id=? ORDER BY unit_name');
    $st->execute([$id]);
    $record['units'] = $st->fetchAll();
    $st->closeCursor();
    $st = $pdo->prepare('SELECT role,name,rank,position,start_date,end_date,captured_at
                         FROM course_record_management WHERE course_record_id=? ORDER BY id');
    $st->execute([$id]);
    $record['management'] = $st->fetchAll();
    $st->closeCursor();
    $st = $pdo->prepare('SELECT COUNT(*) FROM on_courses WHERE course_record_id=?');
    $st->execute([$id]);
    $record['officers'] = (int)$st->fetchColumn();
    $st->closeCursor();
    return $record;
}
