<?php
declare(strict_types=1);

/** Show which database HRAS is using and whether offline writes are waiting. */
require_once dirname(__DIR__) . '/includes/db.php';

$pdo = db();
$status = db_status();

echo 'Mode:        ' . $status['mode'] . PHP_EOL;
echo 'Driver:      ' . $status['driver'] . PHP_EOL;
echo 'SQLite file: ' . $status['sqlite_path'] . PHP_EOL;
echo 'Pending:     ' . $status['pending'] . ' offline write(s)' . PHP_EOL;
echo 'Failed:      ' . $status['failed'] . ' write(s) need attention' . PHP_EOL;

if (db_is_sqlite($pdo)) {
    echo PHP_EOL . 'MySQL is unavailable. Changes are stored locally and will sync on the'
        . ' next successful MySQL connection.' . PHP_EOL;
}
