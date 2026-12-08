<?php
if(PHP_SAPI!=='cli')exit;
if(($argv[1]??'')==='request') {
 session_id($argv[2]);$_SERVER['REQUEST_METHOD']=$argv[3];$_SERVER['SCRIPT_NAME']='/boarding-house-system/auth/login.php';
 $_SERVER['REMOTE_ADDR']=$argv[5];
 $_POST=json_decode(base64_decode($argv[4]),true,512,JSON_THROW_ON_ERROR);ob_start();
 register_shutdown_function(static function(){
  $html=ob_get_clean();echo json_encode(['user_id'=>$_SESSION['user']['id']??null,'session'=>session_id(),'code'=>http_response_code(),'invalid'=>str_contains($html,'Invalid username or password.'),'first_attempt'=>str_contains($html,'Attempts 1/5.'),'login_layout'=>str_contains($html,'class="login-card"') && !str_contains($html,'class="public-navbar"'),'toggle'=>str_contains($html,'login-password-toggle')]);
 });
 require __DIR__.'/../auth/login.php';exit;
}
session_id('logintest'.bin2hex(random_bytes(10)));require __DIR__.'/../includes/app.php';ob_start();
$tag='login_'.bin2hex(random_bytes(5));$users=[];$sessions=[];
$testIp=inet_ntop(inet_pton('2001:db8:'.implode(':',str_split(bin2hex(random_bytes(6)),4)).'::1'));
function loginCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try {
 foreach(['active','inactive'] as $status){dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,?,'staff',?)",['Login test',$tag.'_'.$status,password_hash('login-pass-123',PASSWORD_DEFAULT),$status]);$users[$status]=(int)$pdo->lastInsertId();}
 $token=csrfToken();$session=session_id();$sessions[]=$session;session_write_close();
 $send=static function(string $method,array $payload)use($session,$testIp):array{return json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' request '.escapeshellarg($session).' '.$method.' '.escapeshellarg(base64_encode(json_encode($payload))).' '.escapeshellarg($testIp)),true,512,JSON_THROW_ON_ERROR);};
 $get=$send('GET',[]);loginCheck($get['login_layout'] && $get['toggle'],'Dedicated login layout and visibility icon render');
 $wrong=$send('POST',['csrf_token'=>$token,'username'=>$tag.'_active','password'=>'wrong']);loginCheck(!$wrong['user_id'] && $wrong['invalid'],'Wrong passwords are rejected with the inline error');
 loginCheck($wrong['first_attempt'],'The first failed sign-in shows Attempts 1/5');
 $inactive=$send('POST',['csrf_token'=>$token,'username'=>$tag.'_inactive','password'=>'login-pass-123']);loginCheck(!$inactive['user_id'] && $inactive['invalid'],'Inactive accounts cannot sign in');
 $csrf=$send('POST',['username'=>$tag.'_active','password'=>'login-pass-123']);loginCheck(!$csrf['user_id'] && $csrf['code']===400,'Requests without a valid CSRF token remain blocked');
 $valid=$send('POST',['csrf_token'=>$token,'username'=>$tag.'_active','password'=>'login-pass-123']);$sessions[]=$valid['session'];loginCheck((int)$valid['user_id']===$users['active'] && $valid['session']!==$session,'Valid sign-in authenticates and rotates the session');
}finally{
 if ($users) dbRun($pdo,'DELETE FROM audit_logs WHERE user_id IN (?,?)',[$users['active'],$users['inactive']]);
 dbRun($pdo,'DELETE FROM login_attempts WHERE ip_address=?',[$testIp]);
 dbRun($pdo,'DELETE FROM login_limits WHERE scope_key IN (?,?,?)',[$testIp,$tag.'_active',$tag.'_inactive']);
 foreach($users as $id)dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);
 foreach(array_unique($sessions) as $sessionId){if(session_status()===PHP_SESSION_ACTIVE)session_write_close();session_id($sessionId);session_start();session_destroy();}
}
ob_end_flush();
