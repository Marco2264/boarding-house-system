<?php
require_once __DIR__.'/../includes/app.php';
require_once __DIR__.'/../includes/profile_input.php';
require_once __DIR__.'/../includes/profile_section.php';
requirePermission('manage_clients');

$id = isset($_GET['id']) ? validId($_GET['id']) : 0;
if (isset($_GET['id']) && !$id) failPage('Invalid boarder ID.', 400);
if (!$id) requireRole('admin');
$categories=['personal'=>'Personal Information','contact'=>'Contact Information','address'=>'Address','occupation'=>'Classification & Occupation','parents'=>'Parent Information'];
$section=textValue($_GET,'section');
if ($section!=='' && !isset($categories[$section])) failPage('Invalid profile category.',400);

$v = [
    'first_name' => '', 'middle_initial' => '', 'last_name' => '', 'birthday' => '',
    'province_code' => '', 'city_code' => '', 'barangay_code' => '', 'address_line' => '',
    'occupation_uri' => '', 'occupation' => '', 'email' => textValue($_GET, 'email'),
    'parents_name' => '', 'father_contact_number'=>'', 'mother_contact_number'=>'', 'father_first_name'=>'', 'father_middle_initial'=>'', 'father_last_name'=>'', 'mother_first_name'=>'', 'mother_middle_initial'=>'', 'mother_last_name'=>'',
    'boarder_type' => 'student',
    'contact_number' => textValue($_GET, 'contact')
];
$original = null;
if (!$id && validId($_GET['booking_id'] ?? null)) {
    $original = dbOne($pdo, 'SELECT * FROM bookings WHERE id=?', [validId($_GET['booking_id'])]);
    if (!$original) failPage('Booking not found.');
    foreach ($v as $key => $unused) {
        if (isset($original[$key])) $v[$key] = (string)$original[$key];
    }
}

if ($id) {
    $original = dbOne($pdo, 'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL', [$id]);
    if (!$original) failPage('Boarder not found.');
    foreach ($v as $key => $unused) $v[$key] = (string)($original[$key] ?? '');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    postGuard();
    if ($id && $section==='') failPage('Choose a profile category first.',400);
    foreach (array_keys($v) as $key) $v[$key] = inputText($key);
    
    try {
        if ($id) {
            transaction($pdo,function() use($pdo,$id,$section) {
                lockBoarders($pdo,[$id]);
                $before=dbOne($pdo,'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL',[$id]);
                $changes=profileSection($_POST,$section,$before);
                $columns=array_map(fn($key)=>$key.'=?',array_keys($changes));
                $args=array_map(fn($value)=>$value==='' ? null : $value,array_values($changes));
                $args[]=$id;
                dbRun($pdo,'UPDATE boarders SET '.implode(',',$columns).' WHERE id=?',$args);
                audit($pdo,'boarder',$id,'updated',['section'=>$section,'before'=>$before,'after'=>$changes]);
            });
            setFlash('success',$categories[$section].' successfully updated.');
            redirect('view.php?id='.$id);
        }
        $v = profileInput($_POST);
        $fullName = $v['full_name'];
        $address = $v['address'];
        $province = $v['province_name'];
        $city = $v['city_name'];
        $barangay = $v['barangay_name'];
        $createdBoarderId=0;
        transaction($pdo, function() use ($pdo, $id, $v, $fullName, $address, $province, $city, $barangay, &$createdBoarderId) {
            $args = [
                $fullName,
                boarderAge($v['birthday']),
                $address,
                $v['parents_name'] ?: null,
                $v['boarder_type'],
                $v['contact_number'] ?: null,
                $v['first_name'], $v['middle_initial'] ?: null, $v['last_name'], $v['birthday'],
                $v['province_code'], $province, $v['city_code'], $city, $v['barangay_code'], $barangay,
                $v['address_line'] ?: null, $v['occupation'] ?: null, $v['occupation_uri'] ?: null, $v['email'] ?: null, $v['father_first_name'] ?: null, $v['father_middle_initial'] ?: null, $v['father_last_name'] ?: null, $v['mother_first_name'] ?: null, $v['mother_middle_initial'] ?: null, $v['mother_last_name'] ?: null, $v['father_contact_number'] ?: null, $v['mother_contact_number'] ?: null
            ];
            
            if ($id) {
                lockBoarders($pdo, [$id]);
                $before = dbOne($pdo, 'SELECT * FROM boarders WHERE id=? AND deleted_at IS NULL', [$id]);
                $args[] = $id;
                dbRun($pdo, 'UPDATE boarders SET full_name=?,age=?,permanent_address=?,parents_name=?,boarder_type=?,contact_number=?,first_name=?,middle_initial=?,last_name=?,birthday=?,province_code=?,province_name=?,city_code=?,city_name=?,barangay_code=?,barangay_name=?,address_line=?,occupation=?,occupation_uri=?,email=?,father_first_name=?,father_middle_initial=?,father_last_name=?,mother_first_name=?,mother_middle_initial=?,mother_last_name=?,father_contact_number=?,mother_contact_number=? WHERE id=?', $args);
                audit($pdo, 'boarder', $id, 'updated', ['before' => $before, 'after' => $v]);
            } else {
                dbRun($pdo, 'INSERT INTO boarders (full_name,age,permanent_address,parents_name,boarder_type,contact_number,first_name,middle_initial,last_name,birthday,province_code,province_name,city_code,city_name,barangay_code,barangay_name,address_line,occupation,occupation_uri,email,father_first_name,father_middle_initial,father_last_name,mother_first_name,mother_middle_initial,mother_last_name,father_contact_number,mother_contact_number) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $args);
                $createdBoarderId=(int)$pdo->lastInsertId();
                audit($pdo, 'boarder', $createdBoarderId, 'created');
            }
        });
        
        setFlash('success', $id ? 'Boarder profile successfully updated.' : 'Boarder profile successfully created.');
        if (!$id && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>true,'redirect'=>APP_BASE.'/boarders/view.php?id='.$createdBoarderId]);
            exit;
        }
        redirect('index.php');
    } catch (Throwable $error) {
        $errors[] = friendlyError($error);
        if (!$id && str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success'=>false,'error'=>$errors[0]]);
            exit;
        }
    }
}

