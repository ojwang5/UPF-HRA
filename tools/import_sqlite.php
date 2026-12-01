<?php
declare(strict_types=1);
/**
 * One-time import of the legacy SQLite database (data/mdd.sqlite) into the
 * configured MySQL/MariaDB database.
 *
 * Usage (from the project root):
 *   php tools/import_sqlite.php            # refuses if MySQL already has data
 *   php tools/import_sqlite.php --force    # import anyway (INSERT IGNORE)
 *
 * The MySQL database itself must already exist (e.g. CREATE DATABASE hras;).
 * All tables are created by the application schema; this script only copies
 * rows. Use a fresh database unless you know what --force does.
 */
require_once __DIR__ . '/../includes/db.php';

function fail(string $message): never {
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function say(string $message): void {
    echo $message . PHP_EOL;
}

$sqliteFile = BASE_PATH . '/data/mdd.sqlite';
if (!is_file($sqliteFile)) {
    fail("Legacy database not found at {$sqliteFile}. Nothing to import — just open the app to create a fresh MySQL database.");
}
if (!extension_loaded('pdo_sqlite')) {
    fail('The pdo_sqlite PHP extension is required to read the old database. Enable it in php.ini temporarily, then retry.');
}

$force = in_array('--force', $argv ?? [], true);

try {
    $mysql = db_connect();
    $sqlite = new PDO('sqlite:' . $sqliteFile);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    fail('Could not connect: ' . $e->getMessage()
        . ' — check DB_HOST/DB_NAME/DB_USER/DB_PASS in includes/config.php (or config.local.php).');
}

// Create the final schema without seeding demo data — real data is coming.
init_schema($mysql, false);

// Refuse to silently mix a legacy import into an existing populated database.
if (!$force) {
    foreach (['regions', 'users', 'employees'] as $check) {
        $n = (int)$mysql->query("SELECT COUNT(*) FROM `{$check}`")->fetchColumn();
        if ($n > 0) {
            fail("The MySQL database already has {$n} row(s) in `{$check}`. Use a fresh database or pass --force.");
        }
    }
}

/** @return array<string,bool> map of column name => nullable */
function mysql_columns(PDO $pdo, string $table): array {
    $st = $pdo->prepare("SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $st->execute([$table]);
    $out = [];
    foreach ($st->fetchAll() as $row) {
        $out[$row['COLUMN_NAME']] = ($row['IS_NULLABLE'] === 'YES');
    }
    return $out;
}

/** Convert SQLite TEXT timestamps (date('c')) into MySQL DATETIME values. */
function normalize_value(string $table, string $column, bool $nullable, mixed $value): mixed {
    // The v22 guard requires a non-blank intake; legacy NULL/blank values
    // become a harmless marker so the trigger accepts the row.
    if ($table === 'on_courses' && $column === 'intake'
        && ($value === null || trim((string)$value) === '')) {
        return 'Legacy';
    }

    if ($value === null) return null;

    $isTimestamp = str_ends_with($column, '_at')
        || in_array($column, ['read_at','deleted_at','sent_at','attempted_at','created_at'], true);

    if ($isTimestamp) {
        $s = trim((string)$value);
        if ($s === '') return $nullable ? null : date('Y-m-d H:i:s');
        $ts = strtotime($s);
        return $ts === false ? ($nullable ? null : date('Y-m-d H:i:s')) : date('Y-m-d H:i:s', $ts);
    }

    // Course statuses were renamed by the old v21 migration; repeat the mapping
    // for databases imported from an older snapshot.
    if ($table === 'on_courses' && $column === 'status') {
        return match ((string)$value) {
            'active'    => 'ongoing',
            'withdrawn' => 'halted',
            default     => $value,
        };
    }
    return $value;
}

// Parent tables first is tidier; FK checks are disabled during the copy anyway.
$tables = [
    'regions','divisions','stations','posts','directorates','units','users','employees',
    'daily_status','reports','report_actions','leave_requests','leave_types','leave_extensions',
    'leave_adjustments','leave_sms_log','transfers','special_assignments','on_courses',
    'discipline_cases','undeployments','courses','training_schools','notifications',
    'notification_reads','notification_deletions','communications','comm_messages',
    'comm_attachments','comm_reads','activity_log','settings','assistant_messages','login_attempts',
];

$mysql->exec('SET FOREIGN_KEY_CHECKS = 0');
$total = 0;

try {
    foreach ($tables as $table) {
        $hasTable = (int)$sqlite->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=" . $sqlite->quote($table)
        )->fetchColumn();
        if (!$hasTable) {
            say("  - {$table}: not present in SQLite, skipped");
            continue;
        }

        $mysqlCols  = mysql_columns($mysql, $table);
        $sqliteCols = array_column($sqlite->query("PRAGMA table_info(\"{$table}\")")->fetchAll(), 'name');
        $columns    = array_values(array_intersect($sqliteCols, array_keys($mysqlCols)));
        if (!$columns) {
            say("  - {$table}: no matching columns, skipped");
            continue;
        }

        $quoted = array_map(fn(string $c): string => '`' . str_replace('`', '', $c) . '`', $columns);
        $insert = $mysql->prepare(sprintf(
            'INSERT IGNORE INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', $quoted),
            implode(', ', array_fill(0, count($columns), '?'))
        ));

        $count = 0;
        foreach ($sqlite->query("SELECT * FROM \"{$table}\"") as $row) {
            $values = [];
            foreach ($columns as $col) {
                $values[] = normalize_value($table, $col, $mysqlCols[$col], $row[$col] ?? null);
            }
            $insert->execute($values);
            $count++;
        }
        $total += $count;
        say("  - {$table}: {$count} row(s)");
    }

    // Seed demo data only if the old database did not contain any hierarchy.
    if ((int)$mysql->query("SELECT COUNT(*) FROM regions")->fetchColumn() === 0) {
        say('  - seeding demo data (old database was empty)');
        seed_data($mysql);
    }

    // The legacy SQLite DB contains a few orphans; remove them so MySQL's
    // foreign keys can be switched back on cleanly.
    $fks = $mysql->query("
        SELECT TABLE_NAME AS child, COLUMN_NAME AS col,
               REFERENCED_TABLE_NAME AS parent, REFERENCED_COLUMN_NAME AS pcol
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
    ")->fetchAll();
    foreach ($fks as $fk) {
        $child  = '`' . str_replace('`', '', (string)$fk['child']) . '`';
        $parent = '`' . str_replace('`', '', (string)$fk['parent']) . '`';
        $col    = '`' . str_replace('`', '', (string)$fk['col']) . '`';
        $pcol   = '`' . str_replace('`', '', (string)$fk['pcol']) . '`';
        $mysql->exec("DELETE {$child} FROM {$child} LEFT JOIN {$parent} p ON {$child}.{$col} = p.{$pcol}
                      WHERE {$child}.{$col} IS NOT NULL AND p.{$pcol} IS NULL");
    }

    $mysql->exec('SET FOREIGN_KEY_CHECKS = 1');
    migrate($mysql);
    ensure_triggers($mysql);
} catch (\Throwable $e) {
    $mysql->exec('SET FOREIGN_KEY_CHECKS = 1');
    fail('Import failed (transaction-free copy — you may want to drop and recreate the database): ' . $e->getMessage());
}

say("Done — {$total} row(s) imported into MySQL database `" . DB_NAME . '`.');
