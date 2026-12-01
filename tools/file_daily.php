<?php
declare(strict_types=1);
/**
 * Daily File Management task runner. Intended for cron, e.g.:
 *   0 6 * * * /usr/bin/php /path/to/HRAS/tools/file_daily.php
 */
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/file/bootstrap.php';

fm_init_schema();
$created = fm_run_alert_scan();
fm_notify_alerts();
fm_audit('Daily alert scan completed', 'system', 0, '', 'Created ' . $created . ' new alert(s)');
echo date('Y-m-d H:i:s') . " — alert scan complete; {$created} new alert(s) created.\n";
