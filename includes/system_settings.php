<?php
require_once __DIR__.'/appearance.php';
function systemSettings(PDO $pdo,bool $refresh=false): array {
    static $settings=null;
    if($settings===null || $refresh) {
        $settings=$pdo->query('SELECT * FROM system_settings WHERE id=1')->fetch() ?: ['system_name'=>'Mardia Dorm Nadja','logo_filename'=>null,'banner_filename'=>null];
    }
    return $settings;
}
function systemName(): string {
    global $pdo;
    return systemSettings($pdo)['system_name'];
}
function systemImageUrl(string $type): ?string {
    global $pdo;
    if(!in_array($type,['logo','banner'],true))return null;
    $file=systemSettings($pdo)[$type.'_filename'];
    return $file ? APP_BASE.'/configuration/image.php?type='.$type.'&v='.rawurlencode($file) : null;
}
function brandingImageInfo(string $path): array {
    if(!is_file($path) || filesize($path)>5*1024*1024)throw new RuntimeException('Choose an image no larger than 5 MB.');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    $size=@getimagesize($path);
    if(!isset($extensions[$mime]) || !$size || $size[0]>10000 || $size[1]>10000)throw new RuntimeException('Choose a valid JPG, PNG or WebP image up to 10,000 pixels per side.');
    return ['mime'=>$mime,'extension'=>$extensions[$mime]];
}
function saveSystemSettings(PDO $pdo,array $input,array $files): void {
    if((currentUser()['role'] ?? '')!=='admin')throw new RuntimeException('Only administrators can change system configuration.');
    $name=checkedText(textValue($input,'system_name'),100,'System name');
    $appearance=appearanceInput($input,systemSettings($pdo));
    $prepared=[];
    foreach(['logo','banner'] as $type) {
        $file=$files[$type] ?? null;
        if(!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;
        if(!is_int($file['error'] ?? null) || $file['error']!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']))throw new RuntimeException('Unable to upload the '.$type.'. Choose an image up to 5 MB.');
        $info=brandingImageInfo($file['tmp_name']);
        $prepared[$type]=['tmp'=>$file['tmp_name'],'filename'=>bin2hex(random_bytes(16)).'.'.$info['extension']];
    }
    $directory=__DIR__.'/../uploads/branding';
    if(!is_dir($directory) && !mkdir($directory,0755,true))throw new RuntimeException('Unable to prepare image storage.');
    $written=[];$obsolete=[];
    try {
        foreach($prepared as $type=>$file) {
            $destination=$directory.'/'.$file['filename'];
            if(!move_uploaded_file($file['tmp'],$destination))throw new RuntimeException('Unable to store the '.$type.'.');
            $written[]=$destination;
        }
        transaction($pdo,function()use($pdo,$input,$name,$prepared,$appearance,&$obsolete){
            $before=dbOne($pdo,'SELECT * FROM system_settings WHERE id=1 FOR UPDATE');
            $next=$before;
            foreach(['logo','banner'] as $type) {
                $key=$type.'_filename';
                if(isset($prepared[$type]))$next[$key]=$prepared[$type]['filename'];
                elseif(textValue($input,'remove_'.$type)==='1')$next[$key]=null;
                if($before[$key] && $before[$key]!==$next[$key])$obsolete[]=$before[$key];
            }
            dbRun($pdo,'UPDATE system_settings SET system_name=?,logo_filename=?,banner_filename=?,updated_by=? WHERE id=1',[$name,$next['logo_filename'],$next['banner_filename'],currentUser()['id']]);
            dbRun($pdo,'UPDATE system_settings SET '.implode(',',array_map(fn($key)=>$key.'=?',array_keys($appearance))).' WHERE id=1',array_values($appearance));
            audit($pdo,'configuration',1,'updated',['before'=>array_intersect_key($before,['system_name'=>true]+array_fill_keys(array_keys($appearance),true)),'system_name'=>$name,'appearance'=>$appearance,'logo_changed'=>$before['logo_filename']!==$next['logo_filename'],'banner_changed'=>$before['banner_filename']!==$next['banner_filename']]);
        });
    }catch(Throwable $error){foreach($written as $path)if(is_file($path))unlink($path);throw $error;}
    foreach($obsolete as $file)if(preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D',$file) && is_file($directory.'/'.$file))@unlink($directory.'/'.$file);
    systemSettings($pdo,true);
}
