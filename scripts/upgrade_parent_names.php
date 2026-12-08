<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
foreach (['boarders','bookings'] as $table) {
    foreach (['father','mother'] as $parent) foreach (['first_name'=>'VARCHAR(70)','middle_initial'=>'VARCHAR(1)','last_name'=>'VARCHAR(70)'] as $part=>$type) {
        $column = $parent.'_'.$part;
        if (!$pdo->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'")->fetch()) $pdo->exec("ALTER TABLE {$table} ADD {$column} {$type} NULL");
    }
}
$pdo->exec('ALTER TABLE boarders MODIFY parents_name VARCHAR(350) NULL');
$pdo->exec('ALTER TABLE bookings MODIFY parents_name VARCHAR(350) NULL');
echo "Separate optional parent names are ready.\n";
