<?php
if(PHP_SAPI!=='cli')exit;
if(($argv[1]??'')==='save'){
 session_id($argv[2]);$_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/boarding-house-system/account/profile.php';
 $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);require __DIR__.'/../account/profile.php';exit;
}
ob_start();require __DIR__.'/../includes/app.php';$id=0;$tag='profile_'.bin2hex(random_bytes(5));
function profileCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try{
 dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,?,'staff','active')",['Profile test',$tag,password_hash('current-pass-123',PASSWORD_DEFAULT)]);$id=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$id];$token=csrfToken();$session=session_id();session_write_close();
 $_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/account/profile.php';
 ob_start();require __DIR__.'/../account/profile.php';$html=ob_get_clean();
 profileCheck(str_contains($html,'Edit Profile</a>') && !str_contains($html,'name="role"') && !str_contains($html,'name="status"'),'Staff can open their profile without permission controls');
 $send=static function(array $payload)use($session):string{return (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' save '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($payload))));};
 $request=['csrf_token'=>$token,'name'=>'Updated test','username'=>$tag,'email'=>'','role'=>'admin','status'=>'inactive','id'=>1,'password'=>'','confirm_password'=>''];
 $send($request);$row=dbOne($pdo,'SELECT * FROM users WHERE id=?',[$id]);
 profileCheck($row['name']==='Updated test' && $row['role']==='staff' && $row['status']==='active','Profile updates only the signed-in account and cannot change role or status');
 $request['password']=$request['confirm_password']='changed-pass-456';$request['current_password']='incorrect';$send($request);
 profileCheck(password_verify('current-pass-123',dbOne($pdo,'SELECT password FROM users WHERE id=?',[$id])['password']),'Incorrect current password blocks a password change');
 $request['current_password']='current-pass-123';$send($request);
 profileCheck(password_verify('changed-pass-456',dbOne($pdo,'SELECT password FROM users WHERE id=?',[$id])['password']),'Correct current password allows a new hashed password');
}finally{
 if($id){dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$id]);dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);}
 if(session_status()!==PHP_SESSION_ACTIVE)session_start();session_destroy();
}
ob_end_flush();
