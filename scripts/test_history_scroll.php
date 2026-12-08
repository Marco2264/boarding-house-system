<?php
if(PHP_SAPI!=='cli') exit;
if(($argv[1]??'')==='render') {
 session_id($argv[2]);require __DIR__.'/../includes/app.php';
 $_GET=['q'=>$argv[3],'before'=>$argv[4] ?? ''];$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=APP_BASE.'/admin/audits/index.php';
 require __DIR__.'/../admin/audits/index.php';exit;
}
ob_start();require __DIR__.'/../includes/app.php';$user=0;$events=[];$tag='scroll_'.bin2hex(random_bytes(5));
function scrollCheck(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
try {
 dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['History scroll test',$tag]);$user=(int)$pdo->lastInsertId();$_SESSION['user']=['id'=>$user];$session=session_id();session_write_close();
 for($n=0;$n<55;$n++) { audit($pdo,'boarder',999999,'receipt_recorded',['name'=>$tag]);$events[]=(int)$pdo->lastInsertId(); }
 $cursor='';$seen=[];$sizes=[];
 do {
  $html=(string)shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' render '.escapeshellarg($session).' '.escapeshellarg($tag).' '.escapeshellarg($cursor));
  preg_match_all('/data-history-entry="(\d+)"/',$html,$ids);$sizes[]=count($ids[1]);$seen=array_merge($seen,array_map('intval',$ids[1]));
  scrollCheck(!str_contains($html,'aria-label="History pages"'),'Batch has no pagination controls');
  preg_match('/data-history-next="([^"]*)"/',$html,$match);$query=parse_url(html_entity_decode($match[1]??''),PHP_URL_QUERY);$params=[];parse_str($query??'',$params);$cursor=$params['before']??'';
  if(count($sizes)>4)throw new RuntimeException('Cursor did not finish.');
 } while($cursor!=='');
 scrollCheck($sizes===[25,25,5],'History loads in bounded scroll batches');
 scrollCheck(count($seen)===55 && count(array_unique($seen))===55,'No skipped or duplicated entries when timestamps match');
 $expected=array_reverse($events);scrollCheck($seen===$expected,'Scroll batches preserve newest-first ordering');
} finally {
 foreach($events as $id)dbRun($pdo,'DELETE FROM audit_logs WHERE id=?',[$id]);
 if($user)dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]);
 if(session_status()!==PHP_SESSION_ACTIVE)session_start();session_destroy();
}
ob_end_flush();
