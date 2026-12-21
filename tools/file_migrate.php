<?php
declare(strict_types=1);
/**
 * File Management schema migration CLI.
 *   php tools/file_migrate.php           install / upgrade (idempotent)
 *   php tools/file_migrate.php --status  show installed tables and version
 *   php tools/file_migrate.php --rollback  remove only fm_* tables (destructive)
 */
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/file/auth.php';

$command = $argv[1] ?? 'install';
$pdo = db();
$fmTableNames = static function (PDO $pdo): array {
    $sql = db_is_sqlite($pdo)
        ? "SELECT name FROM sqlite_master WHERE type='table' AND substr(name,1,3)='fm_' ORDER BY name"
        : "SHOW TABLES LIKE 'fm\\_%'";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
};

if ($command === '--status') {
    $tables = $fmTableNames($pdo);
    $v = $pdo->query("SELECT MAX(version) FROM schema_migrations")->fetchColumn();
    echo "File Management schema version: " . FM_SCHEMA_VERSION . "\n";
    echo "Installed schema version:      " . ($v === false || $v === null ? 'none' : $v) . "\n";
    echo "Module tables:                 " . count($tables) . "\n";
    foreach ($tables as $t) echo "  - $t\n";
    exit(0);
}

if ($command === '--rollback') {
    fwrite(STDERR, "WARNING: This deletes all File Management tables and records.\n");
    fwrite(STDERR, "HRAS users, employees and all other HR data are untouched.\n");
    fwrite(STDERR, "Type ROLLBACK to confirm: ");
    $answer = trim((string)fgets(STDIN));
    if ($answer !== 'ROLLBACK') {
        fwrite(STDERR, "Rollback cancelled.\n");
        exit(1);
    }
    fm_drop_tables($pdo);
    echo "File Management tables removed.\n";
    exit(0);
}

if ($command !== 'install') {
    fwrite(STDERR, "Unknown option: {$command}\n");
    exit(1);
}

fm_init_schema($pdo);
$tables = $fmTableNames($pdo);
echo "File Management schema installed/verified at version " . FM_SCHEMA_VERSION . ".\n";
echo count($tables) . " module tables present.\n";
echo "No sample files, personnel or accounts were created.\n";
