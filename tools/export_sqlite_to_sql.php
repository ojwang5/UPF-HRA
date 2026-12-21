<?php
declare(strict_types=1);
/**
 * Convert the legacy SQLite database into a MySQL/MariaDB SQL dump.
 *
 * Usage (from the project root):
 *   php tools/export_sqlite_to_sql.php
 *
 * Produces data/mdd.sql, which can be imported into an empty `hras` database
 * with phpMyAdmin (Import tab) or:
 *   mysql -u root hras < data/mdd.sql
 *
 * The dump contains the final MySQL schema, all legacy rows (with timestamps
 * normalized to DATETIME), the schema version, and the intake guard triggers.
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
$outFile    = BASE_PATH . '/data/mdd.sql';

if (!is_file($sqliteFile)) {
    fail("Legacy database not found at {$sqliteFile}. A fresh MySQL install does not need this tool.");
}
if (!extension_loaded('pdo_sqlite')) {
    fail('The pdo_sqlite PHP extension is required to read the old database. Enable it temporarily in php.ini.');
}

try {
    $sqlite = new PDO('sqlite:' . $sqliteFile);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    fail('Could not open SQLite database: ' . $e->getMessage());
}

/** MySQL-safe literal. Quoted numbers are fine too, so everything is a string. */
function sql_literal(mixed $value): string {
    if ($value === null) return 'NULL';
    if (is_int($value)) return (string)$value;
    if (is_float($value)) return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    $s = (string)$value;
    $s = str_replace(
        ["\\", "\0", "\n", "\r", "\x1a", "'"],
        ["\\\\", "\\0", "\\n", "\\r", "\\Z", "''"],
        $s
    );
    return "'{$s}'";
}

/** Convert SQLite TEXT timestamps (date('c')) into MySQL DATETIME values. */
function normalize_value(string $table, string $column, mixed $value): mixed {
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
        if ($s === '') return date('Y-m-d H:i:s');
        $ts = strtotime($s);
        return $ts === false ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', $ts);
    }

    if ($table === 'on_courses' && $column === 'status') {
        return match ((string)$value) {
            'active'    => 'ongoing',
            'withdrawn' => 'halted',
            default     => $value,
        };
    }
    return $value;
}

/**
 * Read the canonical column list for each table from the MySQL DDL, so a
 * legacy column that no longer exists is never emitted into the dump.
 *
 * @return array<string,string[]>
 */
function schema_columns(): array {
    $out = [];
    foreach (schema_statements() as $sql) {
        if (!preg_match('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s*\(/i', $sql, $m)) {
            continue;
        }
        $table = $m[1];
        $open  = strpos($sql, '(');
        $close = strrpos($sql, ')');
        $body  = substr($sql, $open + 1, $close - $open - 1);

        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|CONSTRAINT|CHECK|FOREIGN)\b/i', $line)) {
                continue;
            }
            if (preg_match('/^`?([A-Za-z_][A-Za-z0-9_]*)`?\s+/', $line, $c)) {
                $out[$table][] = $c[1];
            }
        }
    }
    return $out;
}

$schemaCols = schema_columns();

$tables = [
    'regions','divisions','stations','posts','directorates','units','users','employees',
    'daily_status','reports','report_actions','leave_requests','leave_types','leave_extensions',
    'leave_adjustments','leave_sms_log','transfers','special_assignments','on_courses',
    'discipline_cases','undeployments','courses','training_schools',
    'course_records','course_record_units','training_school_staff','course_record_management','notifications',
    'notification_reads','notification_deletions','communications','comm_messages',
    'comm_attachments','comm_reads','activity_log','settings','assistant_messages','login_attempts',
];

$hasTable = static function (string $table) use ($sqlite): bool {
    return (int)$sqlite->query(
        "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=" . $sqlite->quote($table)
    )->fetchColumn() > 0;
};

// Known orphans in the legacy DB violate MySQL foreign keys; drop them.
$employeeIds = $hasTable('employees')
    ? array_fill_keys($sqlite->query('SELECT id FROM employees')->fetchAll(PDO::FETCH_COLUMN), true) : [];
