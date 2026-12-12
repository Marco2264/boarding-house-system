<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
if (($argv[1] ?? '')==='receive') {
    session_id($argv[2]);
    $_SERVER['REQUEST_METHOD']='POST';
    $_SERVER['HTTP_ACCEPT']='application/json';
    $_POST=json_decode(base64_decode($argv[3]),true,512,JSON_THROW_ON_ERROR);
    require __DIR__.'/../payments/advance.php';
    exit;
}
require __DIR__.'/../includes/app.php';
$testUser=$testBoarder=$testRoom=0; $messages=[];
function nextDueCheck(bool $ok,string $label): void {
    global $messages;
    if (!$ok) throw new RuntimeException($label);
    $messages[]='PASS: '.$label;
}
function renderNextDue(PDO $pdo,int $boarder,string $tab='payment'): string {
    $_GET=['boarder_id'=>$boarder,'tab'=>$tab]+($tab==='payment' ? ['mode'=>'pay'] : []);
    ob_start(); require __DIR__.'/../payments/modal.php'; return ob_get_clean();
}
try {
    $suffix=bin2hex(random_bytes(5));
    dbRun($pdo,"INSERT INTO users(name,username,password,role,status) VALUES (?,?,'unused','admin','active')",['Next due test','next_due_'.$suffix]);
    $testUser=(int)$pdo->lastInsertId(); $_SESSION['user']=['id'=>$testUser];
    $token=csrfToken(); $session=session_id(); session_write_close();
    dbRun($pdo,"INSERT INTO boarders(full_name,permanent_address,boarder_type) VALUES (?,'Test address','student')",['Next due '.$suffix]);
    $testBoarder=(int)$pdo->lastInsertId();
    dbRun($pdo,'INSERT INTO rooms(room_name,capacity,monthly_price) VALUES (?,2,300)',['Next due '.$suffix]);
    $testRoom=(int)$pdo->lastInsertId();
    dbRun($pdo,"INSERT INTO room_assignments(room_id,boarder_id,assigned_at,monthly_rent,status) VALUES (?,?,?,300,'active')",[$testRoom,$testBoarder,date('Y-m-d')]);
    syncBoarderBilling($pdo,$testBoarder);
    $first=dbOne($pdo,'SELECT * FROM payments WHERE boarder_id=?',[$testBoarder]);
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,300,300,0,0,?,?)',[$first['id'],date('Y-m-d'),$testUser]);
    $cycle=advanceBillingCycle($pdo,$testBoarder);
    $html=renderNextDue($pdo,$testBoarder);
    nextDueCheck(str_contains($html,'name="next_due" value="1"') && str_contains($html,date('M j, Y',strtotime($cycle['due']))),'Paid renter gets a payment form for the next due date');
    nextDueCheck(str_contains($html,'placeholder="300.00"') && str_contains($html,'data-payment-advance="1"'),'Amount placeholder and advance confirmation metadata match the next bill');
    nextDueCheck(str_contains($html,'Pay in advance') && str_contains($html,'Billing period')
        && str_contains($html,'datetime="'.$cycle['start'].'"')
        && str_contains($html,'datetime="'.date('Y-m-d',strtotime($cycle['start'].' +29 days')).'"'),'Payment panel identifies advance rent and its coverage dates');
    nextDueCheck(str_contains(renderNextDue($pdo,$testBoarder,'bill'),'data-advance-toggle'),'Payment summary exposes the next payable bill');
    $request=['boarder_id'=>$testBoarder,'csrf_token'=>$token,'amount'=>'100','paid_on'=>date('Y-m-d'),'cycle_start'=>$cycle['start'],'next_due'=>'1'];
    $send=static function(array $request) use($session): array {
        $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' receive '.escapeshellarg($session).' '.escapeshellarg(base64_encode(json_encode($request)));
        return json_decode((string)shell_exec($command),true,512,JSON_THROW_ON_ERROR);
    };
    $result=$send($request);
    nextDueCheck($result['success'] ?? false,'Partial payment for next due date is recorded');
    nextDueCheck(str_contains($result['message'] ?? '',peso('200.00')),'Partial payment confirmation shows the remaining balance');
    $future=dbOne($pdo,'SELECT p.*,t.amount AS applied,t.balance_after FROM payments p JOIN payment_transactions t ON t.payment_id=p.id WHERE p.boarder_id=? AND p.id<>?',[$testBoarder,$first['id']]);
    nextDueCheck($future['due_date']===$cycle['due'] && $future['balance_after']==='200.00','Future bill keeps correct due date and remaining balance');
    $html=renderNextDue($pdo,$testBoarder);
    $directory=(static function(PDO $pdo,string $name): string {
        $_GET=['q'=>$name]; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SCRIPT_NAME']=APP_BASE.'/boarders/index.php';
        ob_start(); require __DIR__.'/../boarders/index.php'; return ob_get_clean();
    })($pdo,'Next due '.$suffix);
    nextDueCheck(str_contains($directory,'/payments/index.php?tenant='.$testBoarder.'"') && str_contains($html,'<strong>Paid</strong> for the current billing period.'),'View balance shows Paid for the current cycle even when a future bill is partially unpaid');
    $roomDirectory=(static function(PDO $pdo,int $roomId): string {
        $_GET=['id'=>$roomId,'record_modal'=>'1']; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SCRIPT_NAME']=APP_BASE.'/rooms/view.php';
        ob_start(); require __DIR__.'/../rooms/view.php'; return ob_get_clean();
    })($pdo,$testRoom);
    nextDueCheck(str_contains($roomDirectory,'<th>Balance</th>') && str_contains($roomDirectory,'data-boarder-actions') && !str_contains($roomDirectory,'View Profile') && str_contains($roomDirectory,APP_BASE.'/boarders/delete.php'),'Room occupants reuse the Boarders table and correctly routed actions');
    nextDueCheck(str_contains($html,'data-payment-balance="20000"') && !str_contains($html,'name="next_due"'),'Later payments target the unpaid future bill');
    $result=$send($request);
    nextDueCheck(!($result['success'] ?? true) && count(dbAll($pdo,'SELECT id FROM payments WHERE boarder_id=?',[$testBoarder]))===2,'Stale next-due submissions cannot skip an unpaid bill');
    dbRun($pdo,'INSERT INTO payment_transactions(payment_id,amount,amount_given,change_amount,balance_after,paid_on,recorded_by) VALUES (?,200,200,0,0,?,?)',[$future['id'],date('Y-m-d'),$testUser]);
    $cycle=advanceBillingCycle($pdo,$testBoarder);
    nextDueCheck($cycle['due']===(new DateTimeImmutable($future['due_date']))->modify('+30 days')->format('Y-m-d'),'Fully paying advances the next due date by 30 days');
    $request['cycle_start']=$cycle['start']; $request['amount']='350';
    $result=$send($request);
    $receipt=dbOne($pdo,'SELECT t.* FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=? ORDER BY t.id DESC LIMIT 1',[$testBoarder]);
    nextDueCheck(($result['success'] ?? false) && $receipt['amount']==='300.00' && $receipt['change_amount']==='50.00' && $receipt['balance_after']==='0.00','Overpayment records the correct applied amount and change');
} finally {
    if ($testBoarder) {
        dbRun($pdo,'DELETE t FROM payment_transactions t JOIN payments p ON p.id=t.payment_id WHERE p.boarder_id=?',[$testBoarder]);
        dbRun($pdo,'DELETE FROM payments WHERE boarder_id=?',[$testBoarder]);
        dbRun($pdo,'DELETE FROM room_assignments WHERE boarder_id=?',[$testBoarder]);
        dbRun($pdo,'DELETE FROM boarders WHERE id=?',[$testBoarder]);
    }
    if ($testRoom) dbRun($pdo,'DELETE FROM rooms WHERE id=?',[$testRoom]);
    if ($testUser) { dbRun($pdo,'DELETE FROM audit_logs WHERE user_id=?',[$testUser]); dbRun($pdo,'DELETE FROM users WHERE id=?',[$testUser]); }
    if (session_status()!==PHP_SESSION_ACTIVE) session_start();
    session_destroy();
}
echo implode(PHP_EOL,$messages),PHP_EOL;
