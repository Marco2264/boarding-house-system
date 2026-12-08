<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../includes/app.php';ob_start();
function appearanceCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function appearanceReject(callable $work,string $label):void {try{$work();}catch(RuntimeException $error){appearanceCheck(true,$label);return;}throw new LogicException($label);}
$before=systemSettings($pdo);$pdo->beginTransaction();
try {
    $_SESSION['user']=['role'=>'staff'];appearanceReject(fn()=>saveSystemSettings($pdo,['system_name'=>'No access'],[]),'Staff cannot change system appearance or location');
    foreach(systemColorSchemes() as $key=>$palette) {
        $choice=appearanceInput(['color_scheme'=>$key],$before);
        appearanceCheck($choice['theme_background']===strtoupper($palette['background']) && colorContrast($choice['theme_text'],$choice['theme_surface'])>=4.5,'Palette validates and remains readable: '.$palette['label']);
    }
    foreach(systemFontPairs() as $key=>$font) {
        $choice=appearanceInput(['font_pair'=>$key],$before);
        appearanceCheck($choice['font_pair']===$key && str_contains(systemAppearanceCss($choice),$font['heading']),'Font pairing validates and emits its heading font: '.$font['label']);
    }
    $valid=appearanceInput(['location_address'=>'Test <Place> & Street','location_city'=>'Test City','font_pair'=>'boutique','color_scheme'=>'blue','location_map_url'=>'https://maps.app.goo.gl/example'],$before);
    appearanceCheck($valid['theme_accent']==='#2563EB' && $valid['font_pair']==='boutique','Preset selection uses the approved palette and font pairing');
    $custom=appearanceInput(['color_scheme'=>'earth','theme_background'=>'#F8F8F8','theme_surface'=>'#FFFFFF','theme_text'=>'#222222','theme_accent'=>'#123456'],$before);
    appearanceCheck($custom['color_scheme']==='custom' && $custom['theme_accent']==='#123456','Edited custom colors are retained even when a browser misses the preset change event');
    $white=appearanceInput(['color_scheme'=>'custom','theme_background'=>'#FFFFFF','theme_surface'=>'#FFFFFF','theme_text'=>'#362A3C','theme_accent'=>'#D97457'],$before);
    appearanceCheck($white['theme_background']==='#FFFFFF' && $white['theme_surface']==='#FFFFFF','Pure-white background and surface colors are accepted unchanged');
    $whiteCss=systemAppearanceCss($white);
    appearanceCheck(str_contains($whiteCss,'--theme-background:#FFFFFF') && str_contains($whiteCss,'--theme-surface:#FFFFFF'),'Pure-white choices are emitted unchanged to the browser');
    appearanceReject(fn()=>appearanceInput(['font_pair'=>'bad-font'],$before),'Unknown font values are rejected');
    appearanceReject(fn()=>appearanceInput(['location_map_url'=>'javascript:alert(1)'],$before),'Script URLs are rejected');
    appearanceReject(fn()=>appearanceInput(['location_map_url'=>'https://example.com/maps'],$before),'Non-map links are rejected');
    appearanceReject(fn()=>appearanceInput(['color_scheme'=>'custom','theme_accent'=>'red;}body{display:none}'],$before),'CSS injection is rejected');
    appearanceReject(fn()=>appearanceInput(['color_scheme'=>'custom','theme_text'=>'#FFFFFF','theme_background'=>'#FFFFFF','theme_surface'=>'#FFFFFF'],$before),'Unreadable custom text colors are rejected');
    $pin=appearanceInput(['location_lat'=>'6.9214','location_lng'=>'122.0790'],$before);
    appearanceCheck($pin['location_lat']==='6.9214000' && $pin['location_lng']==='122.0790000','Property pin coordinates are normalized and preserved');
    appearanceCheck($pin['location_map_url']==='https://www.google.com/maps?q=6.9214000,122.0790000','The Maps link is generated from the pin without a manual URL field');
    appearanceCheck(appearanceInput(['location_lat'=>'0','location_lng'=>'0'],$before)['location_lat']==='0.0000000','Zero coordinates are treated as valid');
    appearanceReject(fn()=>appearanceInput(['location_lat'=>'91','location_lng'=>'122'],$before),'Latitude outside the valid range is rejected');
    appearanceReject(fn()=>appearanceInput(['location_lat'=>'6','location_lng'=>'181'],$before),'Longitude outside the valid range is rejected');
    appearanceReject(fn()=>appearanceInput(['location_lat'=>'6','location_lng'=>''],$before),'Incomplete coordinate pairs are rejected');
    dbRun($pdo,'UPDATE system_settings SET '.implode(',',array_map(fn($key)=>$key.'=?',array_keys($valid))).' WHERE id=1',array_values($valid));systemSettings($pdo,true);
    $css=systemAppearanceCss();appearanceCheck(str_contains($css,'--theme-accent:#2563EB') && str_contains($css,'DM Serif Display'),'Saved appearance generates the selected colors and fonts');
    $_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/landing.php';$_GET=[];
    ob_start();require __DIR__.'/../landing.php';$html=ob_get_clean();
    appearanceCheck(str_contains($html,e('Test <Place> & Street')) && str_contains($html,'Test City'),'Public landing page uses and escapes the saved location');
    appearanceCheck(!str_contains($html,'vibe-availability') && !str_contains($html,'<iframe') && !str_contains($html,'Before you reserve'),'Availability widget, embedded map, and FAQ section are removed');
    $tag=bin2hex(random_bytes(5));dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES ('Appearance test',?,'unused','admin','active')",['appearance_'.$tag]);$_SESSION['user']=['id'=>(int)$pdo->lastInsertId(),'role'=>'admin'];
    $_SERVER['SCRIPT_NAME']=APP_BASE.'/admin/configuration/index.php';
    ob_start();require __DIR__.'/../admin/configuration/index.php';$html=ob_get_clean();
    foreach(['name="location_address"','configuration-appearance-layout','configuration-skeleton','configuration-color-hex','name="font_pair"','name="color_scheme"','data-appearance-preview'] as $field)appearanceCheck(str_contains($html,$field),'Admin form renders '.$field);
    appearanceCheck(!str_contains($html,'name="location_map_url"') && !str_contains($html,'configuration-location-map') && !str_contains($html,'configuration-map.js'),'Location uses address and city fields without a map picker or manual Maps link');
}finally {if($pdo->inTransaction())$pdo->rollBack();systemSettings($pdo,true);}
appearanceCheck(systemSettings($pdo)===$before,'Live system settings remain unchanged after testing');
ob_end_flush();
