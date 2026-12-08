<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../includes/app.php';
ob_start();$users=[];$files=[];$tag=bin2hex(random_bytes(5));
function configCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
function configFail(callable $work,string $label):void {try{$work();}catch(RuntimeException $e){configCheck(true,$label);return;}throw new RuntimeException($label);}
try {
 foreach(['admin','staff'] as $role){dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused',?,'active')",['Config test '.$role,'config_'.$tag.'_'.$role,$role]);$users[$role]=(int)$pdo->lastInsertId();}
 $_SESSION['user']=['id'=>$users['staff'],'role'=>'staff'];
 $before=systemSettings($pdo,true);
 configFail(fn()=>saveSystemSettings($pdo,['system_name'=>'Unauthorized change'],[]),'Staff cannot save configuration');
 configCheck(systemSettings($pdo,true)['system_name']===$before['system_name'],'Unauthorized change leaves settings untouched');
 $_SESSION['user']=['id'=>$users['admin'],'role'=>'admin'];
 configFail(fn()=>saveSystemSettings($pdo,['system_name'=>''],[]),'Blank system names are rejected');
 $png=tempnam(sys_get_temp_dir(),'brand');$files[]=$png;
 file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9WQAAAAASUVORK5CYII='));
 configCheck(brandingImageInfo($png)['extension']==='png','Actual PNG images are accepted');
 $invalid=tempnam(sys_get_temp_dir(),'brand');$files[]=$invalid;file_put_contents($invalid,'<?php echo "not an image";');
 configFail(fn()=>brandingImageInfo($invalid),'Non-image content is rejected');
 $large=tempnam(sys_get_temp_dir(),'brand');$files[]=$large;$handle=fopen($large,'wb');fseek($handle,5*1024*1024);fwrite($handle,'x');fclose($handle);
 configFail(fn()=>brandingImageInfo($large),'Uploads above 5 MB are rejected');
 // The preview changes are isolated in an uncommitted transaction.
 $pdo->beginTransaction();
 $name='Test & <Brand> '.$tag;$filename=str_repeat('a',32).'.png';
 dbRun($pdo,'UPDATE system_settings SET system_name=?,logo_filename=?,banner_filename=? WHERE id=1',[$name,$filename,$filename]);systemSettings($pdo,true);
 $_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/landing.php';$_GET=[];
 ob_start();require __DIR__.'/../landing.php';$landing=ob_get_clean();
 configCheck(str_contains($landing,e($name)) && !str_contains($landing,$name),'Configured name is escaped in public branding');
 configCheck(str_contains($landing,'/configuration/image.php?type=banner') && str_contains($landing,'system-brand-logo'),'Landing uses the configured logo and banner');
 $_SERVER['SCRIPT_NAME']=APP_BASE.'/admin/configuration/index.php';
 ob_start();require __DIR__.'/../admin/configuration/index.php';$page=ob_get_clean();
 configCheck(str_contains($page,'data-configuration-form') && str_contains($page,'name="banner"') && str_contains($page,'name="logo"'),'Admin configuration form renders with image previews and uploads');
 $pdo->rollBack();systemSettings($pdo,true);
 configCheck(systemSettings($pdo)['system_name']===$before['system_name'],'Preview checks preserve the live configuration');
}finally{
 if($pdo->inTransaction())$pdo->rollBack();
 foreach($files as $file)if(is_file($file))unlink($file);
 foreach($users as $id){dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$id]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);}
 session_destroy();
}
ob_end_flush();
