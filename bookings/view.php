<?php
require_once __DIR__.'/../includes/app.php';
requireLogin();
requirePermission('manage_bookings');

$id = validId($_GET['id'] ?? null);
$b = dbOne($pdo, 'SELECT * FROM bookings WHERE id=?', [$id]);
if (!$b) failPage('Booking not found.');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $b['status'] === 'pending') {
    dbRun($pdo, 'INSERT IGNORE INTO notification_reads (user_id, notification_key) VALUES (?, ?)',
        [(int)currentUser()['id'], 'booking-view:'.$id]);
}
$bookingPrice=dbOne($pdo,'SELECT monthly_price FROM rooms WHERE id=?',[$b['room_id']]);

require_once __DIR__.'/../includes/booking_acceptance.php';
$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    postGuard();
    try {
        $action=inputText('action');
        if (in_array($action,['approve','accept'],true)) {
            $extra=$_POST['additional_boarder_ids'] ?? [];
            if (!is_array($extra)) throw new RuntimeException('Choose valid additional occupants.');
            acceptBooking($pdo,$id,$extra,validId($_POST['applicant_id'] ?? null));
            setFlash('success','Booking accepted. The requested room has been assigned.');
        } elseif ($action==='reject') {
            rejectBooking($pdo,$id);
            setFlash('success','Booking rejected.');
        } else throw new RuntimeException('Invalid booking action.');
        redirect('view.php?id='.$id);
    } catch(Throwable $error) { $errors[]=friendlyError($error); }
}

