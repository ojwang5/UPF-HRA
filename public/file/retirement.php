<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/file/bootstrap.php';

/** Legacy URL: the registry is now named Pension. Keep old bookmarks working. */
fm_require_access();
header('Location: /file/pension.php');
exit;