$reportIds = $hasTable('reports')
    ? array_fill_keys($sqlite->query('SELECT id FROM reports')->fetchAll(PDO::FETCH_COLUMN), true) : [];

$lines = [];
$lines[] = '-- HRAS legacy data dump generated from data/mdd.sqlite';
$lines[] = '-- This dump creates and selects the `hras` database, so it can be imported';
$lines[] = '-- directly in phpMyAdmin without selecting a database first.';
$lines[] = '-- Generated: ' . date('Y-m-d H:i:s');
$lines[] = '';
$lines[] = 'CREATE DATABASE IF NOT EXISTS `hras` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;';
$lines[] = 'USE `hras`;';
$lines[] = '';
$lines[] = 'SET NAMES utf8mb4;';
$lines[] = "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';";
$lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
$lines[] = '';
// Remove old triggers before loading data so a re-import into an existing
// database cannot be blocked by the v22 intake guard.
$lines[] = 'DROP TRIGGER IF EXISTS trg_on_courses_intake_insert;';
$lines[] = 'DROP TRIGGER IF EXISTS trg_on_courses_intake_update;';
$lines[] = '';

foreach (schema_statements() as $sql) {
    $lines[] = rtrim($sql) . ';';
    $lines[] = '';
}

$total = 0;
foreach ($tables as $table) {
    if (!$hasTable($table)) {
        say("  - {$table}: not present in SQLite, skipped");
        continue;
    }
    if (!isset($schemaCols[$table])) {
        say("  - {$table}: no MySQL schema, skipped");
        continue;
    }

    $sqliteCols = array_column($sqlite->query("PRAGMA table_info(\"{$table}\")")->fetchAll(), 'name');
    $columns    = array_values(array_intersect($sqliteCols, $schemaCols[$table]));
    if (!$columns) {
        say("  - {$table}: no matching columns, skipped");
        continue;
    }

    $quotedCols = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $columns));
    $rows = [];
    $count = 0;

    foreach ($sqlite->query("SELECT * FROM \"{$table}\"") as $row) {
        if ($table === 'daily_status' && !isset($employeeIds[$row['employee_id'] ?? null])) continue;
        if ($table === 'report_actions' && !isset($reportIds[$row['report_id'] ?? null])) continue;

        $values = [];
        foreach ($columns as $col) {
            $values[] = sql_literal(normalize_value($table, $col, $row[$col] ?? null));
        }
        $rows[] = '(' . implode(', ', $values) . ')';
        $count++;
    }

    if ($rows) {
        $lines[] = '-- ' . $table . ': ' . $count . ' row(s)';
        foreach ($rows as $rowSql) {
            $lines[] = "INSERT IGNORE INTO `{$table}` ({$quotedCols}) VALUES {$rowSql};";
        }
        $lines[] = '';
    }
    $total += $count;
    say("  - {$table}: {$count} row(s)");
}

// Normalise any pre-existing legacy row that was loaded by an older dump.
$lines[] = "UPDATE `on_courses` SET `intake` = 'Legacy' WHERE `intake` IS NULL OR CHAR_LENGTH(TRIM(`intake`)) = 0;";
$lines[] = '';
$lines[] = 'INSERT IGNORE INTO `schema_migrations` (`version`) VALUES (' . HRAS_SCHEMA_VERSION . ');';
$lines[] = '';
$lines[] = 'DELIMITER //';
$lines[] = 'CREATE TRIGGER trg_on_courses_intake_insert BEFORE INSERT ON on_courses';
$lines[] = 'FOR EACH ROW BEGIN';
$lines[] = "    IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN";
$lines[] = "        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';";
$lines[] = '    END IF;';
$lines[] = 'END//';
$lines[] = 'CREATE TRIGGER trg_on_courses_intake_update BEFORE UPDATE ON on_courses';
$lines[] = 'FOR EACH ROW BEGIN';
$lines[] = "    IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN";
$lines[] = "        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';";
$lines[] = '    END IF;';
$lines[] = 'END//';
$lines[] = 'DELIMITER ;';
$lines[] = '';
$lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
$lines[] = '';

if (file_put_contents($outFile, implode("\n", $lines)) === false) {
    fail("Could not write {$outFile}");
}

say("Done — {$total} row(s) written to {$outFile}");
