<?php
if(PHP_SAPI!=='cli')exit;
if(($argv[1]??'')==='create') {
 session_id($argv[2]);$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ACCEPT']='application/json';
 $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);require __DIR__.'/../admin/users/create.php';exit;
}
ob_start();require __DIR__.'/../includes/app.php';$tag='modal_'.bin2hex(random_bytes(5));$admin=0;$new=0;
function userModalCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try {
 dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['Modal test admin',$tag.'_admin']);$admin=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$admin];$token=csrfToken();$session=session_id();session_write_close();
 $_GET=['q'=>$tag];$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/admin/users/index.php';
 ob_start();require __DIR__.'/../admin/users/index.php';$html=ob_get_clean();
 userModalCheck(str_contains($html,'id="create-user-dialog"') && str_contains($html,'data-open-create-user') && str_contains($html,'data-create-user-form'),'Create action and modal render on Users & Staff');
 $send=static function(array $data)use($session):array {return json_decode((string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' create '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($data)))),true,512,JSON_THROW_ON_ERROR);};
 $request=['csrf_token'=>$token,'name'=>'Modal test staff','username'=>$tag.'_staff','email'=>'','role'=>'staff','status'=>'active','password'=>'test-pass-123','confirm_password'=>'different-pass'];
 $invalid=$send($request);userModalCheck(!($invalid['success']??true) && str_contains($invalid['error'],'match'),'Validation errors return JSON for SweetAlert');
 $request['confirm_password']=$request['password'];$result=$send($request);
 $created=dbOne($pdo,'SELECT * FROM users WHERE username=?',[$request['username']]);$new=(int)($created['id']??0);
 userModalCheck(($result['success']??false) && $new>0 && password_verify($request['password'],$created['password']),'Modal submission creates an account with a hashed password');
 $duplicate=$send($request);userModalCheck(!($duplicate['success']??true) && (int)dbOne($pdo,'SELECT COUNT(*) AS n FROM users WHERE username=?',[$request['username']])['n']===1,'Duplicate submission is rejected without creating another user');
} finally {
 if($admin)dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$admin]);
 if($new)dbRun($pdo,'DELETE FROM users WHERE id=?',[$new]);
 if($admin)dbRun($pdo,'DELETE FROM users WHERE id=?',[$admin]);
 if(session_status()!==PHP_SESSION_ACTIVE)session_start();session_destroy();
}
ob_end_flush();
