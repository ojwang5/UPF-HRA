<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/**
 * URL for a resized personnel photo. The endpoint generates and caches a
 * thumbnail on first request, so full-size uploads never hit list pages.
 */
function photo_url(string $path, int $width = 160): string {
    if ($path === '') return '';
    return '/thumb.php?f=' . rawurlencode(basename($path)) . '&w=' . max(32, min(800, $width));
}

/* ─── Password policy ─────────────────────────────────────────────
 * A valid password must contain at least one capital letter, one small
 * letter and one special character, and be longer than 6 characters. */
const PASSWORD_MIN_LENGTH = 7;

/** Returns the list of unmet policy requirements (empty array = compliant). */
function password_policy_errors(string $pw): array {
    $errs = [];
    if (strlen($pw) < PASSWORD_MIN_LENGTH)   $errs[] = 'more than 6 characters';
    if (!preg_match('/[A-Z]/', $pw))         $errs[] = 'a capital letter';
    if (!preg_match('/[a-z]/', $pw))         $errs[] = 'a small letter';
    if (!preg_match('/[^A-Za-z0-9]/', $pw))  $errs[] = 'a special character';
    return $errs;
}

function password_policy_ok(string $pw): bool { return password_policy_errors($pw) === []; }

function password_policy_hint(): string {
    return 'Password must contain a capital letter, a small letter, a special character, and be more than 6 characters long.';
}

/* ─── Icon SVG snippets ─── */
const ICO_PLUS   = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>';
const ICO_TRASH  = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
const ICO_EDIT   = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>';
const ICO_SAVE   = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
const ICO_CANCEL = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
const ICO_SEARCH = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
const ICO_SEND   = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>';
const ICO_EYE    = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const ICO_OK     = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>';
const ICO_REJECT = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>';
const ICO_KEY    = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>';
const ICO_DL     = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
const ICO_PRINT  = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>';
const ICO_GEN    = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';
const ICO_BELL   = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>';
const ICO_OK_ALL = '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/><polyline points="20 12 9 23 4 18"/></svg>';

/* ─── UPF Rank seniority (highest first) ─── */
const UPF_RANKS = [
    'IGP','DIGP','CJS','AIGP','SCP','CP','ACP','SSP','SP','ASP',
    'IP','AIP','HCM','HC','S/SGT','SGT','CPL','L/CPL','PC','PPC','SPC','CIVILIAN',
];

/** Long-form rank spellings found in legacy records, mapped to their canonical code. */
const UPF_RANK_ALIASES = [
    'Inspector' => 'IP',
    'Sergeant'  => 'SGT',
    'Corporal'  => 'CPL',
    'Constable' => 'PC',
    'Private'   => 'PPC',
];

/**
 * Canonical order in which personnel fields are shown everywhere in the system:
 * force/file number, then rank, then full name.
 */
const PERSONNEL_COLUMNS = [
    'service_no' => 'File/Force No',
    'rank'       => 'Rank',
    'full_name'  => 'Full Name',
];

/** SQL string literal for a rank value. */
function rank_sql_literal(string $r): string {
    return "'" . str_replace("'", "''", $r) . "'";
}

/** Returns a SQL CASE expression for ORDER BY rank seniority (alias defaults to 'e') */
function rank_order_sql(string $col = 'e.rank'): string {
    $cases = '';
    foreach (UPF_RANKS as $i => $r) {
        $cases .= 'WHEN ' . rank_sql_literal($r) . ' THEN ' . ($i + 1) . ' ';
    }
    foreach (UPF_RANK_ALIASES as $long => $canon) {
        $i = array_search($canon, UPF_RANKS, true);
        if ($i !== false) {
            $cases .= 'WHEN ' . rank_sql_literal($long) . ' THEN ' . ($i + 1) . ' ';
        }
    }
    return "CASE {$col} {$cases}ELSE 99 END";
}

/**
 * ORDER BY fragment listing personnel in rank-seniority order, then by
 * force/file number. Append it after any grouping keys (geography, unit, …):
 * `rg.name, ` . personnel_order_sql('e')
 */
function personnel_order_sql(string $empAlias = 'e'): string {
    return rank_order_sql($empAlias . '.rank')
         . ', ' . $empAlias . '.service_no'
         . ', ' . $empAlias . '.full_name';
}

/**
 * Renders a personnel row as a single label in the canonical order:
 * `File/Force No - RANK Full Name`. Used by every personnel dropdown.
 */
function personnel_label(array $emp, string $sep = ' — '): string {
    $no   = trim((string)($emp['service_no'] ?? ''));
    $rank = trim((string)($emp['rank']   ?? ''));
    $name = trim((string)($emp['full_name'] ?? ''));
    $body = trim($rank . ' ' . $name);
    if ($no === '') return $body !== '' ? $body : '—';
    return $body !== '' ? $no . $sep . $body : $no;
}

/**
 * Looks up a personnel record by id and renders its canonical label
 * (`File/Force No — RANK Full Name`). Used for audit/activity references.
 */
function personnel_label_by_id(PDO $pdo, int $id): string {
    if ($id <= 0) return '—';
    try {
        $st = $pdo->prepare("SELECT service_no, rank, full_name FROM employees WHERE id=?");
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ? personnel_label($row) : '—';
    } catch (\Throwable $e) {
        return '—';
    }
}

/**
 * Canonical rank list for dropdowns, plus any legacy long-form rank that
 * exists in the data so editing such a record does not silently clear it.
 */
function rank_options(?PDO $pdo = null): array {
    $opts = UPF_RANKS;
    if ($pdo) {
        try {
            $used = $pdo->query("SELECT DISTINCT rank FROM employees WHERE rank IS NOT NULL AND rank <> ''")
                        ->fetchAll(PDO::FETCH_COLUMN);
            foreach ($used as $r) {
                if (!in_array($r, $opts, true)) $opts[] = $r;
            }
        } catch (\Throwable $e) { /* employees table not created yet */ }
    }
    return $opts;
}

