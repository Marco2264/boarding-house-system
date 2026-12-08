<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
$columns = ['first_name'=>'VARCHAR(70)','middle_initial'=>'VARCHAR(1)','last_name'=>'VARCHAR(70)','birthday'=>'DATE','province_code'=>'VARCHAR(9)','province_name'=>'VARCHAR(100)','city_code'=>'VARCHAR(9)','city_name'=>'VARCHAR(100)','barangay_code'=>'VARCHAR(9)','barangay_name'=>'VARCHAR(150)','address_line'=>'VARCHAR(100)','address'=>'VARCHAR(255)','boarder_type'=>"ENUM('student','working')",'occupation'=>'VARCHAR(200)','occupation_uri'=>'VARCHAR(120)','parents_name'=>'VARCHAR(200)','reason'=>'VARCHAR(1000)'];
if (!$pdo->query("SHOW COLUMNS FROM boarders LIKE 'email'")->fetch()) $pdo->exec('ALTER TABLE boarders ADD email VARCHAR(150) NULL');
foreach ($columns as $name=>$type) {
    if (!$pdo->query("SHOW COLUMNS FROM bookings LIKE '{$name}'")->fetch()) $pdo->exec("ALTER TABLE bookings ADD {$name} {$type} NULL");
}
echo "Renter email and reservation profile schema is ready.\n";
