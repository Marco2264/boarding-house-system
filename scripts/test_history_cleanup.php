<?php
if(PHP_SAPI!=='cli') exit;
if(in_array($argv[1] ?? '',['cleanup','render'],true)) {
 session_id($argv[2]);
 if($argv[1]==='cleanup') {
  $_SERVER['REQUEST_METHOD']='POST';$_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);
  require __DIR__.'/../admin/audits/cleanup.php';exit;
 }
 require __DIR__.'/../includes/app.php';
 if(!empty($argv[4])) $_SESSION['user']=['id'=>(int)$argv[4]];
 $_GET=['q'=>$argv[3]];$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/admin/audits/index.php';
 require __DIR__.'/../admin/audits/index.php';exit;
}
ob_start();require __DIR__.'/../includes/app.php';
$tag='history_'.bin2hex(random_bytes(5));$users=[];$events=[];
function historyCheck(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try {
 foreach([1,2] as $n) {dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['History test '.$n,$tag.'_'.$n]);$users[]=(int)$pdo->lastInsertId();}
 $_SESSION['user']=['id'=>$users[0]];$token=csrfToken();$session=session_id();session_write_close();
 foreach([1,2] as $n) {audit($pdo,'boarder',999999,'receipt_recorded',['name'=>$tag.' '.$n]);$events[]=(int)$pdo->lastInsertId();}
 $worker=static function(string $mode,string $payload,string $other='')use($session):string {return (string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.$mode.' '.escapeshellarg($session).' '.escapeshellarg($payload).' '.escapeshellarg($other));};
 $before=$worker('render',$tag);
 historyCheck(str_contains($before,'data-history-entry="'.$events[0].'"') && str_contains($before,'history-day') && str_contains($before,'data-history-select-all'),'Date groups, checkboxes, and named entries render');
 $bad=json_decode($worker('cleanup',base64_encode(json_encode(['csrf_token'=>$token,'ids'=>['bad']]))),true,512,JSON_THROW_ON_ERROR);
 historyCheck(!($bad['success']??true),'Invalid selections are rejected');
 $payload=base64_encode(json_encode(['csrf_token'=>$token,'ids'=>$events]));
 $result=json_decode($worker('cleanup',$payload),true,512,JSON_THROW_ON_ERROR);
 historyCheck($result['success']??false,'Selected entries can be removed');
 $after=$worker('render',$tag);
 historyCheck(!str_contains($after,'data-history-entry="'.$events[0].'"') && str_contains($after,'No history found.'),'Removed entries disappear from the current user History and count');
 $other=$worker('render',$tag,(string)$users[1]);
 historyCheck(str_contains($other,'data-history-entry="'.$events[0].'"'),'Other users retain their own History');
 historyCheck((int)dbOne($pdo,'SELECT COUNT(*) AS n FROM audit_logs WHERE id IN (?,?)',$events)['n']===2,'Underlying system event records remain intact');
 $again=json_decode($worker('cleanup',$payload),true,512,JSON_THROW_ON_ERROR);
 historyCheck($again['success']??false,'Repeated cleanup is safe');
} finally {
 foreach($events as $id)dbRun($pdo,'DELETE FROM audit_logs WHERE id=?',[$id]);
 foreach($users as $id)dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);
 if(session_status()!==PHP_SESSION_ACTIVE)session_start();session_destroy();
}
ob_end_flush();
