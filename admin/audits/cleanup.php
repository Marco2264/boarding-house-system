<?php
require_once __DIR__.'/../../includes/app.php';
requireRole('admin');
postGuard();
header('Content-Type: application/json; charset=utf-8');
try {
    $submitted=$_POST['ids'] ?? [];
    if(!is_array($submitted) || !$submitted || count($submitted)>100) throw new RuntimeException('Select between 1 and 100 history entries.');
    $ids=[];
    foreach($submitted as $value) {
        $id=validId($value);
        if(!$id) throw new RuntimeException('Invalid history entry.');
        $ids[]=$id;
    }
    $ids=array_values(array_unique($ids));
    transaction($pdo,function() use($pdo,$ids) {
        $found=dbAll($pdo,'SELECT id FROM audit_logs WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids);
        foreach($found as $event) dbRun($pdo,'INSERT INTO history_hidden(user_id,audit_log_id) VALUES (?,?) ON DUPLICATE KEY UPDATE audit_log_id=VALUES(audit_log_id)',[currentUser()['id'],$event['id']]);
    });
    echo json_encode(['success'=>true,'message'=>'Selected entries removed from your Logs.']);
} catch(Throwable $error) {
    http_response_code(422);
    echo json_encode(['success'=>false,'error'=>friendlyError($error)]);
}
