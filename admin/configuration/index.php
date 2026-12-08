<?php
require_once __DIR__.'/../../includes/app.php';
requireRole('admin');
$settingsPane = ($_GET['settings'] ?? '') === '1';
$settings=systemSettings($pdo);$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST') {
    postGuard();
    try {
        saveSystemSettings($pdo,$_POST,$_FILES);
        if(str_contains($_SERVER['HTTP_ACCEPT'] ?? '','application/json')) {
            header('Content-Type: application/json; charset=utf-8');echo json_encode(['success'=>true,'logo_url'=>systemImageUrl('logo'),'message'=>'System configuration updated successfully.']);exit;
        }
        setFlash('success','System configuration updated successfully.',true);redirect($settingsPane ? 'index.php?settings=1' : 'index.php');
    }catch(Throwable $error){
        if(str_contains($_SERVER['HTTP_ACCEPT'] ?? '','application/json')) {
            http_response_code(422);header('Content-Type: application/json; charset=utf-8');echo json_encode(['success'=>false,'error'=>friendlyError($error)]);exit;
        }
        $errors[]=friendlyError($error);
    }
}
pageStart('System Configuration',false,false,$settingsPane);
?>
<?php
$configurationErrors = $errors;
require __DIR__.'/../../includes/configuration_form.php';
pageEnd($settingsPane); ?>
