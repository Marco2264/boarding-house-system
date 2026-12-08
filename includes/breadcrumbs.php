<?php
function appBreadcrumbs(PDO $pdo,string $path,string $title): array {
    $route=ltrim(substr($path,strlen(APP_BASE)),'/');
    if ($route==='account/profile.php') return [['label'=>'Edit Profile','url'=>null]];
    $sections=['boarders'=>'Boarders','payments'=>'Payments','rooms'=>'Room Management','bookings'=>'Bookings','admin/users'=>'Users & Staff','admin/audits'=>'History','admin/configuration'=>'System Configuration'];
    $section=null;
    foreach ($sections as $prefix=>$label) if (str_starts_with($route,$prefix.'/')) { $section=$prefix; break; }
    if (!$section) return [['label'=>'Sales Overview','url'=>null]];
    $list=$section==='payments' ? 'boarders' : $section;
    $crumbs=[['label'=>$sections[$section],'url'=>APP_BASE.'/'.$list.'/index.php']];
    if ($route===$list.'/index.php') { $crumbs[0]['url']=null; return $crumbs; }
    if ($section==='admin/audits') return [['label'=>'History','url'=>null]];
    $id=validId($_GET[$section==='payments' ? 'boarder_id' : 'id'] ?? null);
    $record=null;
    if ($id) {
        $query=match($section) {
            'boarders','payments'=>'SELECT full_name AS label FROM boarders WHERE id=?',
            'rooms'=>"SELECT room_name AS label FROM rooms WHERE id=?",
            'bookings'=>'SELECT full_name AS label FROM bookings WHERE id=?',
            'admin/users'=>'SELECT name AS label FROM users WHERE id=?'
        };
        $record=dbOne($pdo,$query,[$id]);
    }
    if ($record) {
        $detail=$section==='payments' ? 'boarders' : $section;
        $detailFile=$detail==='admin/users' ? 'edit.php' : 'view.php';
        $isView=$route===$detail.'/view.php';
        $crumbs[]=['label'=>$record['label'],'url'=>$isView ? null : APP_BASE.'/'.$detail.'/'.$detailFile.'?id='.$id];
        if ($isView) return $crumbs;
    }
    if ($section==='payments') {
        $tab=textValue($_GET,'tab');
        $crumbs[]=['label'=>'Manage Payment','url'=>in_array($tab,['bill','history'],true) ? APP_BASE.'/payments/index.php?boarder_id='.$id : null];
        if (in_array($tab,['bill','history'],true)) $crumbs[]=['label'=>ucfirst($tab),'url'=>null];
    } elseif ($record && $section==='boarders') {
        $crumbs[]=['label'=>'Edit Profile','url'=>isset($_GET['section']) ? APP_BASE.'/boarders/form.php?id='.$id : null];
        $labels=['personal'=>'Personal Information','contact'=>'Contact Information','address'=>'Address','occupation'=>'Classification & Occupation','parents'=>'Parent Information'];
        $key=textValue($_GET,'section');
        if (isset($labels[$key])) $crumbs[]=['label'=>$labels[$key],'url'=>null];
    } else {
        $crumbs[]=['label'=>$record ? 'Edit' : $title,'url'=>null];
    }
    return $crumbs;
}
function renderBreadcrumbs(array $crumbs,bool $boarderProfile=false): void {
    echo '<nav class="breadcrumbs" aria-label="Breadcrumb"'.($boarderProfile ? ' data-boarder-profile-path' : '').'><ol>';
    foreach ($crumbs as $index=>$crumb) {
        echo '<li>';
        if ($index) echo '<span class="breadcrumb-separator" aria-hidden="true">›</span>';
        if ($crumb['url']) echo '<a href="'.e($crumb['url']).'">'.e($crumb['label']).'</a>';
        else echo '<span aria-current="page">'.e($crumb['label']).'</span>';
        echo '</li>';
    }
    echo '</ol></nav>';
}