/** Log a user action to the activity_log table — never throws */
function log_activity(string $action, string $entityType = '', string $entityLabel = '', int $entityId = 0, string $details = ''): void {
    try {
        $u = current_user();
        db()->prepare("INSERT INTO activity_log (user_id,user_name,action,entity_type,entity_id,entity_label,details,ip_address,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())")
            ->execute([
                $u ? (int)$u['id'] : null,
                $u ? $u['full_name'] : 'System',
                $action,
                $entityType  ?: null,
                $entityId    ?: null,
                $entityLabel ?: null,
                $details     ?: null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
    } catch (\Throwable $e) { /* silent — never break the app */ }
}

const ALL_STATUSES = ['present','awol','leave','sick','wounded','suspended','disciplinary','on_duty','on_course','deserted','special_assignment','undeployed','death','retired','missing'];
const STATUS_LABELS = [
    'present'           => 'Present',
    'awol'              => 'AWOL',
    'leave'             => 'On Leave',
    'sick'              => 'Sick',
    'wounded'           => 'Wounded',
    'suspended'         => 'Suspended',
    'disciplinary'      => 'Under Disciplinary',
    'on_duty'           => 'On Duty',
    'on_course'         => 'On Course',
    'deserted'          => 'Deserted',
    'special_assignment'=> 'Special Assignment',
    'undeployed'        => 'Undeployed',
    'death'             => 'Death',
    'retired'           => 'Retired',
    'missing'           => 'Missing',
];
const STATUS_BADGE_CLASS = [
    'present'           => 'badge-present',
    'awol'              => 'badge-awol',
    'leave'             => 'badge-leave',
    'sick'              => 'badge-sick',
    'wounded'           => 'badge-wounded',
    'suspended'         => 'badge-suspended',
    'disciplinary'      => 'badge-disciplinary',
    'on_duty'           => 'badge-on_duty',
    'on_course'         => 'badge-on_course',
    'deserted'          => 'badge-deserted',
    'special_assignment'=> 'badge-special_assignment',
    'undeployed'        => 'badge-undeployed',
    'death'             => 'badge-death',
    'retired'           => 'badge-retired',
    'missing'           => 'badge-missing',
];

/* Statuses that are reported together in one dashboard bucket. */
const STATUS_BUCKETS = [
    'sick' => ['sick','wounded'],
];

function status_label(string $s): string { return STATUS_LABELS[$s] ?? ucfirst($s); }
function status_badge(string $s): string {
    $cls = STATUS_BADGE_CLASS[$s] ?? 'badge';
    return '<span class="badge '.$cls.'">'.e(status_label($s)).'</span>';
}

/** All database status values represented by a dashboard bucket. */
function status_bucket_keys(string $key): array {
    return STATUS_BUCKETS[$key] ?? [$key];
}

/** Human-readable label for a dashboard status bucket. */
function status_bucket_label(string $key): string {
    if (isset(STATUS_BUCKETS[$key])) {
        $labels = array_map('status_label', STATUS_BUCKETS[$key]);
        return implode(' / ', $labels);
    }
    return status_label($key);
}

/** Badge for a transfer lifecycle status. */
function transfer_status_badge(string $s): string {
    [$l,$c] = match($s) {
        'pending'   => ['Pending','badge-sick'],
        'approved'  => ['Approved','badge-on_course'],
        'rejected'  => ['Rejected','badge-awol'],
        'executed'  => ['Executed','badge-present'],
        'cancelled' => ['Cancelled','badge-admin'],
        default     => [ucfirst($s) ?: '—','badge'],
    };
    return '<span class="badge '.$c.'">'.e($l).'</span>';
}

/**
 * Badge showing whether a transferred officer reported at the new workplace.
 * `$awol` is true once the 14-day transfer reporting window has expired.
 */
function transfer_report_badge(string $s, bool $awol = false): string {
    if ($s === 'reported') {
        return '<span class="badge badge-present">Reported</span>';
    }
    if ($awol) {
        return '<span class="badge badge-awol" title="Did not report within 14 days of transfer">AWOL</span>';
    }
    return '<span class="badge badge-sick">Pending report</span>';
}

/* ═══ Selectable report scopes ═══════════════════════════════════════
 * A report may cover the whole command or a single region, division,
 * station/district, directorate or unit. The options below are limited to
 * what the signed-in user is allowed to see, and hierarchy_summary() applies
 * the selected filter on top of the user's normal scope.                  */

const REPORT_SCOPE_LEVELS = ['region','division','station','directorate','unit'];
const REPORT_SCOPE_LABELS = [
    'region'      => 'Region',
    'division'    => 'Division',
    'station'     => 'Station / District',
    'directorate' => 'Directorate',
    'unit'        => 'Unit',
    'post'        => 'Post',
    'hq'          => 'Force (HQ)',
];

/** Entity table/column used when grouping a report at a given level. */
function report_group_sql(string $level): array {
    return match($level) {
        'region'      => ["LEFT JOIN regions gp ON gp.id=e.region_id", "gp.id", "COALESCE(gp.name,'Unassigned')"],
        'division'    => ["LEFT JOIN divisions gp ON gp.id=e.division_id", "gp.id", "COALESCE(gp.name,'Unassigned')"],
        'station'     => ["LEFT JOIN stations gp ON gp.id=e.station_id", "gp.id", "COALESCE(gp.name,'Unassigned')"],
        'post'        => ["LEFT JOIN posts gp ON gp.id=e.post_id", "gp.id", "COALESCE(gp.name,'Unassigned')"],
        'directorate' => ["LEFT JOIN directorates gp ON gp.name=e.directorate", "gp.id", "COALESCE(gp.name,NULLIF(e.directorate,''),'Unassigned')"],
        'unit'        => ["LEFT JOIN directorates gd ON gd.name=e.directorate LEFT JOIN units gp ON gp.directorate_id=gd.id AND gp.name=e.unit", "gp.id", "COALESCE(gp.name,NULLIF(e.unit,''),'Unassigned')"],
        'hq'          => ["", "'hq'", "'Force (HQ)'"],
        default       => ["LEFT JOIN posts gp ON gp.id=e.post_id", "gp.id", "COALESCE(gp.name,'Unassigned')"],
    };
}

/** Level broken down inside a selected scope (e.g. region => divisions). */
function report_scope_child_level(string $level): string {
    return match($level) {
        'region'      => 'division',
        'division'    => 'station',
        'station'     => 'post',
        'directorate' => 'unit',
        'unit'        => 'unit',
        'post'        => 'post',
        'hq'          => 'region',
        default       => 'post',
    };
}

/** Loads one selectable entity (region/division/station/directorate/unit). */
function report_scope_entity(PDO $pdo, string $level, int $id): ?array {
    if ($id <= 0) return null;
    try {
        switch ($level) {
            case 'region':
                $st = $pdo->prepare("SELECT id,name FROM regions WHERE id=?");
                break;
            case 'division':
                $st = $pdo->prepare("SELECT d.id,d.name,d.region_id FROM divisions d WHERE d.id=?");
                break;
            case 'station':
                $st = $pdo->prepare("SELECT s.id,s.name,s.division_id,d.region_id FROM stations s JOIN divisions d ON d.id=s.division_id WHERE s.id=?");
                break;
            case 'directorate':
                $st = $pdo->prepare("SELECT id,name FROM directorates WHERE id=?");
                break;
            case 'unit':
                $st = $pdo->prepare("SELECT u.id,u.name,u.directorate_id,d.name AS directorate_name FROM units u JOIN directorates d ON d.id=u.directorate_id WHERE u.id=?");
                break;
            default:
                return null;
        }
        $st->execute([$id]);
        return $st->fetch() ?: null;
    } catch (\Throwable $e) {
        return null;
    }
}

/** Builds the employee filter used to restrict a report to one entity. */
function report_scope_filter_sql(PDO $pdo, string $level, int $id): ?array {
    $ent = report_scope_entity($pdo, $level, $id);
    if (!$ent) return null;
    return match($level) {
        'region'      => ['sql'=>'e.region_id=?',     'params'=>[$id],                                  'group_level'=>'division', 'label'=>(string)$ent['name']],
        'division'    => ['sql'=>'e.division_id=?',   'params'=>[$id],                                  'group_level'=>'station',  'label'=>(string)$ent['name']],
        'station'     => ['sql'=>'e.station_id=?',    'params'=>[$id],                                  'group_level'=>'post',     'label'=>(string)$ent['name']],
        'directorate' => ['sql'=>'e.directorate=?',   'params'=>[(string)$ent['name']],                 'group_level'=>'unit',     'label'=>(string)$ent['name']],
        'unit'        => ['sql'=>'e.directorate=? AND e.unit=?', 'params'=>[(string)$ent['directorate_name'],(string)$ent['name']], 'group_level'=>'unit', 'label'=>(string)$ent['name']],
        default       => null,
    };
}

/** All entities the user may select for a report, grouped by level. */
function report_scope_options(PDO $pdo, array $user): array {
    static $cache = [];
    $cacheKey = (int)($user['id'] ?? 0) . '|' . (string)($user['role'] ?? '');
    if (isset($cache[$cacheKey])) return $cache[$cacheKey];

    $out  = array_fill_keys(REPORT_SCOPE_LEVELS, []);
    $role = (string)($user['role'] ?? '');

    try {
        if ($role === 'superadmin') {
            $out['region']      = $pdo->query("SELECT id,name FROM regions ORDER BY name")->fetchAll();
            $out['division']    = $pdo->query("SELECT id,region_id AS parent_id,name FROM divisions ORDER BY name")->fetchAll();
            $out['station']     = $pdo->query("SELECT s.id,s.division_id AS parent_id,s.name FROM stations s JOIN divisions d ON d.id=s.division_id ORDER BY s.name")->fetchAll();
            $out['directorate'] = $pdo->query("SELECT id,name FROM directorates WHERE active=1 ORDER BY name")->fetchAll();
            $out['unit']        = $pdo->query("SELECT u.id,u.directorate_id AS parent_id,u.name,d.name AS directorate_name FROM units u JOIN directorates d ON d.id=u.directorate_id WHERE u.active=1 ORDER BY u.name")->fetchAll();
            return $cache[$cacheKey] = $out;
        }

        $rid   = (int)($user['region_id'] ?? 0);
        $did   = (int)($user['division_id'] ?? 0);
        $sid   = (int)($user['station_id'] ?? 0);
        $dirId = (int)($user['directorate_id'] ?? 0);
        $untId = (int)($user['unit_id'] ?? 0);

        // Signal in-charges can be attached geographically or functionally.
        if ($role === 'signal_incharge') {
            if ($rid > 0)        $role = 'regional_commander';
            elseif ($untId > 0)  $role = 'unit_commander';
            elseif ($dirId > 0)  $role = 'directorate_commander';
        }

        if ($role === 'regional_commander' && $rid > 0) {
            $s = $pdo->prepare("SELECT id,name FROM regions WHERE id=?"); $s->execute([$rid]); $out['region'] = $s->fetchAll();
            $s = $pdo->prepare("SELECT id,region_id AS parent_id,name FROM divisions WHERE region_id=? ORDER BY name"); $s->execute([$rid]); $out['division'] = $s->fetchAll();
            $s = $pdo->prepare("SELECT s.id,s.division_id AS parent_id,s.name FROM stations s JOIN divisions d ON d.id=s.division_id WHERE d.region_id=? ORDER BY s.name"); $s->execute([$rid]); $out['station'] = $s->fetchAll();
        } elseif ($role === 'division_commander' && $did > 0) {
            $s = $pdo->prepare("SELECT id,region_id AS parent_id,name FROM divisions WHERE id=?"); $s->execute([$did]); $out['division'] = $s->fetchAll();
            $s = $pdo->prepare("SELECT id,division_id AS parent_id,name FROM stations WHERE division_id=? ORDER BY name"); $s->execute([$did]); $out['station'] = $s->fetchAll();
        } elseif ($role === 'station_commander' && $sid > 0) {
            $s = $pdo->prepare("SELECT id,division_id AS parent_id,name FROM stations WHERE id=?"); $s->execute([$sid]); $out['station'] = $s->fetchAll();
        } elseif ($role === 'directorate_commander' && $dirId > 0) {
            $s = $pdo->prepare("SELECT id,name FROM directorates WHERE id=?"); $s->execute([$dirId]); $out['directorate'] = $s->fetchAll();
            $s = $pdo->prepare("SELECT u.id,u.directorate_id AS parent_id,u.name,d.name AS directorate_name FROM units u JOIN directorates d ON d.id=u.directorate_id WHERE u.directorate_id=? AND u.active=1 ORDER BY u.name"); $s->execute([$dirId]); $out['unit'] = $s->fetchAll();
        } elseif ($role === 'unit_commander' && $untId > 0) {
            $s = $pdo->prepare("SELECT u.id,u.directorate_id AS parent_id,u.name,d.name AS directorate_name FROM units u JOIN directorates d ON d.id=u.directorate_id WHERE u.id=?"); $s->execute([$untId]); $out['unit'] = $s->fetchAll();
        }

        // Functional options that actually have personnel inside the user's
        // normal scope (e.g. a region commander can report on a directorate
        // operating within their region).
        [$scopeW, $scopeP] = scope_where($user, 'e');
        $dirStmt = $pdo->prepare("SELECT DISTINCT d.id,d.name FROM employees e JOIN directorates d ON d.name=e.directorate WHERE e.active=1 AND $scopeW ORDER BY d.name");
        $dirStmt->execute($scopeP);
        $unitStmt = $pdo->prepare("SELECT DISTINCT u.id,u.directorate_id AS parent_id,u.name,d.name AS directorate_name FROM employees e JOIN directorates d ON d.name=e.directorate JOIN units u ON u.directorate_id=d.id AND u.name=e.unit WHERE e.active=1 AND $scopeW ORDER BY u.name");
        $unitStmt->execute($scopeP);

        $merge = function(array $rows, string $level) use (&$out): void {
            $byId = [];
            foreach ($out[$level] as $r) $byId[(int)$r['id']] = $r;
            foreach ($rows as $r) {
                if (!isset($byId[(int)$r['id']])) $byId[(int)$r['id']] = $r;
            }
            $out[$level] = array_values($byId);
            usort($out[$level], fn($a, $b) => strcasecmp((string)$a['name'], (string)$b['name']));
        };
        $merge($dirStmt->fetchAll(), 'directorate');
        $merge($unitStmt->fetchAll(), 'unit');
    } catch (\Throwable $e) {
        // Return whatever could be loaded.
    }
    return $cache[$cacheKey] = $out;
}

/** True when the selected entity is one of the user's permitted scopes. */
function report_scope_allowed(PDO $pdo, array $user, string $level, int $id): bool {
    if (!in_array($level, REPORT_SCOPE_LEVELS, true) || $id <= 0) return false;
    $opts = report_scope_options($pdo, $user);
    foreach ($opts[$level] ?? [] as $o) {
        if ((int)$o['id'] === $id) return true;
    }
    return false;
}

/** Display label for a selected report scope. */
function report_scope_label(string $level, ?array $entity = null): string {
    $base = REPORT_SCOPE_LABELS[$level] ?? ucfirst($level);
    return $entity && !empty($entity['name']) ? $base . ' — ' . $entity['name'] : $base;
}

/** Reconstructs the selected scope stored on an existing report row. */
function report_selection_from_row(array $report): array {
    $level = (string)($report['scope_level'] ?? '');
    if (!in_array($level, REPORT_SCOPE_LEVELS, true)) return [null, null];
    $id = match($level) {
        'region'      => (int)($report['region_id'] ?? 0),
        'division'    => (int)($report['division_id'] ?? 0),
        'station'     => (int)($report['station_id'] ?? 0),
        'directorate' => (int)($report['directorate_id'] ?? 0),
        'unit'        => (int)($report['unit_id'] ?? 0),
        default       => 0,
    };
    return $id > 0 ? [$level, $id] : [null, null];
}

/**
 * Returns aggregate stats for the user's scope, grouped by the level below theirs.
 * Optionally restricted to one selected entity (region/division/station/directorate/unit).
 * superadmin => group by region (or the breakdown of the selected entity)
 * regional_commander => group by division
 * division_commander => group by station
 * station_commander/post_commander/officer => group by post
 */
function hierarchy_summary(PDO $pdo, string $date, array $user, ?string $scopeLevel = null, ?int $scopeId = null): array {
    [$scopeWhere, $scopeParams] = scope_where($user, 'e');

    $filterSql    = '';
    $filterParams = [];
    $groupLevel   = null;

    if ($scopeLevel !== null && $scopeId !== null) {
        $filter = report_scope_filter_sql($pdo, $scopeLevel, $scopeId);
        if ($filter === null) return [];
        $filterSql    = $filter['sql'];
        $filterParams = $filter['params'];
        $groupLevel   = $filter['group_level'];
    }

    if ($groupLevel === null) {
        $groupLevel = match($user['role']) {
            'superadmin'         => 'region',
            'regional_commander' => 'division',
            'division_commander' => 'station',
            'directorate_commander' => 'directorate',
            'unit_commander'     => 'unit',
            default              => 'post',
        };
    }

    [$joinClause, $groupCol, $groupName] = report_group_sql($groupLevel);

    $where = "e.active=1 AND {$scopeWhere}";
    if ($filterSql !== '') $where .= " AND {$filterSql}";

    $sqlFinal = "
        SELECT {$groupCol} AS unit_id, {$groupName} AS unit_name, '{$groupLevel}' AS unit_level,
               COUNT(e.id) AS total,
               SUM(CASE WHEN e.gender='M' THEN 1 ELSE 0 END) AS male,
               SUM(CASE WHEN e.gender='F' THEN 1 ELSE 0 END) AS female,
               SUM(CASE WHEN ds.status='present'      THEN 1 ELSE 0 END) AS present,
               SUM(CASE WHEN ds.status='awol'         THEN 1 ELSE 0 END) AS awol,
               SUM(CASE WHEN ds.status='leave'        THEN 1 ELSE 0 END) AS on_leave,
               SUM(CASE WHEN ds.status='sick'         THEN 1 ELSE 0 END) AS sick,
               SUM(CASE WHEN ds.status='wounded'      THEN 1 ELSE 0 END) AS wounded,
               SUM(CASE WHEN ds.status='suspended'    THEN 1 ELSE 0 END) AS suspended,
               SUM(CASE WHEN ds.status='disciplinary' THEN 1 ELSE 0 END) AS disciplinary,
               SUM(CASE WHEN ds.status='on_duty'      THEN 1 ELSE 0 END) AS on_duty,
               SUM(CASE WHEN ds.status='on_course'    THEN 1 ELSE 0 END) AS on_course,
               SUM(CASE WHEN ds.status='deserted'     THEN 1 ELSE 0 END) AS deserted,
               SUM(CASE WHEN ds.status='special_assignment' THEN 1 ELSE 0 END) AS special_assignment,
               SUM(CASE WHEN ds.status='undeployed'   THEN 1 ELSE 0 END) AS undeployed,
               SUM(CASE WHEN ds.status='death'        THEN 1 ELSE 0 END) AS death,
               SUM(CASE WHEN ds.status='retired'      THEN 1 ELSE 0 END) AS retired,
               SUM(CASE WHEN ds.status='missing'      THEN 1 ELSE 0 END) AS missing
        FROM employees e
        {$joinClause}
        LEFT JOIN daily_status ds ON ds.employee_id=e.id AND ds.date=?
        WHERE {$where}
        GROUP BY unit_id
        ORDER BY unit_name
    ";
    $stmt = $pdo->prepare($sqlFinal);
    $stmt->execute(array_merge([$date], $scopeParams, $filterParams));
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        foreach (['total','male','female','present','awol','on_leave','sick','wounded','suspended','disciplinary','on_duty','on_course','deserted','special_assignment','undeployed','death','retired','missing'] as $k) {
            $r[$k] = (int)($r[$k] ?? 0);
        }
        $r['unrecorded'] = $r['total'] - ($r['present']+$r['awol']+$r['on_leave']+$r['sick']+$r['wounded']+$r['suspended']+$r['disciplinary']+$r['on_duty']+$r['on_course']+$r['deserted']+$r['special_assignment']+$r['undeployed']+$r['death']+$r['retired']+$r['missing']);
    }
    return $rows;
}

function build_hierarchy_joins(string $upTo): string {
    $joins = "LEFT JOIN posts     pt ON pt.id=e.post_id
              LEFT JOIN stations  st ON st.id=e.station_id
              LEFT JOIN divisions dv ON dv.id=e.division_id
              LEFT JOIN regions   rg ON rg.id=e.region_id";
    return match($upTo) {
        'region'   => "LEFT JOIN regions   regions ON regions.id=e.region_id",
        'division' => "LEFT JOIN regions rg ON rg.id=e.region_id LEFT JOIN divisions divisions ON divisions.id=e.division_id",
        'station'  => "LEFT JOIN divisions dv ON dv.id=e.division_id LEFT JOIN stations stations ON stations.id=e.station_id",
        default    => "LEFT JOIN stations st ON st.id=e.station_id LEFT JOIN posts posts ON posts.id=e.post_id",
    };
}

function sum_totals(array $rows): array {
    $t = ['total'=>0,'male'=>0,'female'=>0,'present'=>0,'awol'=>0,'on_leave'=>0,'sick'=>0,'wounded'=>0,'suspended'=>0,'disciplinary'=>0,'on_duty'=>0,'on_course'=>0,'deserted'=>0,'special_assignment'=>0,'undeployed'=>0,'death'=>0,'retired'=>0,'missing'=>0,'unrecorded'=>0];
    foreach ($rows as $r) foreach ($t as $k=>$_) $t[$k] += ($r[$k] ?? 0);
    return $t;
}

/**
 * Personnel still available for duty. Officers under disciplinary action remain
 * part of the working strength; suspended/deserted/AWOL/leave/sick/wounded and
 * personnel recorded as death, retired or missing do not.
 */
function working_strength(array $row): int {
    return (int)($row['present'] ?? 0)
         + (int)($row['on_duty'] ?? 0)
         + (int)($row['on_course'] ?? 0)
         + (int)($row['special_assignment'] ?? 0)
         + (int)($row['disciplinary'] ?? 0);
}

function flash(string $key, ?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['_flash'][$key] = $msg; return null; }
    $val = $_SESSION['_flash'][$key] ?? null;
    if (isset($_SESSION['_flash'][$key])) unset($_SESSION['_flash'][$key]);
    return $val;
}