$title = $id ? 'Edit Boarder: ' . $original['full_name'] : 'Create Boarder';
pageStart($title);
?>

<div class="page-header">
    <div class="header-actions">
        <a class="btn btn-secondary" href="index.php">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            Back to Boarders
        </a>
    </div>
</div>

<?php showErrors($errors); ?>

<?php if ($id && $section===''): ?>
<div class="form-card" style="max-width:720px;margin:0 auto;">
    <h2>Choose what to edit</h2>
    <p class="muted">Select the part of <?= e($original['full_name']) ?>’s profile you want to update.</p>
    <div class="profile-category-grid">
        <?php foreach($categories as $key=>$label): ?>
        <a class="profile-category-link" href="form.php?id=<?= (int)$id ?>&amp;section=<?= $key ?>"><?= $label ?><span aria-hidden="true">→</span></a>
        <?php endforeach; ?>
    </div>
    <?php require __DIR__.'/delete_control.php'; ?>
</div>

<script src="<?= APP_BASE ?>/assets/js/boarder-delete.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-delete.js') ?>" defer></script>
<?php pageEnd(); exit; endif; ?>

<div class="form-card" style="max-width: 720px; margin: 0 auto;">
    <form method="post" id="boarder-form" data-catalog-url="<?= APP_BASE ?>/boarders/catalog.php">
        <?php csrfField(); ?>
        <?php
        $contactRequired = false;
        ob_start(); require __DIR__.'/../includes/profile_fields.php'; $fields=ob_get_clean();
        $index=0; $keys=array_keys($categories);
        echo preg_replace_callback('/<fieldset class="profile-section">/',function($match) use(&$index,$keys,$id,$section) {
            $active=!$id || $keys[$index]===$section; $index++;
            return '<fieldset class="profile-section"'.($active ? '' : ' hidden disabled').'>';
        },$fields);
        ?>
        <div class="form-actions">
            <button type="submit"><?= $id ? 'Save '.$categories[$section] : 'Create Boarder Profile' ?></button>
            <a href="<?= $id ? 'form.php?id='.(int)$id : 'index.php' ?>" class="btn btn-secondary"><?= $id ? 'Back to Categories' : 'Cancel' ?></a>
        </div>
    </form>
    <?php if ($id) require __DIR__.'/delete_control.php'; ?>
</div>

<script src="<?= APP_BASE ?>/assets/js/boarders.js" defer></script>

<script src="<?= APP_BASE ?>/assets/js/boarder-delete.js?v=<?= filemtime(__DIR__.'/../assets/js/boarder-delete.js') ?>" defer></script>
<?php pageEnd(); ?>



