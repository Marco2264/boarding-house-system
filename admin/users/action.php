<?php
require_once __DIR__.'/../../includes/app.php';requireRole('admin');postGuard();
try {
    $id=validId($_POST['id']??null);$action=inputText('action');
    if (!$id || $action!=='delete') throw new RuntimeException('Invalid user action.');
    if ($id===(int)currentUser()['id']) throw new RuntimeException('You cannot delete your own account.');
    verifyCurrentPassword($pdo, (string)($_POST['confirm_password'] ?? ''));
    transaction($pdo,function() use($pdo,$id,$action) {
        $users=dbAll($pdo,"SELECT id,role,status FROM users WHERE username NOT LIKE 'deleted:%' ORDER BY id FOR UPDATE");$account=null;$admins=0;
        foreach($users as $u) { if((int)$u['id']===$id)$account=$u;if($u['role']==='admin'&&$u['status']==='active')$admins++; }
        if (!$account) throw new RuntimeException('User not found.');
        if($account['role']==='admin' && $account['status']==='active' && $admins<=1) throw new RuntimeException('The last active Admin must be retained.');
        $hasHistory = dbOne($pdo,'SELECT id FROM payment_transactions WHERE recorded_by=? OR voided_by=? LIMIT 1',[$id,$id])
            || dbOne($pdo,'SELECT id FROM payments WHERE recorded_by=? LIMIT 1',[$id])
            || dbOne($pdo,'SELECT id FROM bookings WHERE reviewed_by=? LIMIT 1',[$id])
            || dbOne($pdo,'SELECT id FROM audit_logs WHERE user_id=? LIMIT 1',[$id])
            || dbOne($pdo,'SELECT updated_by FROM system_settings WHERE updated_by=? LIMIT 1',[$id]);
        if ($hasHistory) {
            // Preserve attribution. A colon cannot occur in a registered username.
            dbRun($pdo, "UPDATE users SET status='inactive', username=?, email=NULL,
                password=?, permissions='[]' WHERE id=?", ['deleted:'.$id, appPasswordHash(bin2hex(random_bytes(32))), $id]);
        } else {
            dbRun($pdo,'DELETE FROM users WHERE id=?',[$id]);
        }
        audit($pdo,'user',$id,$action);
    });setFlash('success','User account deleted.',true);
} catch(Throwable $error) { setFlash('error',friendlyError($error),true); }
redirect('index.php');