/** Returns list of unit options for filter dropdowns based on user scope */
function scope_units(PDO $pdo, array $user): array {
    return match($user['role']) {
        'superadmin'         => $pdo->query("SELECT id, name, 'region' AS level FROM regions ORDER BY name")->fetchAll(),
        'regional_commander' => $pdo->prepare("SELECT id, name, 'division' AS level FROM divisions WHERE region_id=? ORDER BY name")->execute([$user['region_id']]) ? $pdo->query("SELECT id, name, 'division' AS level FROM divisions WHERE region_id={$user['region_id']} ORDER BY name")->fetchAll() : [],
        'division_commander' => $pdo->query("SELECT id, name, 'station' AS level FROM stations WHERE division_id={$user['division_id']} ORDER BY name")->fetchAll(),
        default              => $pdo->query("SELECT id, name, 'post' AS level FROM posts WHERE station_id={$user['station_id']} ORDER BY name")->fetchAll(),
    };
}

/* ═══ Auto status engine ═══════════════════════════════════════════
 * Derives a personnel's daily status from dated records that cover the
 * given date: approved leave (day count), on-course (duration),
 * suspension/disciplinary cases, special assignments and undeployments.
 * Manual daily-status entries are never overwritten — only rows that
 * are missing or were previously auto-set are refreshed.               */

