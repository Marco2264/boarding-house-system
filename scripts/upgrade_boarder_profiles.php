<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
$columns = ['first_name'=>'VARCHAR(70)', 'middle_initial'=>'VARCHAR(1)', 'last_name'=>'VARCHAR(70)', 'birthday'=>'DATE', 'province_code'=>'VARCHAR(9)', 'province_name'=>'VARCHAR(100)', 'city_code'=>'VARCHAR(9)', 'city_name'=>'VARCHAR(100)', 'barangay_code'=>'VARCHAR(9)', 'barangay_name'=>'VARCHAR(150)', 'address_line'=>'VARCHAR(100)', 'occupation'=>'VARCHAR(200)', 'occupation_uri'=>'VARCHAR(120)'];
foreach ($columns as $name=>$type) {
    if (!$pdo->query("SHOW COLUMNS FROM boarders LIKE '{$name}'")->fetch()) $pdo->exec("ALTER TABLE boarders ADD {$name} {$type} NULL");
}
echo "Renter profile schema is ready. Existing profiles are preserved.\n";
