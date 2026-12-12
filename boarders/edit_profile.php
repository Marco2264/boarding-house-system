<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/profile_section.php';
requirePermission('manage_clients');
postGuard();
header('Content-Type: application/json; charset=utf-8');
$id=validId($_POST['boarder_id'] ?? null);
try {
    transaction($pdo,function() use($pdo,$id) {
        if (!$id) throw new RuntimeException('Invalid boarder.');
        lockBoarders($pdo,[$id]);
        $before=dbOne($pdo,'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL',[$id]);
        if (!$before) throw new RuntimeException('Boarder not found.');
        $changes=[];
        foreach (['first_name','middle_initial','last_name','birthday'] as $key) {
            if (inputText($key)!==trim((string)($before[$key] ?? ''))) {
                $changes=array_merge($changes,profileSection($_POST,'personal',$before));
                break;
            }
        }
        $changes=array_merge($changes,profileSection($_POST,'contact',$before));
        if ($changes['contact_number']!=='' && !preg_match('/^(?:09[0-9]{9}|\+639[0-9]{9})$/D',str_replace([' ','-'],'',$changes['contact_number']))) {
            throw new RuntimeException('Enter a Philippine mobile number: 09123456789 or +639123456789.');
        }
        $classification=inputText('boarder_type');
        if (!in_array($classification,['student','working'],true)) throw new RuntimeException('Choose Student or Working.');
        $changes['boarder_type']=$classification;
        $changes['occupation']=$classification==='working' ? checkedText(inputText('occupation'),200,'Occupation') : '';
        $changes['occupation_uri']='';
        foreach (['province_code','city_code','barangay_code','address_line'] as $key) {
            if (inputText($key)!==trim((string)($before[$key] ?? ''))) {
                $changes=array_merge($changes,profileSection($_POST,'address',$before));
                break;
            }
        }
        $columns=array_map(static fn($key)=>$key.'=?',array_keys($changes));
        $args=array_map(static fn($value)=>$value==='' ? null : $value,array_values($changes));
        $args[]=$id;
        dbRun($pdo,'UPDATE boarders SET '.implode(',',$columns).' WHERE id=?',$args);
        audit($pdo,'boarder',$id,'updated',['before'=>$before,'after'=>$changes]);
    });
    setFlash('success','Boarder profile successfully updated.');
    echo json_encode(['success'=>true]);
} catch(Throwable $error) {
    http_response_code(422);
    echo json_encode(['success'=>false,'error'=>friendlyError($error)]);
}