const AUTO_STATUS_PRIORITY = ['disciplinary','suspended','on_course','special_assignment','leave','undeployed'];

/** Strict YYYY-MM-DD validation — guards interpolated date literals. */
function valid_date(string $d): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    [$y,$m,$day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}

/**
 * Computes the effective auto-derived status for every active employee in scope.
 * @return array employee_id => status|null  (null when no record covers the date)
 */
function derive_auto_statuses(PDO $pdo, string $date, array $scopeEmployees): array {
    if (!$scopeEmployees || !valid_date($date)) return [];
    $ids = array_map('intval', array_column($scopeEmployees, 'id'));
    $in  = implode(',', $ids);

    // Approved leave covering the date (status picked from approved requests only)
    $leave = [];
    foreach ($pdo->query("SELECT employee_id FROM leave_requests WHERE status='approved' AND '$date' BETWEEN start_date AND end_date AND employee_id IN ($in)") as $r) {
        $leave[(int)$r['employee_id']] = true;
    }
    $course = [];
    foreach ($pdo->query("SELECT employee_id FROM on_courses WHERE status='ongoing' AND '$date' BETWEEN start_date AND end_date AND employee_id IN ($in)") as $r) {
        $course[(int)$r['employee_id']] = true;
    }
    $susp = []; $disc = [];
    foreach ($pdo->query("SELECT employee_id, case_type FROM discipline_cases WHERE status='open' AND '$date' BETWEEN start_date AND COALESCE(end_date,'9999-12-31') AND employee_id IN ($in)") as $r) {
        if ($r['case_type']==='disciplinary') $disc[(int)$r['employee_id']] = true; else $susp[(int)$r['employee_id']] = true;
    }
    $spAsg = [];
    foreach ($pdo->query("SELECT employee_id FROM special_assignments WHERE status='active' AND '$date' BETWEEN start_date AND COALESCE(end_date,'9999-12-31') AND employee_id IN ($in)") as $r) {
        $spAsg[(int)$r['employee_id']] = true;
    }
    $undep = [];
    foreach ($pdo->query("SELECT employee_id FROM undeployments WHERE status='active' AND '$date' BETWEEN start_date AND COALESCE(end_date,'9999-12-31') AND employee_id IN ($in)") as $r) {
        $undep[(int)$r['employee_id']] = true;
    }

    $out = [];
    foreach ($ids as $id) {
        foreach (AUTO_STATUS_PRIORITY as $st) {
            $hit = match($st) {
                'disciplinary'       => isset($disc[$id]),
                'suspended'          => isset($susp[$id]),
                'on_course'          => isset($course[$id]),
                'special_assignment' => isset($spAsg[$id]),
                'leave'              => isset($leave[$id]),
                'undeployed'         => isset($undep[$id]),
                default              => false,
            };
            if ($hit) { $out[$id] = $st; continue 2; }
        }
        $out[$id] = null;
    }
    return $out;
}

