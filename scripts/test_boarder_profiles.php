<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/app.php';
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../includes/boarder_catalogs.php';
$base = 'http://localhost/boarding-house-system';
$suffix = bin2hex(random_bytes(5));
$username = 'profile_test_'.$suffix;
$password = bin2hex(random_bytes(12));
$userId = 0;
$boarderId = 0;
$roomId = 0;
$client = curl_init();
curl_setopt_array($client, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>'', CURLOPT_TIMEOUT=>55]);
function profileRequest($client, string $url, ?array $data=null): array {
    curl_setopt($client, CURLOPT_URL, $url);
    curl_setopt($client, CURLOPT_POST, $data !== null);
    if ($data !== null) curl_setopt($client, CURLOPT_POSTFIELDS, $data);
    $body = curl_exec($client);
    if ($body === false) throw new RuntimeException(curl_error($client));
    return [curl_getinfo($client, CURLINFO_HTTP_CODE), $body];
}
function profileToken(string $body): string {
    if (!preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $body, $match)) throw new RuntimeException('Missing CSRF token');
    return $match[1];
}
function profileCheck(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
    echo "PASS: {$message}\n";
}
try {
    $stmt = $pdo->prepare("INSERT INTO users (name,username,password,role,status) VALUES (?,?,?,'staff','active')");
    $stmt->execute(['Temporary profile test', $username, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();
    [, $body] = profileRequest($client, $base.'/auth/login.php');
    [$status] = profileRequest($client, $base.'/auth/login.php', ['csrf_token'=>profileToken($body), 'username'=>$username, 'password'=>$password]);
    profileCheck($status===302, 'Staff login');
    [$auditStatus]=profileRequest($client,$base.'/admin/audits/index.php');
    profileCheck($auditStatus===403, 'System audits are restricted to administrators');
    foreach (['rooms', 'boarders'] as $directory) {
        [$createStatus] = profileRequest($client, $base.'/'.$directory.'/form.php');
        [$createPostStatus] = profileRequest($client, $base.'/'.$directory.'/form.php', ['csrf_token'=>'invalid']);
        [$deleteStatus] = profileRequest($client, $base.'/'.$directory.'/delete.php', ['csrf_token'=>'invalid']);
        profileCheck($createStatus===403 && $createPostStatus===403 && $deleteStatus===403, 'Staff cannot create or delete records in '.$directory);
    }
    [$roomEditStatus] = profileRequest($client, $base.'/rooms/form.php?id=1');
    [$roomEditPostStatus] = profileRequest($client, $base.'/rooms/form.php?id=1', ['csrf_token'=>'invalid']);
    [$publicationStatus] = profileRequest($client, $base.'/rooms/publication.php', ['csrf_token'=>'invalid']);
    profileCheck($roomEditStatus===403 && $roomEditPostStatus===403 && $publicationStatus===403, 'Staff cannot edit or publish rooms');
    $pdo->prepare("UPDATE users SET role='admin' WHERE id=?")->execute([$userId]);
    [, $body] = profileRequest($client, $base.'/boarders/form.php');
    $csrf = profileToken($body);
    profileCheck(str_contains($body, 'name="birthday"') && str_contains($body, 'name="first_name"') && str_contains($body, 'name="last_name"'), 'Separate name and birthday fields render');
    [$status, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=provinces');
    $provinces = json_decode($body, true)['items'] ?? [];
    profileCheck($status===200 && count($provinces)>70 && in_array('130000000', array_column($provinces, 'code')), 'API provinces include Metro Manila');
    $province = '012800000';
    [, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=cities&parent='.$province);
    $cities = json_decode($body, true)['items'] ?? [];
    profileCheck(count($cities)>0, 'Dependent city choices load from API');
    $city = $cities[0]['code'];
    [, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=barangays&parent='.$city);
    $barangays = json_decode($body, true)['items'] ?? [];
    profileCheck(count($barangays)>0, 'Dependent barangay choices load from API');
    [, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=cities&parent=130000000');
    profileCheck(count(json_decode($body, true)['items'] ?? [])===17, 'Metro Manila city choices load');
    [, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=occupations&q=nurse');
    $occupations = json_decode($body, true)['items'] ?? [];
    profileCheck(count($occupations)>0, 'Occupation API search returns choices');
    [, $body] = profileRequest($client, $base.'/boarders/catalog.php?kind=occupations');
    profileCheck(count(json_decode($body, true)['items'] ?? [])>0, 'Initial occupation list loads without a search');
    $fields = ['csrf_token'=>$csrf, 'first_name'=>'Profile '.$suffix, 'middle_initial'=>'', 'last_name'=>'Test', 'birthday'=>'2000-10-07', 'province_code'=>$province, 'city_code'=>$city, 'barangay_code'=>$barangays[0]['code'], 'address_line'=>'12 Test Street', 'boarder_type'=>'working', 'occupation_uri'=>$occupations[0]['code'], 'contact_number'=>'09123456789', 'email'=>'profile-test@example.com', 'parents_name'=>''];
    $fields += ['father_first_name'=>'Juan','father_middle_initial'=>'C','father_last_name'=>'Test','mother_first_name'=>'','mother_middle_initial'=>'','mother_last_name'=>''];
    $fields += ['father_contact_number'=>'09123456789','mother_contact_number'=>''];
    [$status, $body] = profileRequest($client, $base.'/boarders/form.php', $fields);
    $stmt = $pdo->prepare('SELECT * FROM boarders WHERE first_name=?');
    $stmt->execute([$fields['first_name']]);
    $boarder = $stmt->fetch();
    $boarderId = (int)($boarder['id'] ?? 0);
    profileCheck($status===302 && $boarderId>0, 'Profile saves with optional middle initial empty');
    profileCheck($boarder['email']===$fields['email'], 'Renter email persists');
    profileCheck($boarder['father_contact_number']===$fields['father_contact_number'] && !$boarder['mother_contact_number'], 'Optional parent contacts persist');
    profileCheck($boarder['father_first_name']==='Juan' && $boarder['father_middle_initial']==='C' && !$boarder['mother_first_name'], 'Separate father name persists while mother stays optional');
    profileCheck($boarder['full_name']===$fields['first_name'].' Test' && $boarder['birthday']==='2000-10-07' && $boarder['occupation']!=='' && str_contains($boarder['permanent_address'], $barangays[0]['name']), 'Names, birthday, occupation and composed address persist');
    [, $body] = profileRequest($client, $base.'/boarders/view.php?id='.$boarderId);
    profileCheck(str_contains($body, 'October 7, 2000') && str_contains($body, htmlspecialchars($boarder['occupation'], ENT_QUOTES, 'UTF-8')), 'Profile detail displays birthday and occupation');
    $url = $base.'/boarders/form.php?id='.$boarderId;
    [, $body] = profileRequest($client,$url);
    profileCheck(str_contains($body,'Choose what to edit') && str_contains($body,'section=personal'), 'Edit opens category selection first');
    [$status] = profileRequest($client,$url.'&section=contact',['csrf_token'=>$csrf,'email'=>'updated@example.com','contact_number'=>'09123456789','first_name'=>'Ignored change']);
    $saved=$pdo->query('SELECT * FROM boarders WHERE id='.$boarderId)->fetch();
    profileCheck($status===302 && $saved['email']==='updated@example.com' && $saved['first_name']===$fields['first_name'] && $saved['birthday']===$fields['birthday'], 'Contact-only edit preserves other categories and ignores unrelated inputs');
    [, $body] = profileRequest($client,$url.'&section=parents',array_replace($fields,['mother_contact_number'=>'invalid']));
    profileCheck(str_contains($body,'Enter a valid mother contact number'), 'Invalid parent contact rejected');
    [, $body] = profileRequest($client, $url.'&section=contact', array_replace($fields, ['email'=>'invalid-email']));
    profileCheck(str_contains($body, 'Enter a valid email address'), 'Invalid renter email rejected');
    [, $body] = profileRequest($client, $url.'&section=personal', array_replace($fields, ['birthday'=>'2999-01-01']));
    profileCheck(str_contains($body, 'Enter a valid birthday'), 'Future birthday rejected');
    [, $body] = profileRequest($client, $url.'&section=personal', array_replace($fields, ['middle_initial'=>'AB']));
    profileCheck(str_contains($body, 'Middle initial must be one letter'), 'Invalid middle initial rejected');
    [, $body] = profileRequest($client,$url.'&section=parents',array_replace($fields,['father_middle_initial'=>'AB']));
    profileCheck(str_contains($body,'Father middle initial must be one letter'), 'Invalid parent initial rejected');
    [, $body] = profileRequest($client, $url.'&section=address', array_replace($fields, ['city_code'=>'137404000']));
    profileCheck(str_contains($body, 'Province, city and barangay must match'), 'Mismatched address hierarchy rejected');
    [, $body] = profileRequest($client, $url.'&section=occupation', array_replace($fields, ['occupation_uri'=>'http://example.com/invalid']));
    profileCheck(str_contains($body, 'Choose an occupation from the list'), 'Invalid occupation reference rejected');
    profileRequest($client, $url.'&section=personal', array_replace($fields, ['middle_initial'=>'C.']));
    [$status] = profileRequest($client, $url.'&section=occupation', ['csrf_token'=>$csrf,'boarder_type'=>'student']);
    $boarder = $pdo->query('SELECT * FROM boarders WHERE id='.$boarderId)->fetch();
    profileCheck($status===302 && str_contains($boarder['full_name'], ' C. ') && !$boarder['occupation_uri'], 'Student needs no occupation and dotted middle initial normalizes');
    profileCheck(boarderAge('2000-10-07') === (int)(new DateTimeImmutable('2000-10-07'))->diff(new DateTimeImmutable('today'))->y, 'Age is derived from birthday');
    $roomFields=['csrf_token'=>$csrf,'room_name'=>'PROFILE-'.$suffix,'capacity'=>'3','description'=>'Monthly price test','monthly_price'=>'3500.50'];
    [$status]=profileRequest($client,$base.'/rooms/form.php',$roomFields);
    $stmt=$pdo->prepare('SELECT * FROM rooms WHERE room_name=?');
    $stmt->execute([$roomFields['room_name']]);
    $testRoom=$stmt->fetch();
    $roomId=(int)($testRoom['id'] ?? 0);
    profileCheck($status===302 && $roomId>0 && $testRoom['monthly_price']==='3500.50', 'Room monthly price saves exactly');
    [, $body]=profileRequest($client,$base.'/rooms/form.php?id='.$roomId,array_replace($roomFields,['monthly_price'=>'-1']));
    profileCheck(str_contains($body,'Monthly price must be a positive amount') && $pdo->query('SELECT monthly_price FROM rooms WHERE id='.$roomId)->fetchColumn()==='3500.50', 'Invalid price rejected without changing saved price');
    [$status]=profileRequest($client,$base.'/rooms/form.php?id='.$roomId,array_replace($roomFields,['monthly_price'=>'3600.25']));
    profileCheck($status===302 && $pdo->query('SELECT monthly_price FROM rooms WHERE id='.$roomId)->fetchColumn()==='3600.25', 'Room price can be edited');
    profileRequest($client,$base.'/rooms/publication.php',['csrf_token'=>$csrf,'room_id'=>(string)$roomId,'published'=>'1']);
    [, $browsePage]=profileRequest($client,$base.'/booking/index.php');
    profileCheck(str_contains($browsePage,'booking-room-card') && !str_contains($browsePage,'id="boarder-form"'), 'Public booking starts with room cards without reservation form');
    [, $previewPage]=profileRequest($client,$base.'/booking/index.php?room_id='.$roomId);
    profileCheck(str_contains($previewPage,'Reserve this room') && !str_contains($previewPage,'id="boarder-form"'), 'Room preview shows reserve action before applicant form');
    [, $body]=profileRequest($client,$base.'/booking/index.php?room_id='.$roomId.'&reserve=1');
    profileCheck(str_contains($body,'3,600.25') && str_contains($body,'/ occupant / month'), 'Published listing shows monthly price per occupant');
    foreach (['Studying nearby <school>', ''] as $reason) {
        $guest = curl_init();
        curl_setopt_array($guest, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>'', CURLOPT_TIMEOUT=>55]);
        try {
            [, $body] = profileRequest($guest, $base.'/booking/index.php?room_id='.$roomId.'&reserve=1');
            profileCheck(str_contains($body, 'Contact Information') && str_contains($body, 'name="birthday"') && str_contains($body, 'Reason for Reservation (Optional)') && !str_contains($body, 'Permanent Address'), 'Reservation has categorized profile fields and Address label');
            [$status,$catalog] = profileRequest($guest, $base.'/booking/catalog.php?kind=provinces');
            profileCheck($status===200 && count(json_decode($catalog,true)['items'] ?? [])>70, 'Guest can access public address choices');
            $request = array_replace($fields, ['csrf_token'=>profileToken($body), 'room_id'=>(string)$roomId, 'number_of_occupants'=>'1', 'intended_move_in_date'=>date('Y-m-d'), 'reason'=>$reason]);
            if ($reason==='') foreach (['father_first_name','father_middle_initial','father_last_name'] as $key) $request[$key]='';
            if ($reason==='') $request['father_contact_number']='';
            [, $invalidBody] = profileRequest($guest, $base.'/booking/index.php', array_replace($request,['email'=>'invalid']));
            profileCheck(str_contains($invalidBody,'Enter a valid email address'), 'Invalid reservation email rejected');
            [, $invalidBody] = profileRequest($guest, $base.'/booking/index.php', array_replace($request,['reason'=>str_repeat('x',1001)]));
            profileCheck(str_contains($invalidBody,'1000 characters'), 'Oversized reason rejected');
            [$status] = profileRequest($guest, $base.'/booking/index.php', $request);
            $booking = $pdo->query('SELECT * FROM bookings WHERE room_id='.$roomId.' ORDER BY id DESC LIMIT 1')->fetch();
            profileCheck($status===302 && $booking && $booking['birthday']===$fields['birthday'] && $booking['email']===$fields['email'] && ($booking['reason'] ?? '')===$reason, 'Reservation profile saves with reason '.($reason==='' ? 'empty' : 'provided'));
            profileCheck(($booking['father_first_name'] ?? '')===($reason==='' ? '' : 'Juan') && !$booking['mother_first_name'], 'Reservation saves separate parent names or both parents empty');
            profileCheck(($booking['father_contact_number'] ?? '')===($request['father_contact_number'] ?? '') && !$booking['mother_contact_number'], 'Reservation saves optional parent contacts');
            [, $details] = profileRequest($client,$base.'/bookings/view.php?id='.$booking['id']);
            profileCheck(str_contains($details,'Reason for Reservation') && ($reason==='' || str_contains($details,'&lt;school&gt;')), 'Staff review displays escaped reason');
            [, $prefill] = profileRequest($client,$base.'/boarders/form.php?booking_id='.$booking['id']);
            profileCheck(str_contains($prefill,'value="'.$fields['email'].'"') && str_contains($prefill,'value="'.$fields['first_name'].'"'), 'Reservation details prefill new renter profile');
            profileCheck(!str_contains($details,'Cancel Request') && str_contains($details,'value="reject"'), 'Booking review offers Reject without duplicate Cancel');
            [, $bookingList]=profileRequest($client,$base.'/bookings/index.php');
            profileCheck(str_contains($bookingList,'data-booking-row="view.php?id='.$booking['id'].'"') && !str_contains($bookingList,'Review &amp; Action') && !str_contains($bookingList,'Review & Action'), 'Booking list opens reviews from clickable rows');
            $bookingUrl=$base.'/bookings/view.php?id='.$booking['id'];
            profileRequest($client,$bookingUrl,['csrf_token'=>$csrf,'action'=>'approve']);
            profileCheck($pdo->query('SELECT status FROM bookings WHERE id='.$booking['id'])->fetchColumn()==='approved', 'Booking approval still works');
            profileRequest($client,$bookingUrl,['csrf_token'=>$csrf,'action'=>'reject']);
            profileCheck($pdo->query('SELECT status FROM bookings WHERE id='.$booking['id'])->fetchColumn()==='rejected', 'Reject replaces cancellation for approved reservations');
        } finally { curl_close($guest); }
    }
    [, $body] = profileRequest($client,$base.'/boarders/form.php?id='.$boarderId);
    profileCheck(str_contains($body,'data-delete-boarder='), 'Renter delete is available inside edit');
    [$status] = profileRequest($client,$base.'/boarders/delete.php');
    profileCheck($status===400, 'GET cannot delete a renter');
    [$status] = profileRequest($client,$base.'/boarders/delete.php',['boarder_id'=>(string)$boarderId,'csrf_token'=>'invalid']);
    profileCheck($status===400, 'Renter deletion requires valid CSRF');
    $assignmentFields=['csrf_token'=>$csrf,'boarder_id'=>(string)$boarderId,'room_id'=>(string)$roomId,'date'=>date('Y-m-d'),'monthly_rent'=>'1000.00','action'=>'assign'];
    [$status]=profileRequest($client,$base.'/boarders/room_action.php',$assignmentFields);
    profileCheck($status===302 && (bool)$pdo->query("SELECT id FROM room_assignments WHERE status='active' AND boarder_id=".$boarderId)->fetch(), 'Room assignment works from renter profile');
    profileCheck($pdo->query("SELECT monthly_rent FROM room_assignments WHERE status='active' AND boarder_id=".$boarderId)->fetchColumn()==='3600.25', 'Assignment uses room price and ignores submitted rent');
    try {
        [$status]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId);
        $invoice=$pdo->query('SELECT * FROM payments WHERE boarder_id='.$boarderId)->fetch();
        profileCheck($status===200 && $invoice && $invoice['amount']==='3600.25' && $invoice['due_date']===(new DateTimeImmutable('today'))->modify('+30 days')->format('Y-m-d'), 'Automatic bill uses assigned rent and is due 30 days after registration');
        [, $paymentPage]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId);
        profileCheck(str_contains($paymentPage,'Amount Given') && !str_contains($paymentPage,'href="/boarding-house-system/payments/index.php"'), 'Manage Payment opens oldest unpaid bill without separate sidebar entry');
        profileCheck(!str_contains($paymentPage,'Generate Monthly Charge') && str_contains($paymentPage,'Next billing date') && str_contains($paymentPage,'Every 30 days'), 'Manual charge generation is replaced by registration-based billing schedule');
        profileCheck(str_contains($paymentPage,'>Payment</a>') && str_contains($paymentPage,'>Bill</a>') && str_contains($paymentPage,'>History</a>') && !str_contains($paymentPage,'Handled By'), 'Manage Payment has separate Payment, Bill and History tabs');
        [, $billPage]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId.'&tab=bill');
        profileCheck(str_contains($billPage,'Billing Due Date') && str_contains($billPage,'Open bill') && !str_contains($billPage,'id="amount"'), 'Bill tab lists bills separately from payment input');
        [, $profilePage]=profileRequest($client,$base.'/boarders/view.php?id='.$boarderId);
        profileCheck(str_contains($profilePage,'Manage Payment</a>') && !str_contains($profilePage,'id="billing-tab"'), 'Profile links to separate payment page beside Manage Room');
        profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId);
        profileCheck((int)$pdo->query('SELECT COUNT(*) FROM payments WHERE boarder_id='.$boarderId)->fetchColumn()===1, 'Opening payments again does not duplicate charge');
        $url=$base.'/boarders/billing_action.php?boarder_id='.$boarderId.'&invoice_id='.$invoice['id'];
        $receipt=['csrf_token'=>$csrf,'action'=>'receive','amount'=>'1000.00','paid_on'=>date('Y-m-d'),'remarks'=>'Test payment'];
        profileRequest($client,$url,$receipt);
        $saved=$pdo->query('SELECT * FROM payment_transactions WHERE payment_id='.$invoice['id'])->fetch();
        profileCheck($saved && $saved['amount']==='1000.00', 'Profile records partial payment');
        $dashboardDue=$pdo->prepare('UPDATE payments SET due_date=? WHERE id=?');
        $dashboardDue->execute([date('Y-m-t'),$invoice['id']]);
        [$dashboardStatus,$dashboardBody]=profileRequest($client,$base.'/dashboard.php');
        profileCheck($dashboardStatus===200 && str_contains($dashboardBody,'Estimated month-end revenue') && str_contains($dashboardBody,'2,600.25') && str_contains($dashboardBody,'payments/index.php?boarder_id='.$boarderId), 'Dashboard includes partial balances due at month-end with payment access');
        preg_match('/Estimated month-end revenue<\/span><strong>₱([0-9,.]+)<\/strong>/u',$dashboardBody,$estimateBefore);
        $dashboardDue->execute([$invoice['due_date'],$invoice['id']]);
        [, $directory]=profileRequest($client,$base.'/boarders/index.php?q='.urlencode($fields['first_name']));
        profileCheck(str_contains($directory,'Payment Status') && str_contains($directory,'Partially paid') && str_contains($directory,'2,600.25'), 'Renter list displays live partial payment status and remaining balance');
        profileRequest($client,$url,array_replace($receipt,['amount'=>'9999.00']));
        $overpayment=$pdo->query('SELECT * FROM payment_transactions WHERE payment_id='.$invoice['id'].' ORDER BY id DESC LIMIT 1')->fetch();
        profileCheck($overpayment['amount_given']==='9999.00' && $overpayment['amount']==='2600.25' && $overpayment['change_amount']==='7398.75' && $overpayment['balance_after']==='0.00', 'Overpayment saves amount given, applied balance and change separately');
        profileCheck($pdo->query('SELECT status FROM payments WHERE id='.$invoice['id'])->fetchColumn()==='paid', 'Overpayment marks bill paid');
        $dashboardDue->execute([date('Y-m-t'),$invoice['id']]);
        [, $dashboardBody]=profileRequest($client,$base.'/dashboard.php');
        profileCheck(!str_contains($dashboardBody,'payments/index.php?boarder_id='.$boarderId), 'Dashboard removes settled renters from expected payments');
        preg_match('/Estimated month-end revenue<\/span><strong>₱([0-9,.]+)<\/strong>/u',$dashboardBody,$estimateAfter);
        profileCheck(isset($estimateBefore[1],$estimateAfter[1]) && $estimateBefore[1]===$estimateAfter[1], 'Payments made this month do not reduce the due-month estimate');
        $priorMonth=(new DateTimeImmutable('first day of this month'))->modify('-1 day')->format('Y-m-d');
        $shiftReceipts=$pdo->prepare('UPDATE payment_transactions SET paid_on=? WHERE payment_id=?');
        $shiftReceipts->execute([$priorMonth,$invoice['id']]);
        [, $prepaidDashboard]=profileRequest($client,$base.'/dashboard.php');
        preg_match('/Estimated month-end revenue<\/span><strong>₱([0-9,.]+)<\/strong>/u',$prepaidDashboard,$prepaidEstimate);
        profileCheck(isset($prepaidEstimate[1]) && abs((float)str_replace(',','',$estimateAfter[1])-(float)str_replace(',','',$prepaidEstimate[1])-3600.25)<0.001, 'Rent prepaid before the month removes its full amount from the estimate');
        $shiftReceipts->execute([date('Y-m-d'),$invoice['id']]);
        $dashboardDue->execute([$invoice['due_date'],$invoice['id']]);
        profileRequest($client,$url,$receipt);
        profileCheck((int)$pdo->query('SELECT COUNT(*) FROM payment_transactions WHERE payment_id='.$invoice['id'])->fetchColumn()===2, 'Settled bill cannot receive another payment');
        [, $invoiceBody]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId.'&invoice_id='.$invoice['id']);
        profileCheck(str_contains($invoiceBody,'Fully paid') && !str_contains($invoiceBody,'Change bill amount or due date'), 'Payment tab shows settled bill without adjustment controls');
        [, $historyPage]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId.'&tab=history');
        profileCheck(str_contains($historyPage,'Payment history') && str_contains($historyPage,'7,398.75') && str_contains($historyPage,'Handled By') && str_contains($historyPage,'Temporary profile test') && !str_contains($historyPage,'id="amount"'), 'History tab displays payments, change and staff handler across renter bills');
        profileRequest($client,$url,['csrf_token'=>$csrf,'action'=>'void','receipt_id'=>(string)$overpayment['id'],'reason'=>'Test change correction']);
        profileRequest($client,$url,array_replace($receipt,['amount'=>'2600.25']));
        $exactPayment=$pdo->query('SELECT * FROM payment_transactions WHERE payment_id='.$invoice['id'].' ORDER BY id DESC LIMIT 1')->fetch();
        profileCheck($exactPayment['change_amount']==='0.00' && $exactPayment['balance_after']==='0.00', 'Exact payment marks paid with zero change');
        profileRequest($client,$url,['csrf_token'=>$csrf,'action'=>'void','receipt_id'=>(string)$exactPayment['id'],'reason'=>'Test cleanup']);
        [$status]=profileRequest($client,$base.'/boarders/view.php?id='.$boarderId.'&invoice_id=2147483647');
        profileCheck($status===404, 'Profile rejects an unrelated or missing invoice');
        profileRequest($client,$url,['csrf_token'=>$csrf,'action'=>'void','receipt_id'=>(string)$saved['id'],'reason'=>'Test correction']);
        profileCheck((bool)$pdo->query('SELECT voided_at FROM payment_transactions WHERE id='.$saved['id'])->fetchColumn(), 'Profile can void a receipt with a reason');
        profileRequest($client,$url,['csrf_token'=>$csrf,'action'=>'edit','charge'=>'3500.00','due_date'=>$invoice['due_date'],'extension_until'=>(new DateTimeImmutable($invoice['due_date']))->modify('+14 days')->format('Y-m-d'),'remarks'=>'Test adjustment']);
        profileCheck($pdo->query('SELECT amount FROM payments WHERE id='.$invoice['id'])->fetchColumn()==='3500.00', 'Profile can adjust the charge and extension');
        [, $advancePage]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId);
        preg_match('/name="cycle_start" value="([0-9-]+)"/',$advancePage,$cycleMatch);
        profileCheck(!empty($cycleMatch[1]) && str_contains($advancePage,'Save Advance Payment'), 'Payment tab offers advance rent with explicit future cycle');
        $advanceFields=['csrf_token'=>$csrf,'boarder_id'=>(string)$boarderId,'cycle_start'=>$cycleMatch[1],'amount'=>'4000.00','paid_on'=>date('Y-m-d')];
        [$status]=profileRequest($client,$base.'/payments/advance.php',$advanceFields);
        $advanceBill=$pdo->query('SELECT * FROM payments WHERE boarder_id='.$boarderId.' ORDER BY payment_month DESC LIMIT 1')->fetch();
        $advanceReceipt=$pdo->query('SELECT * FROM payment_transactions WHERE payment_id='.$advanceBill['id'])->fetch();
        profileCheck($status===302 && $advanceBill['billing_cycle_start']===$cycleMatch[1] && $advanceBill['status']==='paid' && $advanceReceipt['change_amount']==='399.75', 'Advance payment settles future bill and records change');
        profileRequest($client,$base.'/payments/advance.php',$advanceFields);
        profileCheck((int)$pdo->query('SELECT COUNT(*) FROM payments WHERE boarder_id='.$boarderId)->fetchColumn()===2, 'Resubmitting stale advance form cannot duplicate a payment');
        [, $advanceHistory]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId.'&tab=history');
        profileCheck(str_contains($advanceHistory,'Advance payment') && str_contains($advanceHistory,'399.75') && str_contains($advanceHistory,'Temporary profile test'), 'History identifies advance payment, change and handler');
        profileRequest($client,$url,array_replace($receipt,['amount'=>'3500.00']));
        $extendedDue=(new DateTimeImmutable($advanceBill['payment_month']))->modify('+30 days')->format('M j, Y');
        [, $directory]=profileRequest($client,$base.'/boarders/index.php?q='.urlencode($fields['first_name']));
        profileCheck(str_contains($directory,$extendedDue), 'Fully paid advance moves renter bill due date 30 days beyond prepaid cycle');
        [, $paymentPage]=profileRequest($client,$base.'/payments/index.php?boarder_id='.$boarderId);
        profileCheck(str_contains($paymentPage,$extendedDue), 'Payment header displays same extended due date');
    } finally {
        foreach ($pdo->query('SELECT id FROM payments WHERE boarder_id='.$boarderId)->fetchAll() as $testInvoice) {
            $pdo->exec('DELETE FROM payment_transactions WHERE payment_id='.$testInvoice['id']);
            $pdo->exec("DELETE FROM audit_logs WHERE entity_type='payment' AND entity_id=".$testInvoice['id']);
        }
        $pdo->exec('DELETE FROM payments WHERE boarder_id='.$boarderId);
    }
    [, $body]=profileRequest($client,$base.'/boarders/view.php?id='.$boarderId);
    profileCheck(str_contains($body,'id="room-management"') && str_contains($body,'Move Out') && !str_contains($body,'href="/boarding-house-system/assignments/index.php"'), 'Profile includes room controls without Assignments navigation');
    profileRequest($client,$base.'/boarders/room_action.php',array_replace($assignmentFields,['monthly_rent'=>'1100.00']));
    profileCheck((int)$pdo->query('SELECT COUNT(*) FROM room_assignments WHERE boarder_id='.$boarderId)->fetchColumn()===2, 'Rent update preserves assignment history');
    profileCheck($pdo->query("SELECT monthly_rent FROM room_assignments WHERE status='active' AND boarder_id=".$boarderId)->fetchColumn()==='3600.25', 'Room price remains authoritative when assignment is updated');
    try {
        profileRequest($client,$base.'/boarders/delete.php',['boarder_id'=>(string)$boarderId,'csrf_token'=>$csrf]);
        [, $body]=profileRequest($client,$base.'/boarders/form.php?id='.$boarderId);
        profileCheck(str_contains($body,'assigned to a room and cannot be deleted') && (bool)$pdo->query('SELECT id FROM boarders WHERE id='.$boarderId)->fetch(), 'Renter assigned to a room cannot be deleted');
        profileRequest($client,$base.'/boarders/room_action.php',['csrf_token'=>$csrf,'boarder_id'=>(string)$boarderId,'action'=>'end','date'=>date('Y-m-d'),'move_out_reason'=>'Returning home']);
        profileCheck($pdo->query('SELECT move_out_reason FROM room_assignments WHERE boarder_id='.$boarderId.' ORDER BY id DESC LIMIT 1')->fetchColumn()==='Returning home', 'Optional move-out reason is saved with chosen date');
        profileCheck(!(bool)$pdo->query("SELECT id FROM room_assignments WHERE status='active' AND boarder_id=".$boarderId)->fetch(), 'Move-out works from renter profile');
        profileRequest($client,$base.'/boarders/delete.php',['boarder_id'=>(string)$boarderId,'csrf_token'=>$csrf]);
        profileCheck((bool)$pdo->query('SELECT id FROM boarders WHERE id='.$boarderId)->fetch(), 'Historical occupancy prevents deletion');
    } finally {
        foreach($pdo->query('SELECT id FROM room_assignments WHERE boarder_id='.$boarderId) as $assignment) $pdo->exec("DELETE FROM audit_logs WHERE entity_type='assignment' AND entity_id=".$assignment['id']);
        $pdo->exec('DELETE FROM room_assignments WHERE boarder_id='.$boarderId);
    }
    foreach ($pdo->query('SELECT id FROM payments WHERE boarder_id='.$boarderId)->fetchAll() as $testInvoice) {
        $pdo->exec('DELETE FROM payment_transactions WHERE payment_id='.$testInvoice['id']);
        $pdo->exec("DELETE FROM audit_logs WHERE entity_type='payment' AND entity_id=".$testInvoice['id']);
    }
    $pdo->exec('DELETE FROM payments WHERE boarder_id='.$boarderId);
    [$status]=profileRequest($client,$base.'/boarders/delete.php',['boarder_id'=>(string)$boarderId,'csrf_token'=>$csrf]);
    profileCheck($status===302 && !$pdo->query('SELECT id FROM boarders WHERE id='.$boarderId)->fetch(), 'Renter without room or history can be deleted');
    profileCheck((bool)$pdo->query("SELECT id FROM audit_logs WHERE entity_type='boarder' AND action='deleted' AND entity_id=".$boarderId)->fetch(), 'Renter deletion retains audit event');
} finally {
    if ($boarderId) {
        foreach ($pdo->query('SELECT id FROM payments WHERE boarder_id='.$boarderId)->fetchAll() as $testInvoice) {
            $pdo->exec('DELETE FROM payment_transactions WHERE payment_id='.$testInvoice['id']);
            $pdo->exec("DELETE FROM audit_logs WHERE entity_type='payment' AND entity_id=".$testInvoice['id']);
        }
        $pdo->exec('DELETE FROM payments WHERE boarder_id='.$boarderId);
        $pdo->exec('DELETE FROM room_assignments WHERE boarder_id='.$boarderId);
    }
    if ($roomId) {
        $bookings = $pdo->query('SELECT id FROM bookings WHERE room_id='.$roomId)->fetchAll();
        foreach ($bookings as $booking) $pdo->exec("DELETE FROM audit_logs WHERE entity_type='booking' AND entity_id=".$booking['id']);
        $pdo->exec('DELETE FROM bookings WHERE room_id='.$roomId);
        $pdo->exec('DELETE FROM rooms WHERE id='.$roomId);
        $pdo->exec("DELETE FROM audit_logs WHERE entity_type='room' AND entity_id=".$roomId);
    }
    if ($boarderId) {
        $pdo->exec("DELETE FROM audit_logs WHERE entity_type='boarder' AND entity_id=".$boarderId);
        $pdo->exec('DELETE FROM boarders WHERE id='.$boarderId);
    }
    if ($userId) $pdo->exec('DELETE FROM users WHERE id='.$userId);
    curl_close($client);
}