$b = dbOne($pdo, 'SELECT b.*, r.room_name, u.name AS reviewer 
    FROM bookings b 
    JOIN rooms r ON r.id=b.room_id 
    LEFT JOIN users u ON u.id=b.reviewed_by 
    WHERE b.id=?', [$id]);

$boarders = dbAll($pdo, "SELECT b.id, b.full_name 
    FROM boarders b 
    WHERE b.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM room_assignments a WHERE a.boarder_id=b.id AND a.status='active') 
    ORDER BY b.full_name");

$logs = dbAll($pdo, "SELECT a.*, u.name 
    FROM audit_logs a 
    LEFT JOIN users u ON u.id=a.user_id 
    WHERE a.entity_type='booking' AND a.entity_id=? 
    ORDER BY a.id DESC", [$id]);

$matches=bookingApplicantMatches($pdo,$b);
$assignedIds=[];
foreach($logs as $log) {
    $detail=json_decode($log['details'] ?? '',true);
    if (is_array($detail) && !empty($detail['boarder_ids']) && is_array($detail['boarder_ids'])) {
        $assignedIds=array_values(array_filter(array_map('validId',$detail['boarder_ids']))); break;
    }
}
$linked=$assignedIds ? dbAll($pdo,'SELECT id,full_name FROM boarders WHERE id IN ('.implode(',',array_fill(0,count($assignedIds),'?')).')',$assignedIds) : [];
$canReview=in_array($b['status'],['pending','approved'],true);
$statusLabel=$b['status']==='checked_in' ? 'Accepted' : ($b['status']==='approved' ? 'Awaiting assignment' : ucfirst($b['status']));
pageStart('Booking '.str_pad((string)$id,6,'0',STR_PAD_LEFT),false,false);
?>
<?php showErrors($errors); ?>
<article class="booking-review-card">
    <header class="booking-review-header"><div><p class="booking-review-reference">BK-<?= str_pad((string)$id,6,'0',STR_PAD_LEFT) ?></p><h1><?= e($b['full_name']) ?></h1></div><span class="badge <?= e($b['status']) ?>"><?= e($statusLabel) ?></span></header>
    <dl class="booking-review-summary">
        <div><dt>Requested room</dt><dd><?= e($b['room_name']) ?></dd></div><div><dt>Monthly rent / occupant</dt><dd><?= peso($bookingPrice['monthly_price'] ?? 0) ?></dd></div><div><dt>Occupants</dt><dd><?= (int)$b['number_of_occupants'] ?></dd></div><div><dt>Move-in date</dt><dd><?= date('M j, Y',strtotime($b['intended_move_in_date'])) ?></dd></div>
    </dl>
    <dl class="booking-review-details">
        <div><dt>Date of birth</dt><dd><?= !empty($b['birthday']) ? date('M j, Y',strtotime($b['birthday'])) : 'Not provided' ?></dd></div>
        <div><dt>Classification</dt><dd><?= e(ucfirst($b['boarder_type'] ?? 'student')) ?><?= $b['occupation'] ? ' · '.e($b['occupation']) : '' ?></dd></div>
        <div><dt>Phone</dt><dd><?= e($b['contact_number'] ?: 'Not provided') ?></dd></div><div><dt>Email</dt><dd><?= e($b['email'] ?: 'Not provided') ?></dd></div>
        <div class="booking-review-wide"><dt>Address</dt><dd><?= e($b['address'] ?: 'Not provided') ?></dd></div>
        <?php if($b['reason']): ?><div class="booking-review-wide"><dt>Reservation note</dt><dd><?= e($b['reason']) ?></dd></div><?php endif; ?>
    </dl>
    <details class="booking-review-parents"><summary>Parent information</summary><dl class="booking-review-details">
    <?php foreach(['father'=>'Father','mother'=>'Mother'] as $key=>$label): $name=trim(implode(' ',array_filter([$b[$key.'_first_name'] ?? '',$b[$key.'_middle_initial'] ?? '',$b[$key.'_last_name'] ?? '']))); ?>
        <div><dt><?= $label ?></dt><dd><?= e($name ?: 'Not provided') ?><?php if(!empty($b[$key.'_contact_number'])): ?><br><?= e($b[$key.'_contact_number']) ?><?php endif; ?></dd></div>
    <?php endforeach; ?>
    <?php if($b['parents_name']): ?><div class="booking-review-wide"><dt>Parent / Guardian</dt><dd><?= e($b['parents_name']) ?></dd></div><?php endif; ?></dl></details>
    <?php if($canReview): ?>
    <form method="post" data-booking-decision class="booking-accept-form" id="booking-actions">
        <?php csrfField(); ?>
        <?php if(count($matches)>1): ?><label>Applicant profile<select name="applicant_id" required><option value="">Choose the matching profile</option><?php foreach($matches as $person): ?><option value="<?= (int)$person['id'] ?>"><?= e($person['full_name']) ?> · #<?= (int)$person['id'] ?></option><?php endforeach; ?></select></label>
        <?php elseif(count($matches)===1): ?><p class="muted">Existing profile: <?= e($matches[0]['full_name']) ?>.</p><?php endif; ?>
        <?php if((int)$b['number_of_occupants']>1): ?>
            <fieldset class="booking-additional-occupants"><legend>Additional occupants (<?= (int)$b['number_of_occupants']-1 ?> required)</legend>
            <p class="muted">The applicant is included automatically. Choose the other people sharing the room.</p>
            <?php foreach($boarders as $person): if(in_array((int)$person['id'],array_map('intval',array_column($matches,'id')),true)) continue; ?>
                <label><input type="checkbox" name="additional_boarder_ids[]" value="<?= (int)$person['id'] ?>"><?= e($person['full_name']) ?></label>
            <?php endforeach; ?>
            <a href="../boarders/index.php#add-boarder">Create another boarder profile →</a>
            </fieldset>
        <?php endif; ?>
        <div class="booking-review-actions booking-decision-actions"><button type="submit" name="action" value="reject" class="btn-danger" formnovalidate>Reject</button><?php if ($matches || (currentUser()['role'] ?? '') === 'admin'): ?><button type="submit" name="action" value="accept">Accept</button><?php else: ?><p class="muted">An administrator must accept this booking to create the boarder profile.</p><?php endif; ?></div>
    </form>
    <?php elseif($linked): ?><div class="booking-linked-boarders"><h2>Assigned boarders</h2><?php foreach($linked as $person): ?><a href="../boarders/view.php?id=<?= (int)$person['id'] ?>"><?= e($person['full_name']) ?> →</a><?php endforeach; ?></div><?php endif; ?>
    <?php if($b['reviewer']): ?><p class="booking-reviewed-by">Reviewed by <?= e($b['reviewer']) ?> · <?= date('M j, Y · g:i A',strtotime($b['reviewed_at'])) ?></p><?php endif; ?>
</article>
<?php pageEnd(); ?>