/**
 * Runs the auto engine for a date within the user's scope: writes derived
 * statuses into daily_status (flagged auto_status=1), removes stale auto rows.
 * @return int number of rows written/cleared
 */
function run_auto_status(PDO $pdo, string $date, array $user): int {
    [$scopeW, $scopeP] = scope_where($user, 'e');
    $stmt = $pdo->prepare("SELECT e.id FROM employees e WHERE e.active=1 AND $scopeW");
    $stmt->execute($scopeP);
    $emps = $stmt->fetchAll();
    if (!$emps) return 0;

    $derived = derive_auto_statuses($pdo, $date, $emps);

    // Existing rows for this date
    $existing = [];
    foreach ($pdo->query("SELECT id, employee_id, status, auto_status, recorded_by FROM daily_status WHERE date='$date'") as $r) {
        $existing[(int)$r['employee_id']] = $r;
    }

    $upsert = $pdo->prepare("INSERT INTO daily_status (employee_id,`date`,status,auto_status,recorded_by)
                             VALUES (:eid,:d,:st,1,NULL)
                             ON DUPLICATE KEY UPDATE status=VALUES(status), auto_status=1");
    $clear  = $pdo->prepare("DELETE FROM daily_status WHERE employee_id=? AND date=? AND auto_status=1");
    $n = 0;
    foreach ($derived as $eid => $st) {
        $cur = $existing[$eid] ?? null;
        // Manual entries win. Rows with a recorder were edited by a user even
        // if an older version of the page left auto_status=1 behind.
        if ($cur && (!(int)$cur['auto_status'] || $cur['recorded_by'] !== null)) continue;
        if ($cur && (string)$cur['status'] === (string)$st) continue; // already correct
        if ($st === null) { $clear->execute([$eid, $date]); $n++; }
        else { $upsert->execute([':eid'=>$eid, ':d'=>$date, ':st'=>$st]); $n++; }
    }
    return $n;
}

/* ═══ Leave balances & adjustments ══════════════════════════════════ */

/** Days between two inclusive dates. */
function leave_days_between(string $start, string $end): int {
    $s = strtotime($start); $e = strtotime($end);
    if ($s === false || $e === false || $e < $s) return 0;
    return (int)floor(($e - $s) / 86400) + 1;
}

/**
 * Leave ledger for one or all employees (current year by default).
 * Returns [employee_id => ['entitlement'=>n,'adjust'=>n,'taken'=>n,'pending'=>n,'remaining'=>n]]
 */
function leave_balances(PDO $pdo, array $employeeIds, ?string $year = null): array {
    $year  = $year ?? date('Y');
    $yStart = $year.'-01-01';
    $yEnd   = $year.'-12-31';

    $out = [];
    foreach ($employeeIds as $id) {
        $out[(int)$id] = ['entitlement'=>0,'adjust'=>0,'taken'=>0,'pending'=>0,'remaining'=>0];
    }
    if (!$out) return $out;

    $in = implode(',', array_map('intval', array_keys($out)));

    foreach ($pdo->query("SELECT id, annual_leave_days FROM employees WHERE id IN ($in)") as $r) {
        $out[(int)$r['id']]['entitlement'] = (int)($r['annual_leave_days'] ?? 30);
    }
    foreach ($pdo->query("SELECT employee_id, SUM(days) d FROM leave_adjustments WHERE employee_id IN ($in) GROUP BY employee_id") as $r) {
        $out[(int)$r['employee_id']]['adjust'] = (int)$r['d'];
    }
    // Taken: approved leaves overlapping the year — count days falling inside the year
    foreach ($pdo->query("SELECT employee_id, start_date, end_date FROM leave_requests WHERE status='approved' AND employee_id IN ($in) AND start_date <= '$yEnd' AND end_date >= '$yStart'") as $r) {
        $from = max($r['start_date'], $yStart);
        $to   = min($r['end_date'], $yEnd);
        $out[(int)$r['employee_id']]['taken'] += leave_days_between($from, $to);
    }
    foreach ($pdo->query("SELECT employee_id, start_date, end_date FROM leave_requests WHERE status='pending' AND employee_id IN ($in) AND start_date <= '$yEnd' AND end_date >= '$yStart'") as $r) {
        $from = max($r['start_date'], $yStart);
        $to   = min($r['end_date'], $yEnd);
        $out[(int)$r['employee_id']]['pending'] += leave_days_between($from, $to);
    }
    foreach ($out as &$b) {
        $b['remaining'] = $b['entitlement'] + $b['adjust'] - $b['taken'];
    }
    return $out;
}

/** Approved leave that covers today (a leave currently running). */
function running_leave_for(PDO $pdo, int $employeeId, ?string $onDate = null): ?array {
    if ($employeeId <= 0) return null;
    $onDate = $onDate ?: date('Y-m-d');
    if (!valid_date($onDate)) return null;
    $st = $pdo->prepare("SELECT * FROM leave_requests
                         WHERE employee_id=? AND status='approved'
                           AND start_date<=? AND end_date>=?
                         ORDER BY end_date DESC, id DESC LIMIT 1");
    $st->execute([$employeeId, $onDate, $onDate]);
    return $st->fetch() ?: null;
}

/** Any pending leave request for an employee (blocks duplicate submissions). */
function pending_leave_for(PDO $pdo, int $employeeId, ?int $excludeId = null): ?array {
    if ($employeeId <= 0) return null;
    $sql = "SELECT * FROM leave_requests WHERE employee_id=? AND status='pending'";
    $params = [$employeeId];
    if ($excludeId) { $sql .= " AND id<>?"; $params[] = $excludeId; }
    $sql .= " ORDER BY submitted_at DESC, id DESC LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetch() ?: null;
}

/**
 * Existing pending/approved leave overlapping a proposed period.
 * Approved requests are preferred so the caller can offer an extension.
 */
function find_conflicting_leave(PDO $pdo, int $employeeId, string $start, string $end, ?int $excludeId = null): ?array {
    if ($employeeId <= 0 || !valid_date($start) || !valid_date($end) || $end < $start) return null;
    $sql = "SELECT * FROM leave_requests
            WHERE employee_id=? AND status IN ('pending','approved')
              AND start_date<=? AND end_date>=?";
    $params = [$employeeId, $end, $start];
    if ($excludeId) { $sql .= " AND id<>?"; $params[] = $excludeId; }
    $sql .= " ORDER BY CASE status WHEN 'approved' THEN 0 ELSE 1 END, end_date DESC, id DESC LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetch() ?: null;
}

/**
 * Configurable leave types (seeded in migration v13). Falls back gracefully
 * if the registry is unavailable.
 */
function leave_types_list(?PDO $pdo = null, bool $activeOnly = true): array {
    $pdo = $pdo ?: db();
    try {
        $sql = "SELECT * FROM leave_types" . ($activeOnly ? " WHERE active = 1" : "") . " ORDER BY name";
        return $pdo->query($sql)->fetchAll();
    } catch (\Throwable $e) {
        return [];
    }
}

/** Minimum role (name) required to approve a given leave type. */
function leave_type_min_role(string $leaveType, ?PDO $pdo = null): string {
    $pdo = $pdo ?: db();
    try {
        $st = $pdo->prepare("SELECT min_role FROM leave_types WHERE LOWER(name) = ? LIMIT 1");
        $st->execute([strtolower(trim($leaveType))]);
        $r = $st->fetchColumn();
        if ($r && isset(ROLE_RANKS[$r])) return (string)$r;
    } catch (\Throwable $e) {
        // fall through to defaults
    }
    return strtolower(trim($leaveType)) === 'study' ? 'regional_commander' : 'station_commander';
}

/**
 * Whether a user role is allowed to approve a leave request of the given type.
 * The required rank is configurable per leave type (settings); Study leave
 * defaults to regional commander and above, all others to station commander.
 */
function can_approve_leave(array $user, string $leaveType = 'Annual'): bool {
    return role_rank($user['role']) >= role_rank(leave_type_min_role($leaveType));
}

/* ═══ Hierarchical report workflow ═════════════════════════════════════
 * Reports flow: post → station → division → region → HQ.
 * Every report awaiting action at a level shows the reviewer two choices:
 * "Continue & forward" (+ optional comments) or "Revert for correction".
 * HQ (superadmin) can approve or revert. The Super Admin may switch the
 * whole force to direct submission (report_submission_mode = 'direct'),
 * in which case every generated report jumps straight to HQ.
 *
 * current_level stores the level currently reviewing: post|station|division|region|hq.
 * A reverted report returns to current_level = scope_level (its originator).
 */

const REPORT_LEVELS = ['post' => 0, 'station' => 1, 'division' => 2, 'region' => 3, 'hq' => 4];
const REPORT_LEVEL_LABELS = [
    'post' => 'Post', 'station' => 'Station', 'division' => 'Division',
    'region' => 'Region', 'hq' => 'HQ / Headquarters',
];

/** Next (higher) level in the chain. */
function report_level_next(string $lvl): string {
    $map = ['post' => 'station', 'station' => 'division', 'division' => 'region', 'region' => 'hq', 'hq' => 'hq'];
    return $map[$lvl] ?? 'hq';
}

/** The reporting scope a given role generates (post/station/division/region/directorate/unit/hq). */
function report_scope_for_user(array $user): string {
    return match($user['role']) {
        'superadmin'             => 'hq',
        'regional_commander'     => 'region',
        'division_commander'     => 'division',
        'directorate_commander'  => 'directorate',
        'unit_commander'         => 'unit',
        'station_commander'      => 'station',
        default                  => 'post',
    };
}

/** The role that reviews reports sitting at a given level. */
function report_review_role(string $lvl): string {
    return match($lvl) {
        'station'  => 'station_commander',
        'division' => 'division_commander',
        'region'   => 'regional_commander',
        'hq'       => 'superadmin',
        default    => '',
    };
}

/** The command level the acting user manages (for "is this report mine to act on?"). */
function report_level_for_user(array $user): string {
    return match($user['role']) {
        'superadmin'         => 'hq',
        'regional_commander' => 'region',
        'division_commander' => 'division',
        'station_commander'  => 'station',
        'post_commander'     => 'post',
        default              => '',
    };
}

/** True if the current user is allowed to take action on a given report row. */
function can_act_on_report(array $user, array $report): bool {
    $level = report_level_for_user($user);
    if (!$level || ($report['current_level'] ?? '') !== $level) return false;
    return match($level) {
        'hq'       => true,
        'region'   => (int)($report['region_id']  ?? 0)  === (int)$user['region_id'],
        'division' => (int)($report['division_id'] ?? 0) === (int)$user['division_id'],
        'station'  => (int)($report['station_id']  ?? 0) === (int)$user['station_id'],
        'post'     => (int)($report['post_id']     ?? 0) === (int)$user['post_id'],
        default    => false,
    };
}

/** Compact label for a report's origin unit (from its scope_level). */
function report_unit_label(PDO $pdo, array $r): string {
    $scope = $r['scope_level'] ?? 'post';
    if ($scope === 'force' || $scope === 'hq') return 'Force (HQ)';
    if ($scope === 'directorate' || $scope === 'unit') {
        $id  = (int)($r[$scope . '_id'] ?? 0);
        if (!$id) return '—';
        $tbl = $scope === 'directorate' ? 'directorates' : 'units';
        $name = $pdo->query("SELECT name FROM {$tbl} WHERE id={$id}")->fetchColumn();
        return $name ?: '—';
    }
    $col = ['region' => 'rg', 'division' => 'dv', 'station' => 'st', 'post' => 'pt'][$scope] ?? 'pt';
    $tbl = ['rg' => 'regions', 'dv' => 'divisions', 'st' => 'stations', 'pt' => 'posts'][$col];
    $id  = (int)($r[$scope . '_id'] ?? 0);
    if (!$id) return '—';
    $name = $pdo->query("SELECT name FROM {$tbl} WHERE id={$id}")->fetchColumn();
    return $name ?: '—';
}

/** Notifies every user account that reviews a given level for this report's scope. */
function notify_report_level(PDO $pdo, string $level, array $report, string $title, string $msg, array $opts = []): void {
    require_once __DIR__ . '/notifications.php';
    $role = report_review_role($level);
    if (!$role) return;
    $sql = "SELECT id, full_name FROM users WHERE role='{$role}'";
    switch ($level) {
        case 'station':  $sql .= " AND station_id="  . (int)$report['station_id'];  break;
        case 'division': $sql .= " AND division_id=" . (int)$report['division_id']; break;
        case 'region':   $sql .= " AND region_id="   . (int)$report['region_id'];   break;
        case 'post':     $sql .= " AND post_id="     . (int)$report['post_id'];     break;
    }
    foreach ($pdo->query($sql)->fetchAll() as $u) {
        notify($title, $msg, 'user', array_merge($opts, ['target_user_id' => (int)$u['id']]));
    }
}

/* ═══ Leave countdown ═════════════════════════════════════════════════
 * Counts down the days remaining on an approved leave towards 0 and
 * notifies commanders once an officer's approved leave is about to end
 * or has already expired (checked once per request).                  */

/**
 * Remaining days (0 = end/expired) for an approved leave request today.
 * Before the leave starts the full issued days are shown.
 */
function leave_countdown(array $req): int {
    $today = date('Y-m-d');
    if ($today < $req['start_date']) return leave_days_between($req['start_date'], $req['end_date']);
    if ($today > $req['end_date'])   return 0;
    return leave_days_between($today, $req['end_date']);
}

/**
 * One-shot notifications for approved leave ending within 5 days (or already over).
 * Marks expiry_notified=1 so commanders are alerted exactly once per request.
 */
function run_leave_countdown_notifications(PDO $pdo): void {
    require_once __DIR__ . '/notifications.php';
    $today = date('Y-m-d');
    $soon  = date('Y-m-d', strtotime('+5 days'));
    $rows = $pdo->query("SELECT lr.*, e.service_no, e.rank, e.full_name, e.region_id, e.division_id, e.station_id, e.post_id
                        FROM leave_requests lr JOIN employees e ON e.id=lr.employee_id
                        WHERE lr.status='approved' AND lr.expiry_notified=0
                          AND lr.end_date <= '{$soon}'")
        ->fetchAll();
    foreach ($rows as $r) {
        $empLabel = personnel_label($r);
        $days = leave_countdown($r);
        $expired = $today > $r['end_date'];
        $verb = $expired ? 'has EXPIRED' : ($days <= 2 ? 'ends in '.$days.' day'.($days === 1 ? '' : 's') : 'will end in '.$days.' days');
        $msg = $empLabel.' — approved '.$r['leave_type'].' leave '.$verb." (was due {$r['end_date']}).";
        // Commanders chain above the officer's post
        $chain = $pdo->prepare("SELECT id, full_name, role FROM users WHERE role=? AND station_id=?");
        $chain->execute(['station_commander', (int)$r['station_id']]);
        foreach ($chain->fetchAll() as $c) notify('Leave expiring — '.$empLabel, $msg, 'user', ['target_user_id'=>(int)$c['id'], 'kind'=>'leave', 'link'=>'/leave-requests.php']);
        $chain = $pdo->prepare("SELECT id, full_name, role FROM users WHERE role=? AND division_id=?");
        $chain->execute(['division_commander', (int)$r['division_id']]);
        foreach ($chain->fetchAll() as $c) notify('Leave expiring — '.$empLabel, $msg, 'user', ['target_user_id'=>(int)$c['id'], 'kind'=>'leave', 'link'=>'/leave-requests.php']);
        $chain = $pdo->prepare("SELECT id, full_name, role FROM users WHERE role=? AND region_id=?");
        $chain->execute(['regional_commander', (int)$r['region_id']]);
        foreach ($chain->fetchAll() as $c) notify('Leave expiring — '.$empLabel, $msg, 'user', ['target_user_id'=>(int)$c['id'], 'kind'=>'leave', 'link'=>'/leave-requests.php']);
        notify_superadmins('Leave expiring — '.$empLabel, $msg, ['kind'=>'leave', 'link'=>'/leave-requests.php']);
        $pdo->prepare("UPDATE leave_requests SET expiry_notified=1 WHERE id=?")->execute([(int)$r['id']]);
    }
}
