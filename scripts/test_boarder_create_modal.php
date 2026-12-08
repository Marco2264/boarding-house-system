<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if (($argv[1] ?? '')==='create') {
    session_id($argv[2]);
    $_SERVER['REQUEST_METHOD']='POST'; $_SERVER['HTTP_ACCEPT']='application/json';
    $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);
    require __DIR__.'/../boarders/form.php';
    exit;
}
require __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/boarder_catalogs.php';
$user=$boarder=0; $messages=[];
function createModalCheck(bool $ok,string $label): void { global $messages; if(!$ok) throw new RuntimeException($label); $messages[]='PASS: '.$label; }
try {
    $suffix=bin2hex(random_bytes(5));
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['Renter create test','create_modal_'.$suffix]);
    $user=(int)$pdo->lastInsertId(); $_SESSION['user']=['id'=>$user,'role'=>'admin'];
    $token=csrfToken(); $session=session_id(); session_write_close();
    $barangays=addressChoices('barangays','097302000');
    $request=['csrf_token'=>$token,'first_name'=>'Modal'.$suffix,'last_name'=>'Test','middle_initial'=>'M','birthday'=>'2000-01-01','province_code'=>'097300000','city_code'=>'097302000','barangay_code'=>$barangays[0]['code'],'address_line'=>'Test street','boarder_type'=>'working','occupation'=>'Teacher','contact_number'=>'09123456789','email'=>'','father_first_name'=>'Test','father_last_name'=>'Parent'];
    $send=static function(array $request) use($session): array {
        $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' create '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($request)));
        return json_decode((string)shell_exec($command),true,512,JSON_THROW_ON_ERROR);
    };
    $invalid=$request; $invalid['contact_number']='123';
    $response=$send($invalid);
    createModalCheck(!($response['success'] ?? true),'Invalid contact number stays in modal with validation error');
    $response=$send($request);
    $saved=dbOne($pdo,'SELECT * FROM boarders WHERE first_name=?',[$request['first_name']]);
    $boarder=(int)($saved['id'] ?? 0);
    createModalCheck(($response['success'] ?? false) && $boarder>0,'Modal creates a renter through the existing validated save flow');
    createModalCheck(str_contains($response['redirect'],'/boarders/view.php?id='.$boarder),'Successful creation opens the new profile');
    createModalCheck($saved['occupation']==='Teacher' && $saved['barangay_code']===$request['barangay_code'] && str_contains($saved['permanent_address'],'Test street'),'Occupation and Philippine address selections are saved');
    createModalCheck($saved['father_first_name']==='Test' && $saved['father_last_name']==='Parent','Optional parent information is preserved');
    createModalCheck(!dbOne($pdo,'SELECT id FROM room_assignments WHERE boarder_id=?',[$boarder]) && !dbOne($pdo,'SELECT id FROM payments WHERE boarder_id=?',[$boarder]),'New profile is unassigned and has no premature bills');
} finally {
    if($boarder) dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$boarder]);
    if($user) { dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$user]); dbRun($pdo,'DELETE FROM users WHERE id=?',[$user]); }
    if(session_status()!==PHP_SESSION_ACTIVE) session_start();
    session_destroy();
}
echo implode(PHP_EOL,$messages),PHP_EOL;
