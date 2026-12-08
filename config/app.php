<?php
// Local XAMPP defaults. Change APP_BASE if the project folder is renamed.
require_once __DIR__.'/runtime.php';
$hosting = appRuntimeConfig();
$base=$hosting['APP_BASE'] ?? getenv('APP_BASE');
define('APP_BASE', $base===false ? '/boarding-house-system' : rtrim((string)$base,'/'));
date_default_timezone_set('Asia/Manila');
// Client gives at least two weeks' grace; these are documented initial defaults.
define('DEFAULT_DUE_DAY', 5);
define('DEFAULT_GRACE_DAYS', 14);
