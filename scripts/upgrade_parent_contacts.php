<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
foreach (['boarders','bookings'] as $table) foreach (['father_contact_number','mother_contact_number'] as $column) {
    if (!$pdo->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'")->fetch()) $pdo->exec("ALTER TABLE {$table} ADD {$column} VARCHAR(30) NULL");
}
echo "Optional parent contact numbers are ready.\n";
