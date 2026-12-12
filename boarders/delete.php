<?php
require_once __DIR__.'/../includes/boarder_deletion.php';
requirePermission('manage_clients');
requireRole('admin');
$id=validId($_REQUEST['boarder_id'] ?? null);
if (!$id) failPage('Invalid boarder ID.',400);
if ($_SERVER['REQUEST_METHOD']==='GET') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    try {
        syncBoarderBilling($pdo,$id);
        boarderDeletionSummary($pdo,$id);
        echo json_encode(['success'=>true]);
    } catch(Throwable $error) { http_response_code(422); echo json_encode(['success'=>false,'error'=>friendlyError($error)]); }
    exit;
}
postGuard();
try {
    verifyCurrentPassword($pdo, (string)($_POST['confirm_password'] ?? ''));
    syncBoarderBilling($pdo,$id);
    deleteSettledBoarder($pdo,$id);
    setFlash('success','Boarder successfully deleted.',true);
    redirect('index.php');
} catch(Throwable $error) {
    setFlash('error',friendlyError($error),true);
    redirect('view.php?id='.$id);
}
