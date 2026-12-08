<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config/database.php';
$columns=[
 'location_address'=>"VARCHAR(255) NOT NULL DEFAULT 'BCC, Baliwasan, Zamboanga City'",
 'location_city'=>"VARCHAR(100) NOT NULL DEFAULT 'Zamboanga'",
 'location_map_url'=>"VARCHAR(1000) NOT NULL DEFAULT ''",
 'font_pair'=>"VARCHAR(30) NOT NULL DEFAULT 'warm'",
 'color_scheme'=>"VARCHAR(30) NOT NULL DEFAULT 'earth'",
 'theme_background'=>"CHAR(7) NOT NULL DEFAULT '#FBF9F4'",
 'theme_surface'=>"CHAR(7) NOT NULL DEFAULT '#FFFDFB'",
 'theme_text'=>"CHAR(7) NOT NULL DEFAULT '#2C2520'",
 'theme_accent'=>"CHAR(7) NOT NULL DEFAULT '#D97457'"
];
foreach($columns as $name=>$type)if(!$pdo->query("SHOW COLUMNS FROM system_settings LIKE '$name'")->fetch())$pdo->exec("ALTER TABLE system_settings ADD $name $type");
echo "Location, fonts and color configuration ready.\n";
