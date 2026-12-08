<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
foreach(['location_lat','location_lng'] as $name)if(!$pdo->query("SHOW COLUMNS FROM system_settings LIKE '$name'")->fetch())$pdo->exec("ALTER TABLE system_settings ADD $name DECIMAL(10,7) NULL");
echo "Property map pin settings ready.\n";
